<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardStats;
use App\Support\AdminDashboardUrls;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardTotalStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected ?string $heading = 'Before today';

    protected int|string|array $columnSpan = 'full';

    protected function getDescription(): ?string
    {
        return __('Before today (IST): everything strictly before midnight — does not include today.');
    }

    protected function getColumns(): int
    {
        return 1;
    }

    protected function getStats(): array
    {
        $d = app(AdminDashboardStats::class)->summarize();
        $deposits = $d['deposits'] ?? [];
        $withdrawals = $d['withdrawals'] ?? [];
        $swap = $d['company_swap'] ?? [];
        $users = $d['users'] ?? [];
        $stakes = $d['stakes'] ?? [];
        $investments = $d['investments'] ?? [];
        $period = AdminDashboardUrls::PERIOD_BEFORE_TODAY;

        return [
            Stat::make(__('Deposit'), '$'.($deposits['total_amount'] ?? '0.00'))
                ->description(__(':n transactions', ['n' => $deposits['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(AdminDashboardUrls::deposits($period)),
            Stat::make(__('Withdrawal'), '$'.($withdrawals['total_amount'] ?? '0.00'))
                ->description(__(':n requests', ['n' => $withdrawals['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedCreditCard)
                ->url(AdminDashboardUrls::withdrawals($period)),
            Stat::make(__('Swap (net)'), '$'.($swap['net_total'] ?? '0.00'))
                ->description(__(':n swaps', ['n' => $swap['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->url(AdminDashboardUrls::swaps($period)),
            Stat::make(__('Stake'), '$'.($stakes['total_amount'] ?? '0.00'))
                ->description(__(':n indexed stakes', ['n' => $stakes['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedCube)
                ->url(AdminDashboardUrls::stakes($period)),
            Stat::make(__('Members'), (string) ($users['total_count'] ?? 0))
                ->description(__('Registered before today'))
                ->icon(Heroicon::OutlinedUsers)
                ->url(AdminDashboardUrls::users($period)),
            Stat::make(__('Investments'), '$'.($investments['total_amount'] ?? '0.00'))
                ->description(__(':n packages', ['n' => $investments['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->url(AdminDashboardUrls::investments($period)),
        ];
    }
}