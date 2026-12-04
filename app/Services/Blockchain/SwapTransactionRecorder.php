<?php

namespace App\Services\Blockchain;

use App\Models\SwapTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Log;

final class SwapTransactionRecorder
{
    /**
     * @param  array{
     *   side: string,
     *   amount_in: string|float,
     *   amount_out?: string|float|null,
     *   fee_usdt?: string|float|null,
     *   price_usdt_per_race?: string|float|null,
     *   tx_hash: string,
     *   block_number?: int|null,
     *   status?: string,
     *   source?: string,
     *   meta?: array<string, mixed>|null
     * }  $data
     */
    public function recordForUser(User $user, array $data): SwapTransaction
    {
        $txHash = strtolower(trim((string) ($data['tx_hash'] ?? '')));
        if (! preg_match('/^0x[a-f0-9]{64}$/', $txHash)) {
            throw new \InvalidArgumentException('Invalid swap tx hash.');
        }

        $side = strtolower((string) ($data['side'] ?? ''));
        if (! in_array($side, [SwapTransaction::SIDE_BUY, SwapTransaction::SIDE_SELL], true)) {
            throw new \InvalidArgumentException('Invalid swap side.');
        }

        $existing = SwapTransaction::query()->where('tx_hash', $txHash)->first();
        if ($existing) {
            return $existing;
        }

        $wallet = strtolower(trim((string) ($user->wallet_address ?? '')));

        return SwapTransaction::query()->create([
            'user_id' => $user->id,
            'member_number' => $user->member_number !== null ? (string) $user->member_number : null,
            'wallet_address' => $wallet,
            'side' => $side,
            'route' => SwapTransaction::ROUTE_INTERNAL,
            'amount_in' => number_format((float) ($data['amount_in'] ?? 0), 18, '.', ''),
            'amount_out' => isset($data['amount_out'])
                ? number_format((float) $data['amount_out'], 18, '.', '')
                : null,
            'fee_usdt' => isset($data['fee_usdt'])
                ? number_format((float) $data['fee_usdt'], 18, '.', '')
                : null,
            'price_usdt_per_race' => isset($data['price_usdt_per_race'])
                ? number_format((float) $data['price_usdt_per_race'], 18, '.', '')
                : null,
            'token_in' => $side === SwapTransaction::SIDE_BUY ? 'USDT' : 'RACE',
            'token_out' => $side === SwapTransaction::SIDE_BUY ? 'RACE' : 'USDT',
            'tx_hash' => $txHash,
            'block_number' => isset($data['block_number']) ? (int) $data['block_number'] : null,
            'status' => (string) ($data['status'] ?? SwapTransaction::STATUS_CONFIRMED),
            'source' => (string) ($data['source'] ?? 'client'),
            'meta' => $data['meta'] ?? null,
        ]);
    }

    /**
     * Indexer path — resolve user by wallet when possible.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordFromChain(array $data): ?SwapTransaction
    {
        try {
            $txHash = strtolower(trim((string) ($data['tx_hash'] ?? '')));
            if (! preg_match('/^0x[a-f0-9]{64}$/', $txHash)) {
                return null;
            }
            if (SwapTransaction::query()->where('tx_hash', $txHash)->exists()) {
                return SwapTransaction::query()->where('tx_hash', $txHash)->first();
            }

            $wallet = strtolower(trim((string) ($data['wallet_address'] ?? '')));
            $user = $wallet !== '' ? User::query()->where('wallet_address', $wallet)->first() : null;

            if ($user) {
                return $this->recordForUser($user, array_merge($data, [
                    'source' => 'indexer',
                    'status' => SwapTransaction::STATUS_CONFIRMED,
                ]));
            }

            $side = strtolower((string) ($data['side'] ?? ''));

            return SwapTransaction::query()->create([
                'user_id' => null,
                'member_number' => null,
                'wallet_address' => $wallet,
                'side' => $side,
                'route' => SwapTransaction::ROUTE_INTERNAL,
                'amount_in' => number_format((float) ($data['amount_in'] ?? 0), 18, '.', ''),
                'amount_out' => isset($data['amount_out'])
                    ? number_format((float) $data['amount_out'], 18, '.', '')
                    : null,
                'fee_usdt' => isset($data['fee_usdt'])
                    ? number_format((float) $data['fee_usdt'], 18, '.', '')
                    : null,
                'price_usdt_per_race' => isset($data['price_usdt_per_race'])
                    ? number_format((float) $data['price_usdt_per_race'], 18, '.', '')
                    : null,
                'token_in' => $side === SwapTransaction::SIDE_BUY ? 'USDT' : 'RACE',
                'token_out' => $side === SwapTransaction::SIDE_BUY ? 'RACE' : 'USDT',
                'tx_hash' => $txHash,
                'block_number' => isset($data['block_number']) ? (int) $data['block_number'] : null,
                'status' => SwapTransaction::STATUS_CONFIRMED,
                'source' => 'indexer',
                'meta' => array_merge($data['meta'] ?? [], ['unlinked_wallet' => true]),
            ]);
        } catch (\Throwable $e) {
            Log::warning('SwapTransactionRecorder failed', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
