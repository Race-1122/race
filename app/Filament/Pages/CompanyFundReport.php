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

    public function reportTabUrl(string $tab): string
    {
        $params = ['tab' => $tab];

        if (request()->query('run') === '1' || $this->run === '1') {
            $params['run'] = 1;
        }

        $filterInput = request()->input('filter', []);
        $filterInput = is_array($filterInput) ? $filterInput : [];
        $start = $this->start_date !== '' ? $this->start_date : (string) ($filterInput['start_date'] ?? '');
        $end = $this->end_date !== '' ? $this->end_date : (string) ($filterInput['end_date'] ?? '');

        if (is_string($start) && $start !== '' && is_string($end) && $end !== '') {
            $params['filter'] = ['start_date' => $start, 'end_date' => $end];
        }

        $search = trim($this->search) !== '' ? $this->search : (string) request()->query('search', '');
        if ($search !== '') {
            $params['search'] = $search;
        }

        $channel = $this->stake_channel ?: (string) request()->query('stake_channel', 'pure');
        if ($channel !== '' && $channel !== 'pure') {
            $params['stake_channel'] = $channel;
        }

        return static::getUrl($params);
    }
}