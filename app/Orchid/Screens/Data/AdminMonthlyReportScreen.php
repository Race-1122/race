<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Services\Admin\MonthlyFinanceReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\DateTimer;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminMonthlyReportScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(MonthlyFinanceReportService $reports, Request $request): iterable
    {
        $tz = $reports->businessTimezone();
        $filter = $request->input('filter', []);
        $startDate = is_string($filter['start_date'] ?? null) && $filter['start_date'] !== ''
            ? (string) $filter['start_date']
            : Carbon::now($tz)->startOfMonth()->toDateString();
        $endDate = is_string($filter['end_date'] ?? null) && $filter['end_date'] !== ''
            ? (string) $filter['end_date']
            : Carbon::now($tz)->endOfMonth()->toDateString();

        $report = null;
        try {
            $report = $reports->build($startDate, $endDate);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $report = ['error' => collect($e->errors())->flatten()->first()];
        }

        return [
            'filter' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'report' => $report,
        ];
    }

    public function name(): ?string
    {
        return __('Deposit / withdrawal report (custom dates)');
    }

    public function description(): ?string
    {
        return __('Pick any start and end date — 5 days, 2 months, or longer. The report covers only those calendar days (Asia/Kolkata). Deposit = new stakes; withdrawal = income payouts in that range.');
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
            Layout::rows([
                DateTimer::make('filter.start_date')
                    ->title(__('Start date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required()
                    ->help(__('First day included. Any range length is allowed.')),
                DateTimer::make('filter.end_date')
                    ->title(__('End date'))
                    ->format('Y-m-d')
                    ->enableTime(false)
                    ->required()
                    ->help(__('Last day included. Must be on or after start date.')),
                Button::make(__('Run report'))
                    ->icon('bs.file-earmark-bar-graph')
                    ->method('runReport'),
            ])->title(__('Report period (you choose how many days)')),
            Layout::view('orchid.monthly-finance-report'),
        ];
    }

    public function runReport(Request $request, MonthlyFinanceReportService $reports): RedirectResponse
    {
        $validated = $request->validate(
            [
                'filter.start_date' => ['required', 'date'],
                'filter.end_date' => ['required', 'date', 'after_or_equal:filter.start_date'],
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
                ->route('platform.data.monthly-report', ['filter' => $validated['filter']])
                ->withErrors($e->errors());
        }

        return redirect()->route('platform.data.monthly-report', [
            'filter' => $validated['filter'],
        ]);
    }
}