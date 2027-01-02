<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\BlockchainParticipation;
use App\Models\LedgerEntry;
use App\Models\SwapTransaction;
use App\Models\Withdrawal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class AdminHubStats
{
    public static function appDayWindow(): array
    {
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $start = Carbon::now($tz)->startOfDay()->utc();
        $end = Carbon::now($tz)->endOfDay()->utc();

        return [$tz, $start, $end, Carbon::now($tz)->toDateString()];
    }

    /**
     * @return array{count: int, paid_net_usd: string, gross_usd: string}
     */
    public static function withdrawalTotals(Builder $base): array
    {
        $q = (clone $base)
            ->where('status', '!=', Withdrawal::STATUS_REJECTED);

        $count = (int) (clone $q)->count();
        $gross = (float) (clone $q)->sum('amount_usd');

        $paidNet = 0.0;
        (clone $q)
            ->where('status', Withdrawal::STATUS_COMPLETED)
            ->where('amount_usd', '>', 0)
            ->select(['id', 'amount_usd', 'team_reward_usd', 'admin_fee_usd', 'fee_usd'])
            ->chunkById(500, function ($rows) use (&$paidNet): void {
                foreach ($rows as $row) {
                    $paidNet += (float) $row->paidNetUsd();
                }
            });

        return [
            'count' => $count,
            'gross_usd' => number_format($gross, 2, '.', ''),
            'paid_net_usd' => number_format($paidNet, 2, '.', ''),
        ];
    }

    /**
     * @return array{count: int, buy_usdt: string, sell_usdt: string}
     */
    public static function swapTransactionTotals(?Carbon $fromUtc = null): array
    {
        $q = SwapTransaction::query()->where('status', '!=', SwapTransaction::STATUS_FAILED);
        if ($fromUtc !== null) {
            $q->where('created_at', '>=', $fromUtc);
        }
        $buy = (float) (clone $q)->where('side', SwapTransaction::SIDE_BUY)->sum('amount_in');
        $sell = (float) (clone $q)->where('side', SwapTransaction::SIDE_SELL)->sum('amount_out');

        return [
            'count' => (int) (clone $q)->count(),
            'buy_usdt' => number_format($buy, 2, '.', ''),
            'sell_usdt' => number_format($sell, 2, '.', ''),
        ];
    }

    /**
     * @return array{count: int, principal_usdt: string}
     */
    public static function stakeParticipationTotals(?Carbon $fromUtc = null, ?Carbon $beforeUtc = null): array
    {
        if (! Schema::hasTable('blockchain_participations')) {
            return ['count' => 0, 'principal_usdt' => '0.00'];
        }

        $q = BlockchainParticipation::query();
        if ($fromUtc !== null) {
            $q->where('synced_at', '>=', $fromUtc);
        }
        if ($beforeUtc !== null) {
            $q->where('synced_at', '<', $beforeUtc);
        }

        return [
            'count' => (int) (clone $q)->count(),
            'principal_usdt' => number_format((float) (clone $q)->sum('principal_usdt'), 2, '.', ''),
        ];
    }

    public static function ledgerCount(?Carbon $fromUtc = null): int
    {
        $q = LedgerEntry::query();
        if ($fromUtc !== null) {
            $q->where('created_at', '>=', $fromUtc);
        }

        return (int) $q->count();
    }
}