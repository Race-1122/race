<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardStats;
use App\Support\AdminDashboardUrls;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardTodayStats extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected ?string $heading = 'Today';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $d = app(AdminDashboardStats::class)->summarize();
        $deposits = $d['deposits'] ?? [];
        $withdrawals = $d['withdrawals'] ?? [];
        $swap = $d['company_swap'] ?? [];
        $users = $d['users'] ?? [];
        $stakes = $d['ico_stakes'] ?? [];
        $investments = $d['investments'] ?? [];

        return [
            Stat::make(__('Deposit'), '$'.($deposits['today_amount'] ?? '0.00'))
                ->description(__(':n transactions — tap for list', ['n' => $deposits['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedArrowDownTray)
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(AdminDashboardUrls::deposits(todayOnly: true)),
            Stat::make(__('Withdrawal'), '$'.($withdrawals['today_amount'] ?? '0.00'))
                ->description(__(':n requests', ['n' => $withdrawals['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedArrowUpTray)
                ->icon(Heroicon::OutlinedCreditCard)
                ->url(AdminDashboardUrls::withdrawals(todayOnly: true)),
            Stat::make(__('Swap (net)'), '$'.($swap['net_today'] ?? '0.00'))
                ->description(__(':n swaps · in $:in out $:out', [
                    'n' => $swap['today_count'] ?? 0,
                    'in' => $swap['buy_today'] ?? '0.00',
                    'out' => $swap['sell_today'] ?? '0.00',
                ]))
                ->descriptionIcon(Heroicon::OutlinedArrowsRightLeft)
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->url(AdminDashboardUrls::swaps(todayOnly: true)),
            Stat::make(__('Stake (ICO)'), '$'.($stakes['today_amount'] ?? '0.00'))
                ->description(__(':n member IDs', ['n' => $stakes['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedRectangleStack)
                ->icon(Heroicon::OutlinedCube)
                ->url(AdminDashboardUrls::stakes(todayOnly: true)),
            Stat::make(__('New members'), (string) ($users['today_count'] ?? 0))
                ->description(__('Registered today'))
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->icon(Heroicon::OutlinedUsers)
                ->url(AdminDashboardUrls::users(todayOnly: true)),
            Stat::make(__('Investments'), '$'.($investments['today_amount'] ?? '0.00'))
                ->description(__(':n packages', ['n' => $investments['today_count'] ?? 0]))
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->url(AdminDashboardUrls::investments(todayOnly: true)),
        ];
    }
}