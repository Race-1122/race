<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Services\Admin\MonthlyFinanceReportPresenter;
use App\Services\Admin\MonthlyFinanceReportService;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Url;

class CompanyFundReport extends Page
{
    use AdminNavAccess;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Company fund report';

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.company-fund-report';

    #[Url]
    public string $run = '';

    #[Url]
    public string $tab = 'stakes';

    #[Url]
    public string $search = '';

    #[Url]
    public string $stake_channel = 'pure';

    public string $start_date = '';

    public string $end_date = '';

    /** @var array<string, mixed> */
    public array $reportView = [];

    public function mount(MonthlyFinanceReportPresenter $presenter): void
    {
        $filter = request()->input('filter', []);
        $this->start_date = is_string($filter['start_date'] ?? null) ? (string) $filter['start_date'] : '';
        $this->end_date = is_string($filter['end_date'] ?? null) ? (string) $filter['end_date'] : '';
        $this->reportView = $presenter->build(request());
    }

    public function runReport(MonthlyFinanceReportService $reports): RedirectResponse
    {
        $validated = validator(
            [
                'start_date' => $this->start_date,
                'end_date' => $this->end_date,
                'search' => $this->search,
                'stake_channel' => $this->stake_channel,
                'tab' => $this->tab,
            ],
            [
                'start_date' => ['required', 'date'],
                'end_date' => ['required', 'date', 'after_or_equal:start_date'],
                'search' => ['nullable', 'string', 'max:120'],
                'stake_channel' => ['nullable', 'string', 'in:pure,all,ico,wallet_race'],
                'tab' => ['nullable', 'string'],
            ],
            [
                'end_date.after_or_equal' => __('End date must be on or after the start date.'),
            ],
        )->validate();

        try {
            $reports->build((string) $validated['start_date'], (string) $validated['end_date']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->to(static::getUrl())->withErrors($e->errors());
        }

        $params = array_filter([
            'run' => 1,
            'filter' => [
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
            ],
            'search' => trim((string) ($validated['search'] ?? '')),
            'stake_channel' => $validated['stake_channel'] ?? 'pure',
            'tab' => $validated['tab'] ?? 'stakes',
        ], static fn ($v) => $v !== null && $v !== '');

        return redirect()->to(static::getUrl($params));
    }
}