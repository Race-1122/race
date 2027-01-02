<?php

namespace App\Services\Blockchain;

use App\Models\LedgerEntry;
use App\Models\SwapTransaction;
use App\Models\User;
use App\Services\Income\CompanyReserveLedger;
use App\Services\Income\LedgerWriter;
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

        $row = SwapTransaction::query()->create([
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
        $this->creditCompanyFund($row);

        return $row;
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

            $row = SwapTransaction::query()->create([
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
            $this->creditCompanyFund($row);

            return $row;
        } catch (\Throwable $e) {
            Log::warning('SwapTransactionRecorder failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Buy: member USDT enters the company. Sell: company USDT leaves to the member.
     * Safe to call again; one ledger row per swap.
     */
    public function creditCompanyFund(SwapTransaction $row): void
    {
        if ($row->status === SwapTransaction::STATUS_FAILED) {
            return;
        }

        $exists = LedgerEntry::query()
            ->where('entry_type', LedgerEntry::TYPE_INTERNAL_SWAP_COMPANY)
            ->where('reference_type', 'swap_transaction')
            ->where('reference_id', $row->id)
            ->exists();
        if ($exists) {
            return;
        }

        $buy = $row->side === SwapTransaction::SIDE_BUY;
        $raw = $buy ? (string) $row->amount_in : (string) ($row->amount_out ?? '0');
        $amount = number_format((float) $raw, 2, '.', '');
        if (bccomp($amount, '0', 2) <= 0) {
            return;
        }
        if (! $buy) {
            $amount = '-'.$amount;
        }

        app(LedgerWriter::class)->record(
            app(CompanyReserveLedger::class)->user(),
            LedgerEntry::TYPE_INTERNAL_SWAP_COMPANY,
            $amount,
            'swap_transaction',
            (int) $row->id,
            [
                'side' => $row->side,
                'tx_hash' => $row->tx_hash,
                'user_id' => $row->user_id,
                'member_number' => $row->member_number,
                'note' => $buy
                    ? 'Internal Swap buy — USDT received by the company'
                    : 'Internal Swap sell — USDT paid out by the company',
            ],
        );
    }

    public function syncMissingCompanyFunds(int $limit = 500): int
    {
        $doneIds = LedgerEntry::query()
            ->where('entry_type', LedgerEntry::TYPE_INTERNAL_SWAP_COMPANY)
            ->where('reference_type', 'swap_transaction')
            ->pluck('reference_id');

        $rows = SwapTransaction::query()
            ->where('status', '!=', SwapTransaction::STATUS_FAILED)
            ->when($doneIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $doneIds->all()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $n = 0;
        foreach ($rows as $row) {
            $this->creditCompanyFund($row);
            $n++;
        }

        return $n;
    }
}
