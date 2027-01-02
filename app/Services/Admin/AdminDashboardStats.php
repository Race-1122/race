<?php

namespace App\Services\Admin;

use App\Models\BlockchainParticipation;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\RaceCoinSwap;
use App\Models\SwapTransaction;
use App\Models\User;
use App\Models\UserWallet;
use App\Models\Withdrawal;
use App\Services\Blockchain\BuyDistributionBalanceReader;
use App\Services\Blockchain\RaceInternalSwapPriceService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AdminDashboardStats
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function summarize(): array
    {
        $ttl = max(0, (int) config('cache.admin_dashboard_stats_seconds', 120));

        if ($ttl === 0) {
            return $this->buildSummary();
        }

        try {
            return Cache::remember('admin.dashboard_stats.v2', $ttl, fn (): array => $this->buildSummary());
        } catch (Throwable $e) {
            Log::warning('Admin dashboard cache unavailable, building live', ['exception' => $e]);

            return $this->buildSummary();
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function buildSummary(): array
    {
        $today = Carbon::now((string) config('income.claim.timezone', 'Asia/Kolkata'))->startOfDay()->utc();
        $liquidity = app(RaceInternalSwapPriceService::class)->reservesSnapshot();

        return [
            'deposits' => $this->whenTable(
                (new LedgerEntry)->getTable(),
                fn () => $this->ledgerMetric(
                    LedgerEntry::query()
                        ->production()
                        ->where('entry_type', LedgerEntry::TYPE_WALLET_DEPOSIT),
                    $today,
                    absAmount: true,
                ),
            ),
            'withdrawals' => $this->whenTable(
                (new Withdrawal)->getTable(),
                fn () => $this->tableMetric(Withdrawal::query(), $today, 'amount_usd'),
            ),
            'users' => $this->whenTable(
                (new User)->getTable(),
                fn () => $this->userMetric($today),
            ),
            'stakes' => $this->whenTable(
                (new BlockchainParticipation)->getTable(),
                fn () => $this->stakeParticipationMetric($today),
            ),
            'investments' => $this->whenTable(
                (new Investment)->getTable(),
                fn () => $this->tableMetric(Investment::query(), $today, 'amount_usd'),
            ),
            'income_payouts' => $this->whenTable(
                (new LedgerEntry)->getTable(),
                fn () => $this->ledgerMetric(
                    LedgerEntry::query()
                        ->production()
                        ->whereNotIn('entry_type', [
                            LedgerEntry::TYPE_WALLET_DEPOSIT,
                            LedgerEntry::TYPE_WALLET_WITHDRAWAL,
                            LedgerEntry::TYPE_INVESTMENT_DEBIT,
                        ])
                        ->where('amount_usd', '>', 0),
                    $today,
                ),
            ),
            'race_coin_swaps' => $this->whenTable(
                (new RaceCoinSwap)->getTable(),
                fn () => $this->tableMetric(
                    RaceCoinSwap::query()->where('swap_type', RaceCoinSwap::TYPE_SWAP_CREDIT),
                    $today,
                    'usdt_amount',
                ),
            ),
            'race_coin_supply' => $this->whenTable(
                (new UserWallet)->getTable(),
                fn () => $this->raceCoinSupplyMetric(),
            ),
            'company_swap' => $this->whenTable(
                (new SwapTransaction)->getTable(),
                fn () => $this->companySwapMetric($today),
            ),
            'liquidity' => $liquidity,
            'buy_split' => app(BuyDistributionBalanceReader::class)->read(),
            'live_price' => [
                'price_usd' => $liquidity['price_usd'] ?? null,
                'source' => 'InternalSwap',
                'ok' => (bool) ($liquidity['ok'] ?? false),
            ],
        ];
    }

    /**
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function whenTable(string $table, callable $callback): array
    {
        if (! Schema::hasTable($table)) {
            return $this->emptyMetric($table === (new User)->getTable());
        }

        return $callback();
    }

    /**
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function emptyMetric(bool $countOnly = false): array
    {
        return [
            'today_count' => 0,
            'today_amount' => $countOnly ? '0' : $this->formatMoney(0),
            'total_count' => 0,
            'total_amount' => $countOnly ? '0' : $this->formatMoney(0),
            'is_count_only' => $countOnly,
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function tableMetric(Builder $query, CarbonInterface $today, string $amountColumn): array
    {
        $todayQ = (clone $query)->where('created_at', '>=', $today);
        $beforeQ = (clone $query)->where('created_at', '<', $today);

        return [
            'today_count' => (int) $todayQ->count(),
            'today_amount' => $this->formatMoney((clone $todayQ)->sum($amountColumn)),
            'total_count' => (int) $beforeQ->count(),
            'total_amount' => $this->formatMoney((clone $beforeQ)->sum($amountColumn)),
            'is_count_only' => false,
        ];
    }

    /**
     * @param  Builder<LedgerEntry>  $query
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function ledgerMetric(Builder $query, CarbonInterface $today, bool $absAmount = false): array
    {
        $todayQ = (clone $query)->where('created_at', '>=', $today);
        $beforeQ = (clone $query)->where('created_at', '<', $today);
        $todayCount = (int) $todayQ->count();
        $beforeCount = (int) $beforeQ->count();

        if ($absAmount) {
            $todayAmount = $this->sumAbs($todayQ);
            $beforeAmount = $this->sumAbs($beforeQ);
        } else {
            $todayAmount = (float) $todayQ->sum('amount_usd');
            $beforeAmount = (float) $beforeQ->sum('amount_usd');
        }

        return [
            'today_count' => $todayCount,
            'today_amount' => $this->formatMoney($todayAmount),
            'total_count' => $beforeCount,
            'total_amount' => $this->formatMoney($beforeAmount),
            'is_count_only' => false,
        ];
    }

    /**
     * @param  Builder<LedgerEntry>  $query
     */
    private function sumAbs(Builder $query): float
    {
        return (float) ((clone $query)
            ->selectRaw('COALESCE(SUM(ABS(CAST(amount_usd AS DECIMAL(15,2)))), 0) as total')
            ->value('total') ?? 0);
    }

    /**
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function userMetric(CarbonInterface $today): array
    {
        $todayCount = (int) User::query()->where('created_at', '>=', $today)->count();
        $beforeCount = (int) User::query()->where('created_at', '<', $today)->count();

        return [
            'today_count' => $todayCount,
            'today_amount' => (string) $todayCount,
            'total_count' => $beforeCount,
            'total_amount' => (string) $beforeCount,
            'is_count_only' => true,
        ];
    }

    /**
     * Indexed on-chain stakes (same source as Stakes Overview).
     *
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function stakeParticipationMetric(CarbonInterface $today): array
    {
        $todayQ = BlockchainParticipation::query()->where('synced_at', '>=', $today);
        $beforeQ = BlockchainParticipation::query()->where('synced_at', '<', $today);

        return [
            'today_count' => (int) $todayQ->count(),
            'today_amount' => $this->formatMoney((clone $todayQ)->sum('principal_usdt')),
            'total_count' => (int) $beforeQ->count(),
            'total_amount' => $this->formatMoney((clone $beforeQ)->sum('principal_usdt')),
            'is_count_only' => false,
        ];
    }

    /**
     * Internal Swap with the company. Buy USDT comes in. Sell USDT goes out.
     *
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool, buy_today: string, sell_today: string, net_today: string, net_total: string}
     */
    private function companySwapMetric(CarbonInterface $today): array
    {
        $base = SwapTransaction::query()->where('status', '!=', SwapTransaction::STATUS_FAILED);
        $todayQ = (clone $base)->where('created_at', '>=', $today);
        $beforeQ = (clone $base)->where('created_at', '<', $today);
        $buyToday = (float) (clone $todayQ)->where('side', SwapTransaction::SIDE_BUY)->sum('amount_in');
        $sellToday = (float) (clone $todayQ)->where('side', SwapTransaction::SIDE_SELL)->sum('amount_out');
        $buyBefore = (float) (clone $beforeQ)->where('side', SwapTransaction::SIDE_BUY)->sum('amount_in');
        $sellBefore = (float) (clone $beforeQ)->where('side', SwapTransaction::SIDE_SELL)->sum('amount_out');

        return [
            'today_count' => (int) (clone $todayQ)->count(),
            'today_amount' => $this->formatMoney($buyToday - $sellToday),
            'total_count' => (int) (clone $beforeQ)->count(),
            'total_amount' => $this->formatMoney($buyBefore - $sellBefore),
            'is_count_only' => false,
            'buy_today' => $this->formatMoney($buyToday),
            'sell_today' => $this->formatMoney($sellToday),
            'net_today' => $this->formatMoney($buyToday - $sellToday),
            'buy_total' => $this->formatMoney($buyBefore),
            'sell_total' => $this->formatMoney($sellBefore),
            'net_total' => $this->formatMoney($buyBefore - $sellBefore),
        ];
    }

    private function formatMoney(float|string $value): string
    {
        return number_format((float) $value, 2, '.', ',');
    }

    /**
     * @return array{today_count: int, today_amount: string, total_count: int, total_amount: string, is_count_only: bool}
     */
    private function raceCoinSupplyMetric(): array
    {
        $total = (float) (UserWallet::query()->sum('race_coin_balance') ?? 0);

        return [
            'today_count' => 0,
            'today_amount' => number_format($total, 4, '.', ',').' RC',
            'total_count' => (int) UserWallet::query()->where('race_coin_balance', '>', 0)->count(),
            'total_amount' => number_format($total, 4, '.', ',').' RC',
            'is_count_only' => false,
            'is_race_coin' => true,
        ];
    }
}
