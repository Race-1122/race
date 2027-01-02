<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\BlockchainEngineStake;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\FinanceReportCompoundListLayout;
use App\Orchid\Layouts\Data\FinanceReportStakeListLayout;
use App\Orchid\Layouts\Data\FinanceReportSwapListLayout;
use App\Orchid\Layouts\Data\FinanceReportWithdrawalListLayout;
use App\Services\Admin\MonthlyFinanceReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\DateTimer;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminMonthlyReportScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(MonthlyFinanceReportService $reports, Request $request): iterable
    {
        $tz = $reports->businessTimezone();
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

        $thisMonth = $reports->build($monthStart, $monthEnd);

        $report = null;
        $periodStakes = null;
        $periodWithdrawals = null;
        $periodCompounds = null;
        $periodSwaps = null;
        $swapTotals = null;
        if ($periodRequested) {
            try {
                $report = $reports->build($startDate, $endDate);
                $swapTotals = $reports->stakeChannelTotals(
                    $startDate,
                    $endDate,
                    BlockchainEngineStake::SOURCE_WALLET_RACE,
                    $search,
                );
                if ($reportTab === 'stakes') {
                    $stakeOrder = Schema::hasTable('blockchain_participations')
                        ? 'blockchain_engine_stakes.created_at'
                        : 'created_at';
                    $periodStakes = $reports->stakesInPeriod($startDate, $endDate, $search, $listSource)
                        ->orderByDesc($stakeOrder)
                        ->paginate(50)
                        ->withQueryString();
                }
                if ($reportTab === 'withdrawals') {
                    $periodWithdrawals = $reports->withdrawalsInPeriod($startDate, $endDate, $search)
                        ->orderByDesc('updated_at')
                        ->paginate(50)
                        ->withQueryString();
                }
                if ($reportTab === 'compounds') {
                    $periodCompounds = Schema::hasTable('virtual_stake_compounds')
                        ? $reports->compoundsInPeriod($startDate, $endDate, $search)
                            ->orderByDesc('created_at')
                            ->paginate(50)
                            ->withQueryString()
                        : new LengthAwarePaginator([], 0, 50);
                }
                if ($reportTab === 'swaps') {
                    $periodSwaps = Schema::hasTable('user_fund_transactions')
                        ? $reports->swapsInPeriod($startDate, $endDate, $search)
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

    public function name(): ?string
    {
        return __('Company fund report');
    }

    public function description(): ?string
    {
        return __('Transparent fund IN (stake index), fund OUT (withdrawals paid), compounds, and clickable stake / withdrawal lists for any date range.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        $showPeriod = request()->query('run') === '1';
        $tab = (string) request()->input('tab', 'stakes');

        $layouts = [
            Layout::view('orchid.monthly-finance-report'),
            Layout::rows([
                DateTimer::make('filter.start_date')
                    ->title(__('Start date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required(),
                DateTimer::make('filter.end_date')
                    ->title(__('End date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required(),
                Select::make('stake_channel')
                    ->title(__('Stake list filter'))
                    ->options([
                        'pure' => __('New deposits (ICO + swap stake)'),
                        'all' => __('All engine stakes'),
                        'ico' => __('ICO stakes only'),
                        'wallet_race' => __('Swap → stake only'),
                    ]),
                Input::make('search')
                    ->title(__('Search'))
                    ->placeholder(__('Member ID, RC number, wallet, tx, address…')),
                Button::make(__('Run report'))
                    ->icon('bs.play-fill')
                    ->method('runReport'),
            ])->title(__('Date range')),
        ];

        if ($showPeriod) {
            $layouts[] = Layout::view('orchid.finance-report-hub');

            if ($tab === 'stakes') {
                $layouts[] = FinanceReportStakeListLayout::class;
            } elseif ($tab === 'withdrawals') {
                $layouts[] = FinanceReportWithdrawalListLayout::class;
            } elseif ($tab === 'compounds') {
                $layouts[] = FinanceReportCompoundListLayout::class;
            } elseif ($tab === 'swaps') {
                $layouts[] = FinanceReportSwapListLayout::class;
            } else {
                $layouts[] = Layout::view('orchid.monthly-finance-channels');
            }
        }

        return $layouts;
    }

    public function runReport(Request $request, MonthlyFinanceReportService $reports): RedirectResponse
    {
        $validated = $request->validate(
            [
                'filter.start_date' => ['required', 'date'],
                'filter.end_date' => ['required', 'date', 'after_or_equal:filter.start_date'],
                'search' => ['nullable', 'string', 'max:120'],
                'stake_channel' => ['nullable', 'string', 'in:pure,all,ico,wallet_race'],
            ],
            [
                'filter.end_date.after_or_equal' => __('End date must be on or after the start date.'),
            ],
        );

        $params = [
            'run' => 1,
            'filter' => $validated['filter'],
            'search' => trim((string) ($validated['search'] ?? '')),
            'stake_channel' => $validated['stake_channel'] ?? 'all',
            'tab' => $request->input('tab', 'stakes'),
        ];

        try {
            $reports->build(
                (string) $validated['filter']['start_date'],
                (string) $validated['filter']['end_date'],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('platform.data.monthly-report', $params)
                ->withErrors($e->errors());
        }

        return redirect()->route('platform.data.monthly-report', array_filter($params, static function ($value): bool {
            return $value !== null && $value !== '';
        }));
    }
}