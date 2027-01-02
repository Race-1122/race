<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\SwapTransaction;
use Illuminate\Support\Facades\Schema;

/**
 * Confirmed internal-swap USDT fees recorded in swap_transactions (SELL 2%; BUY 0%).
 */
final class SwapFeeCollectedTotals
{
    /**
     * @return array{
     *     ok: bool,
     *     error: ?string,
     *     buy: array{total_usdt: string, count: int, today_usdt: string, today_count: int},
     *     sell: array{total_usdt: string, count: int, today_usdt: string, today_count: int},
     *     combined_usdt: string
     * }
     */
    public function read(): array
    {
        $emptySide = [
            'total_usdt' => '0.00',
            'count' => 0,
            'today_usdt' => '0.00',
            'today_count' => 0,
        ];

        if (! Schema::hasTable((new SwapTransaction)->getTable())) {
            return [
                'ok' => false,
                'error' => 'Swap history table is not available yet.',
                'buy' => $emptySide,
                'sell' => $emptySide,
                'combined_usdt' => '0.00',
            ];
        }

        $feeExpr = $this->feeSqlExpression();
        $today = now(config('app.timezone', 'UTC'))->toDateString();

        try {
            $buy = $this->aggregate(SwapTransaction::SIDE_BUY, $feeExpr, $today);
            $sell = $this->aggregate(SwapTransaction::SIDE_SELL, $feeExpr, $today);
            $combined = bcadd($buy['total_raw'], $sell['total_raw'], 6);

            return [
                'ok' => true,
                'error' => null,
                'buy' => [
                    'total_usdt' => $buy['total_usdt'],
                    'count' => $buy['count'],
                    'today_usdt' => $buy['today_usdt'],
                    'today_count' => $buy['today_count'],
                ],
                'sell' => [
                    'total_usdt' => $sell['total_usdt'],
                    'count' => $sell['count'],
                    'today_usdt' => $sell['today_usdt'],
                    'today_count' => $sell['today_count'],
                ],
                'combined_usdt' => $this->formatUsd($combined),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'buy' => $emptySide,
                'sell' => $emptySide,
                'combined_usdt' => '0.00',
            ];
        }
    }

    /**
     * @return array{total_raw: string, total_usdt: string, count: int, today_usdt: string, today_count: int}
     */
    private function aggregate(string $side, string $feeExpr, string $today): array
    {
        $base = SwapTransaction::query()
            ->where('status', SwapTransaction::STATUS_CONFIRMED)
            ->where('side', $side);

        $all = (clone $base)
            ->selectRaw("COALESCE(SUM({$feeExpr}), 0) as fee_sum, COUNT(*) as cnt")
            ->first();

        $todayRow = (clone $base)
            ->whereDate('created_at', $today)
            ->selectRaw("COALESCE(SUM({$feeExpr}), 0) as fee_sum, COUNT(*) as cnt")
            ->first();

        $totalRaw = (string) ($all->fee_sum ?? '0');

        return [
            'total_raw' => $totalRaw,
            'total_usdt' => $this->formatUsd($totalRaw),
            'count' => (int) ($all->cnt ?? 0),
            'today_usdt' => $this->formatUsd((string) ($todayRow->fee_sum ?? '0')),
            'today_count' => (int) ($todayRow->cnt ?? 0),
        ];
    }

    private function feeSqlExpression(): string
    {
        // Mirror Swap.jsx: sell net has 2% removed; buy records fee_usdt as null.
        return 'COALESCE(fee_usdt, CASE WHEN side = \'sell\' AND amount_out > 0 THEN amount_out / 0.98 * 0.02 ELSE 0 END)';
    }

    private function formatUsd(string $amount): string
    {
        return number_format((float) $amount, 2, '.', ',');
    }
}