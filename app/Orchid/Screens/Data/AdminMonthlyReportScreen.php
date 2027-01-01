<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\FinanceReportStakeListLayout;
use App\Services\Admin\MonthlyFinanceReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\DateTimer;
use Orchid\Screen\Fields\Input;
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
        $startDate = is_string($filter['start_date'] ?? null) && $filter['start_date'] !== ''
            ? (string) $filter['start_date']
            : $monthStart;
        $endDate = is_string($filter['end_date'] ?? null) && $filter['end_date'] !== ''
            ? (string) $filter['end_date']
            : $monthEnd;

        $search = trim((string) $request->input('search', ''));

        $thisMonth = $reports->build($monthStart, $monthEnd);

        $report = null;
        $periodStakes = null;
        try {
            $report = $reports->build($startDate, $endDate);
            $periodStakes = $reports->stakesInPeriod($startDate, $endDate, $search)
                ->orderByDesc('created_at')
                ->paginate(50)
                ->withQueryString();
        } catch (\Illuminate\Validation\ValidationException $e) {
            $report = ['error' => collect($e->errors())->flatten()->first()];
        }

        return [
            'filter' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'search' => $search,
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
        return __('This month updates automatically. Pick any date range for stake totals, utility price per stake, and withdrawals (Asia/Kolkata).');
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
        return [
            Layout::view('orchid.monthly-finance-report'),
            Layout::rows([
                DateTimer::make('filter.start_date')
                    ->title(__('Start date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required()
                    ->help(__('First day included.')),
                DateTimer::make('filter.end_date')
                    ->title(__('End date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required()
                    ->help(__('Last day included. Must be on or after start date.')),
                Input::make('search')
                    ->title(__('Search stakes (optional)'))
                    ->placeholder(__('Member ID, RC number, wallet, tx…'))
                    ->help(__('Filters the stake list below; totals still include all stakes in the date range.')),
                Button::make(__('Apply range'))
                    ->icon('bs.file-earmark-bar-graph')
                    ->method('runReport'),
            ])->title(__('Custom period')),
            FinanceReportStakeListLayout::class,
        ];
    }

    public function runReport(Request $request, MonthlyFinanceReportService $reports): RedirectResponse
    {
        $validated = $request->validate(
            [
                'filter.start_date' => ['required', 'date'],
                'filter.end_date' => ['required', 'date', 'after_or_equal:filter.start_date'],
                'search' => ['nullable', 'string', 'max:120'],
            ],
            [
                'filter.end_date.after_or_equal' => __('End date must be on or after the start date.'),
            ],
        );

        try {
            $reports->build(
                (string) $validated['filter']['start_date'],
                (string) $validated['filter']['end_date'],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('platform.data.monthly-report', [
                    'filter' => $validated['filter'],
                    'search' => $validated['search'] ?? '',
                ])
                ->withErrors($e->errors());
        }

        return redirect()->route('platform.data.monthly-report', array_filter([
            'filter' => $validated['filter'],
            'search' => trim((string) ($validated['search'] ?? '')) ?: null,
        ]));
    }
}