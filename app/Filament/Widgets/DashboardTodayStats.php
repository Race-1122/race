<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardStats;
use App\Support\AdminDashboardUrls;
use App\Support\AdminHubStats;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardTodayStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getHeading(): ?string
    {
        [, , , $day] = AdminHubStats::appDayWindow();

        return __('Today').' · '.$day.' (IST)';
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
        $period = AdminDashboardUrls::PERIOD_TODAY;

        return [
            Stat::make(__('Swap (net)'), '$'.($swap['net_today'] ?? '0.00'))
                ->description(__(':n swaps · in $:in out $:out', [
                    'n' => $swap['today_count'] ?? 0,
                    'in' => $swap['buy_today'] ?? '0.00',
                    'out' => $swap['sell_today'] ?? '0.00',
                ]))
                ->descriptionIcon(Heroicon::OutlinedArrowsRightLeft)
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->url(AdminDashboardUrls::swaps($period)),
            Stat::make(__('Deposit'), '$'.($deposits['today_amount'] ?? '0.00'))
                ->description(__(':n transactions', ['n' => $deposits['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedArrowDownTray)
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(AdminDashboardUrls::deposits($period)),
            Stat::make(__('Withdrawal'), '$'.($withdrawals['today_amount'] ?? '0.00'))
                ->description(__(':n requests', ['n' => $withdrawals['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedArrowUpTray)
                ->icon(Heroicon::OutlinedCreditCard)
                ->url(AdminDashboardUrls::withdrawals($period)),
            Stat::make(__('Stake'), '$'.($stakes['today_amount'] ?? '0.00'))
                ->description(__(':n indexed stakes', ['n' => $stakes['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedRectangleStack)
                ->icon(Heroicon::OutlinedCube)
                ->url(AdminDashboardUrls::stakes($period)),
            Stat::make(__('New members'), (string) ($users['today_count'] ?? 0))
                ->description(__('Registered today'))
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->icon(Heroicon::OutlinedUsers)
                ->url(AdminDashboardUrls::users($period)),
            Stat::make(__('Investments'), '$'.($investments['today_amount'] ?? '0.00'))
                ->description(__(':n packages', ['n' => $investments['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->url(AdminDashboardUrls::investments($period)),
        ];
    }
}