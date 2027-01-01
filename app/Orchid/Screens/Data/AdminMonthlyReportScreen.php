<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Models\BlockchainEngineStake;
use App\Orchid\Layouts\Data\FinanceReportStakeListLayout;
use App\Services\Admin\MonthlyFinanceReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $stakeChannel = (string) $request->input('stake_channel', 'all');
        if (! in_array($stakeChannel, ['all', 'ico', 'wallet_race'], true)) {
            $stakeChannel = 'all';
        }
        $listSource = match ($stakeChannel) {
            'ico' => BlockchainEngineStake::SOURCE_ICO,
            'wallet_race' => BlockchainEngineStake::SOURCE_WALLET_RACE,
            default => null,
        };

        $periodRequested = $request->query('run') === '1'
            && $startDate !== ''
            && $endDate !== '';

        $thisMonth = $reports->build($monthStart, $monthEnd);

        $report = null;
        $periodStakes = null;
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
                $periodStakes = $reports->stakesInPeriod($startDate, $endDate, $search, $listSource)
                    ->orderByDesc('created_at')
                    ->paginate(50)
                    ->withQueryString();
            } catch (\Illuminate\Validation\ValidationException $e) {
                $report = ['error' => collect($e->errors())->flatten()->first()];
            }
        }

        return [
            'filter' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'search' => $search,
            'stake_channel' => $stakeChannel,
            'swap_totals' => $swapTotals,
            'period_requested' => $periodRequested,
            'this_month' => $thisMonth,
            'this_month_label' => $now->format('F Y'),
            'report' => $report,
            'period_stakes' => $periodStakes,
        ];
    }

    public function name(): ?string
    {
        return __('Finance & stake reports');
    }

    public function description(): ?string
    {
        return __('This month updates automatically. Choose start and end dates, then Apply range, to see on-chain stake totals (USDT + utility price per row) and withdrawals for those days only.');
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

        $layouts = [
            Layout::view('orchid.monthly-finance-report'),
            Layout::rows([
                DateTimer::make('filter.start_date')
                    ->title(__('Start date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required()
                    ->help(__('First day included (Asia/Kolkata). Example: project launch through today.')),
                DateTimer::make('filter.end_date')
                    ->title(__('End date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required()
                    ->help(__('Last day included. Must be on or after start date.')),
                Select::make('stake_channel')
                    ->title(__('Stake list filter'))
                    ->options([
                        'all' => __('All on-chain stakes'),
                        'ico' => __('ICO — after buy, stake created'),
                        'wallet_race' => __('RACE swap / wallet — then stake'),
                    ])
                    ->help(__('Choose swap to list only post-ICO swap stakes in the date range.')),
                Input::make('search')
                    ->title(__('Search member or wallet'))
                    ->placeholder(__('Member ID, RC number, wallet, tx…'))
                    ->help(__('Works with the filter above. Swap totals below update for matching rows in the date range.')),
                Button::make(__('Apply range'))
                    ->icon('bs.file-earmark-bar-graph')
                    ->method('runReport'),
            ])->title(__('Custom period (on request only)')),
        ];

        if ($showPeriod) {
            $layouts[] = Layout::view('orchid.monthly-finance-period');
            $layouts[] = Layout::view('orchid.monthly-finance-channels');
            $layouts[] = FinanceReportStakeListLayout::class;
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
                'stake_channel' => ['nullable', 'string', 'in:all,ico,wallet_race'],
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