<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\BlockchainEngineStake;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

/**
 * View data for company fund report (formerly Orchid AdminMonthlyReportScreen).
 */
final class MonthlyFinanceReportPresenter
{
    public function __construct(
        private readonly MonthlyFinanceReportService $reports,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $tz = $this->reports->businessTimezone();
        $now = Carbon::now($tz);
        $monthStart = $now->copy()->startOfMonth()->toDateString();
        $monthEnd = $now->copy()->endOfMonth()->toDateString();

        $filter = $request->input('filter', []);
        $startDate = is_string($filter['start_date'] ?? null) ? trim((string) $filter['start_date']) : '';
        $endDate = is_string($filter['end_date'] ?? null) ? trim((string) $filter['end_date']) : '';

        $search = trim((string) $request->input('search', ''));
        $stakeChannel = (string) $request->input('stake_channel', 'pure');
        if (! in_array($stakeChannel, ['pure', 'all', 'ico', 'wallet_race'], true)) {
            $stakeChannel = 'pure';
        }
        $listSource = match ($stakeChannel) {
            'ico' => BlockchainEngineStake::SOURCE_ICO,
            'wallet_race' => BlockchainEngineStake::SOURCE_WALLET_RACE,
            'pure' => 'pure',
            default => null,
        };

        $reportTab = (string) $request->input('tab', 'stakes');
        if (! in_array($reportTab, ['stakes', 'withdrawals', 'compounds', 'swaps', 'breakdown'], true)) {
            $reportTab = 'stakes';
        }

        $periodRequested = $request->query('run') === '1'
            && $startDate !== ''
            && $endDate !== '';

        $thisMonth = $this->reports->build($monthStart, $monthEnd);

        $report = null;
        $periodStakes = null;
        $periodWithdrawals = null;
        $periodCompounds = null;
        $periodSwaps = null;
        $swapTotals = null;

        if ($periodRequested) {
            try {
                $report = $this->reports->build($startDate, $endDate);
                $swapTotals = $this->reports->stakeChannelTotals(
                    $startDate,
                    $endDate,
                    BlockchainEngineStake::SOURCE_WALLET_RACE,
                    $search,
                );
                if ($reportTab === 'stakes') {
                    $stakeOrder = Schema::hasTable('blockchain_participations')
                        ? 'blockchain_engine_stakes.created_at'
                        : 'created_at';
                    $periodStakes = $this->reports->stakesInPeriod($startDate, $endDate, $search, $listSource)
                        ->orderByDesc($stakeOrder)
                        ->paginate(50)
                        ->withQueryString();
                }
                if ($reportTab === 'withdrawals') {
                    $periodWithdrawals = $this->reports->withdrawalsInPeriod($startDate, $endDate, $search)
                        ->orderByDesc('updated_at')
                        ->paginate(50)
                        ->withQueryString();
                }
                if ($reportTab === 'compounds') {
                    $periodCompounds = Schema::hasTable('virtual_stake_compounds')
                        ? $this->reports->compoundsInPeriod($startDate, $endDate, $search)
                            ->orderByDesc('created_at')
                            ->paginate(50)
                            ->withQueryString()
                        : new LengthAwarePaginator([], 0, 50);
                }
                if ($reportTab === 'swaps') {
                    $periodSwaps = Schema::hasTable('user_fund_transactions')
                        ? $this->reports->swapsInPeriod($startDate, $endDate, $search)
                            ->orderByDesc('created_at')
                            ->paginate(50)
                            ->withQueryString()
                        : new LengthAwarePaginator([], 0, 50);
                }
            } catch (\Illuminate\Validation\ValidationException $e) {
                $report = ['error' => collect($e->errors())->flatten()->first()];
            } catch (\Throwable $e) {
                report($e);
                $report = ['error' => __('Report failed: :msg', ['msg' => $e->getMessage()])];
            }

            $periodCompounds ??= $reportTab === 'compounds'
                ? new LengthAwarePaginator([], 0, 50)
                : null;
            $periodSwaps ??= $reportTab === 'swaps'
                ? new LengthAwarePaginator([], 0, 50)
                : null;
        }

        return [
            'filter' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'search' => $search,
            'stake_channel' => $stakeChannel,
            'report_tab' => $reportTab,
            'swap_totals' => $swapTotals,
            'period_requested' => $periodRequested,
            'this_month' => $thisMonth,
            'this_month_label' => $now->format('F Y'),
            'report' => $report,
            'period_stakes' => $periodStakes,
            'period_withdrawals' => $periodWithdrawals,
            'period_compounds' => $periodCompounds,
            'period_swaps' => $periodSwaps,
        ];
    }
}