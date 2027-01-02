<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\IncomeRaceSettlement;
use App\Models\User;
use App\Services\Income\IncomeRaceSettlementService;
use App\Services\Income\RaceCoinService;
use App\Services\Income\WalletBalanceService;
use App\Support\MemberCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Filament\Notifications\Notification;
class DataIncomeRaceSettlePage extends DataBridgePage
{
    protected static ?string $slug = 'income-race-settle';

    protected function orchidView(): string
    {
        return 'orchid.income-race-settle';
    }

protected function pageData(): array
    {
        $raceCoin = app(RaceCoinService::class);
        $wallets = app(WalletBalanceService::class);
        $price = $raceCoin->formattedPriceUsd(4);
        $multisig = (string) config('blockchain.contracts.multisig', '0xd656Aba082159dC68E15F6Dabc07A8184edc4A39');
        $raceToken = (string) config('blockchain.contracts.race_token', '');

        $members = User::query()
            ->whereNotNull('wallet_address')
            ->where('wallet_address', '!=', '')
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'name', 'email', 'member_number', 'wallet_address']);

        $eligible = [];
        foreach ($members as $user) {
            $bal = (float) $wallets->virtualIncomeBalance($user);
            if ($bal < 1) {
                continue;
            }
            $eligible[] = [
                'id' => $user->id,
                'member' => MemberCode::format($user->member_number).' · '.$user->email,
                'wallet' => $user->wallet_address,
                'usdt' => number_format($bal, 4, '.', ''),
                'race' => $raceCoin->coinsForUsdt($bal),
            ];
        }

        $settlements = IncomeRaceSettlement::query()
            ->with('user:id,name,email,member_number')
            ->latest('id')
            ->limit(50)
            ->get();

        $active = IncomeRaceSettlement::query()
            ->with('user:id,name,email,member_number')
            ->whereIn('status', [
                IncomeRaceSettlement::STATUS_QUEUED,
                IncomeRaceSettlement::STATUS_SUBMITTED,
            ])
            ->latest('id')
            ->first();

        return [
            'race_price_usd' => $price,
            'multisig_contract' => $multisig,
            'race_token' => $raceToken,
            'eligible_count' => count($eligible),
            'eligible_rows' => $eligible,
            'settlements' => $settlements,
            'queue_user_id' => null,
            'complete_settlement_id' => $active?->id,
            'tx_hash' => null,
            'multisig_tx_id' => $active?->multisig_tx_id,
            'active_settlement' => $active,
            'multisig_signers' => [
                '0xCc2B87f8E8AABc295e1119E186c3021bA6F32339',
                '0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24',
                '0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150',
                '0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA',
                '0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9',
            ],
        ];
    }

    public function queue(Request $request, IncomeRaceSettlementService $svc): RedirectResponse
    {
        $data = $request->validate([
            'queue_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        try {
            $user = User::query()->findOrFail((int) $data['queue_user_id']);
            $row = $svc->queue($user, $request->user());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title(__('Could not queue settlement.'))->send();

            return redirect(static::getUrl());
        }

        Notification::make()->title(__('Queued settlement #:id — :usdt USDT → :race RACE. Use Multisig buttons below.', [
            'id' => $row->id,
            'usdt' => $row->usdt_amount,
            'race' => $row->race_amount,
        ]))->send();

        return redirect(static::getUrl());
    }

    public function saveMultisigTxId(Request $request, IncomeRaceSettlementService $svc): RedirectResponse
    {
        $data = $request->validate([
            'complete_settlement_id' => ['required', 'integer', 'exists:income_race_settlements,id'],
            'multisig_tx_id' => ['required', 'integer', 'min:0'],
        ]);

        $row = IncomeRaceSettlement::query()->findOrFail((int) $data['complete_settlement_id']);
        $svc->markSubmitted($row, (int) $data['multisig_tx_id']);

        Notification::make()->title(__('Settlement #:id marked submitted (Multisig tx #:txid). After 3 confirmations, paste tx hash and Mark completed.', [
            'id' => $row->id,
            'txid' => $data['multisig_tx_id'],
        ]))->send();

        return redirect(static::getUrl());
    }

    public function complete(Request $request, IncomeRaceSettlementService $svc): RedirectResponse
    {
        $data = $request->validate([
            'complete_settlement_id' => ['required', 'integer', 'exists:income_race_settlements,id'],
            'tx_hash' => ['required', 'string', 'min:66', 'max:80'],
        ]);

        $row = IncomeRaceSettlement::query()->findOrFail((int) $data['complete_settlement_id']);
        $svc->markCompleted($row, (string) $data['tx_hash']);

        Toast::success(__('Settlement #:id completed. Virtual USDT debited; RACE was sent on-chain.', [
            'id' => $row->id,
        ]));

        return redirect(static::getUrl());
    }

    public function cancel(Request $request, IncomeRaceSettlementService $svc): RedirectResponse
    {
        $id = (int) $request->input('id');
        $row = IncomeRaceSettlement::query()->findOrFail($id);
        $svc->cancel($row);
        Notification::make()->title(__('Settlement #:id cancelled.', ['id' => $id]))->send();

        return redirect(static::getUrl());
    }
}
