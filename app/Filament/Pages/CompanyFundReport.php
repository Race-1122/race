<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Services\Admin\MonthlyFinanceReportPresenter;
use App\Services\Admin\MonthlyFinanceReportService;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

    public function mount(): void
    {
        $filter = request()->input('filter', []);
        $filter = is_array($filter) ? $filter : [];

        $this->start_date = is_string($filter['start_date'] ?? null) ? (string) $filter['start_date'] : '';
        $this->end_date = is_string($filter['end_date'] ?? null) ? (string) $filter['end_date'] : '';

        if ($this->start_date === '' && $this->end_date === '') {
            $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
            $now = Carbon::now($tz);
            $this->start_date = $now->copy()->startOfMonth()->toDateString();
            $this->end_date = $now->toDateString();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'reportView' => app(MonthlyFinanceReportPresenter::class)->build($this->reportRequest()),
        ];
    }

    public function runReport(MonthlyFinanceReportService $reports): void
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
        } catch (ValidationException $e) {
            throw $e;
        }

        $this->run = '1';
        $this->tab = (string) ($validated['tab'] ?? $this->tab);
    }

    public function reportTabUrl(string $tab): string
    {
        $params = ['tab' => $tab];

        if ($this->run === '1' || request()->query('run') === '1') {
            $params['run'] = 1;
        }

        if ($this->start_date !== '' && $this->end_date !== '') {
            $params['filter'] = ['start_date' => $this->start_date, 'end_date' => $this->end_date];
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

    private function reportRequest(): Request
    {
        $run = $this->run !== '' ? $this->run : (string) request()->query('run', '');

        return Request::create(
            request()->url(),
            'GET',
            [
                'run' => $run,
                'filter' => [
                    'start_date' => $this->start_date,
                    'end_date' => $this->end_date,
                ],
                'search' => $this->search,
                'stake_channel' => $this->stake_channel,
                'tab' => $this->tab,
            ],
        );
    }
}