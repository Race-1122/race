<?php

namespace App\Http\Controllers;

use App\Models\RaceCoinSwap;
use App\Models\SiteSetting;
use App\Models\SwapTransaction;
use App\Services\Blockchain\SwapBuyMakeWholeService;
use App\Services\Blockchain\SwapTradeAuthService;
use App\Services\Blockchain\SwapTransactionRecorder;
use App\Services\Blockchain\UsdtTransferVerifier;
use App\Services\Income\RaceCoinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class SwapController extends Controller
{
    public function index(Request $request, RaceCoinService $raceCoin): Response
    {
        $user = $request->user();

        $swapEntries = RaceCoinSwap::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get([
                'id',
                'swap_type',
                'usdt_amount',
                'coins_amount',
                'balance_after_coins',
                'tx_hash',
                'meta',
                'created_at',
            ])
            ->map(static fn ($row) => [
                'id' => $row->id,
                'swap_type' => $row->swap_type,
                'usdt_amount' => $row->usdt_amount,
                'coins_amount' => $row->coins_amount,
                'balance_after_coins' => $row->balance_after_coins,
                'tx_hash' => $row->tx_hash,
                'created_at' => $row->created_at?->toIso8601String(),
                'detail' => $row->swap_type === RaceCoinSwap::TYPE_ACTIVATION_DEBIT
                    ? 'ID activation'
                    : 'USDT → Race Coin',
            ]);

        $internalSwapTxs = SwapTransaction::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get([
                'id',
                'side',
                'amount_in',
                'amount_out',
                'fee_usdt',
                'token_in',
                'token_out',
                'tx_hash',
                'status',
                'created_at',
            ])
            ->map(static fn (SwapTransaction $row) => [
                'id' => $row->id,
                'side' => $row->side,
                'amount_in' => $row->amount_in,
                'amount_out' => $row->amount_out,
                'fee_usdt' => $row->fee_usdt,
                'token_in' => $row->token_in,
                'token_out' => $row->token_out,
                'tx_hash' => $row->tx_hash,
                'status' => $row->status,
                'created_at' => $row->created_at?->toIso8601String(),
            ]);

        $token = \App\Services\Blockchain\BlockchainContractPayload::tokenPagePayload();

        $isMember = $user->member_number !== null && ! $user->is_blocked;
        $idActivated = $user->id_activated_at !== null || $user->participation_activated_at !== null;

        return Inertia::render('Swap', [
            'depositAddress' => SiteSetting::depositAddressPayload(),
            'can_internal_swap' => $isMember,
            'can_internal_sell' => $isMember && $idActivated,
            'pancake' => [
                'chain_id' => (int) ($token['chain_id'] ?? 56),
                'rpc_url' => (string) ($token['rpc_url'] ?? config('blockchain.rpc_url', '')),
                'race_token' => (string) ($token['race_token'] ?? config('blockchain.contracts.race_token', '')),
                'usdt_contract' => (string) ($token['usdt_contract'] ?? config('blockchain.contracts.usdt', '')),
                // Pancake route removed from member Swap UI — Internal vault only.
                'pancake_router' => '',
                'swap_controller' => (string) config('blockchain.contracts.swap_controller', ''),
                'internal_swap' => (string) config('blockchain.contracts.internal_swap', ''),
                'income_module' => (string) config('blockchain.contracts.income_module', ''),
                'block_explorer' => (string) ($token['block_explorer'] ?? 'https://bscscan.com'),
                'slippage_bps' => (int) ($token['default_slippage_bps'] ?? 0),
                'deadline_seconds' => (int) ($token['swap_deadline_seconds'] ?? 1200),
            ],
            'trading_mode_state' => app(SwapTradeAuthService::class)->readTradingModeState(
                strtolower(trim((string) ($token['race_token'] ?? '')))
            ),
            'raceCoin' => [
                'price_usd' => $raceCoin->formattedPriceUsd(4),
                'min_swap_usd' => number_format((float) config('race_coin.min_swap_usd', 1), 2, '.', ''),
                'balance' => $raceCoin->currentBalance($user),
                'id_activation_coins' => $raceCoin->idActivationCoinsRequired(),
                'id_activation_usd' => number_format((float) config('race_coin.id_activation_usd', 50), 2, '.', ''),
                'id_active' => $user->id_activated_at !== null,
            ],
            'swap_entries' => $swapEntries,
            'internal_swap_transactions' => $internalSwapTxs,
        ]);
    }

    public function verifyOnChain(Request $request, RaceCoinService $raceCoin, UsdtTransferVerifier $verifier): JsonResponse
    {
        $minSwap = (float) config('race_coin.min_swap_usd', 1);

        $validated = $request->validate([
            'tx_hash' => ['required', 'string', 'regex:/^0x[a-fA-F0-9]{64}$/'],
            'amount_usd' => ['required', 'numeric', 'min:'.$minSwap, 'max:999999.99'],
        ]);

        $user = $request->user();
        $txHash = strtolower($validated['tx_hash']);
        $claimed = (float) $validated['amount_usd'];

        $walletAddress = trim((string) ($user->wallet_address ?? ''));
        if ($walletAddress === '') {
            return response()->json(['error' => 'Connect your crypto wallet before swapping.'], 422);
        }

        $alreadyUsed = RaceCoinSwap::query()
            ->where('swap_type', RaceCoinSwap::TYPE_SWAP_CREDIT)
            ->where('tx_hash', $txHash)
            ->exists();

        if ($alreadyUsed) {
            return response()->json(['error' => 'This transaction has already been credited.'], 409);
        }

        $verification = $verifier->verifyTransferToTreasury($txHash, $claimed, $walletAddress, 'swap');

        if (! $verification['ok']) {
            Log::warning('Race Coin swap verification failed', [
                'user_id' => $user->id,
                'tx_hash' => $txHash,
                'reason' => $verification['reason'],
            ]);

            return response()->json(['error' => $verification['reason']], 422);
        }

        $verifiedAmount = $verification['amount_usd'];
        $coinsCredited = $raceCoin->coinsForUsdt($verifiedAmount);

        try {
            DB::transaction(function () use ($user, $verifiedAmount, $txHash, $raceCoin) {
                $raceCoin->creditFromSwap($user, $verifiedAmount, $txHash);
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'Swap credit failed. Please contact support.'], 500);
        }

        return response()->json([
            'success' => true,
            'amount_usd' => number_format($verifiedAmount, 2, '.', ''),
            'coins_credited' => $coinsCredited,
            'message' => "Swap complete — {$coinsCredited} Race Coin credited.",
        ]);
    }

    public function authorizeTrade(Request $request, SwapTradeAuthService $auth): JsonResponse
    {
        $validated = $request->validate([
            // Member panel: Internal route only (1). Pancake (2) disabled.
            'route' => ['required', 'integer', 'in:1'],
            'side' => ['required', 'integer', 'in:1,2'],
            'amount_wei' => ['required', 'regex:/^[0-9]+$/'],
            'min_out_wei' => ['required', 'regex:/^[0-9]+$/'],
        ]);

        try {
            $payload = $auth->authorize(
                $request->user(),
                (int) $validated['route'],
                (int) $validated['side'],
                (string) $validated['amount_wei'],
                (string) $validated['min_out_wei'],
                (int) config('blockchain.swap_auth_ttl_seconds', 300),
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'auth' => $payload]);
    }

    /**
     * Persist Internal Swap tx after on-chain confirmation (member must be system ID).
     */
    public function recordTransaction(Request $request, SwapTransactionRecorder $recorder): JsonResponse
    {
        $validated = $request->validate([
            'side' => ['required', 'string', 'in:buy,sell'],
            'amount_in' => ['required', 'numeric', 'min:0'],
            'amount_out' => ['nullable', 'numeric', 'min:0'],
            'fee_usdt' => ['nullable', 'numeric', 'min:0'],
            'price_usdt_per_race' => ['nullable', 'numeric', 'min:0'],
            'tx_hash' => ['required', 'string', 'regex:/^0x[a-fA-F0-9]{64}$/'],
            'block_number' => ['nullable', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        $idActivated = $user->id_activated_at !== null || $user->participation_activated_at !== null;
        if ($user->member_number === null || $user->is_blocked) {
            return response()->json(['error' => 'Only system members can record Internal Swap.'], 403);
        }
        if ($validated['side'] === 'sell' && ! $idActivated) {
            return response()->json(['error' => 'Sell is available after your Member ID is activated.'], 403);
        }

        try {
            $row = $recorder->recordForUser($user, [
                'side' => $validated['side'],
                'amount_in' => $validated['amount_in'],
                'amount_out' => $validated['amount_out'] ?? null,
                'fee_usdt' => $validated['fee_usdt'] ?? null,
                'price_usdt_per_race' => $validated['price_usdt_per_race'] ?? null,
                'tx_hash' => strtolower($validated['tx_hash']),
                'block_number' => $validated['block_number'] ?? null,
                'status' => SwapTransaction::STATUS_CONFIRMED,
                'source' => 'client',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'id' => $row->id,
            'tx_hash' => $row->tx_hash,
        ]);
    }

    public function makeWholeBuy(Request $request, SwapBuyMakeWholeService $makeWhole): JsonResponse
    {
        $validated = $request->validate([
            'tx_hash' => ['required', 'string', 'regex:/^0x[a-fA-F0-9]{64}$/'],
        ]);

        $result = $makeWhole->makeWhole($request->user(), $validated['tx_hash']);

        return response()->json([
            'success' => true,
            'rebated' => $result['rebated'],
            'already_done' => $result['already_done'],
            'race_amount' => $result['race_amount'],
            'mint_tx_hash' => $result['mint_tx_hash'],
        ]);
    }

    public function activateId(Request $request, RaceCoinService $raceCoin): RedirectResponse
    {
        $user = $request->user();

        try {
            $raceCoin->activateIdWithCoins($user);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['race_coin' => $e->getMessage()]);
        }

        return back()->with('status', __('Your member ID is now active. Race Coin has been deducted from your balance.'));
    }
}
