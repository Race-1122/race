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
    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected ?string $heading = 'All time';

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
            Stat::make(__('Total deposit'), '$'.($deposits['total_amount'] ?? '0.00'))
                ->description(__(':n transactions', ['n' => $deposits['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(AdminDashboardUrls::deposits()),
            Stat::make(__('Total withdrawal'), '$'.($withdrawals['total_amount'] ?? '0.00'))
                ->description(__(':n requests', ['n' => $withdrawals['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedCreditCard)
                ->url(AdminDashboardUrls::withdrawals()),
            Stat::make(__('Total swap (net)'), '$'.($swap['net_total'] ?? '0.00'))
                ->description(__(':n swaps', ['n' => $swap['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->url(AdminDashboardUrls::swaps()),
            Stat::make(__('Total stake (ICO)'), '$'.($stakes['total_amount'] ?? '0.00'))
                ->description(__(':n member IDs', ['n' => $stakes['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedCube)
                ->url(AdminDashboardUrls::stakes()),
            Stat::make(__('Total members'), (string) ($users['total_count'] ?? 0))
                ->description(__('All registrations'))
                ->icon(Heroicon::OutlinedUsers)
                ->url(AdminDashboardUrls::users()),
            Stat::make(__('Total investments'), '$'.($investments['total_amount'] ?? '0.00'))
                ->description(__(':n packages', ['n' => $investments['total_count'] ?? 0]))
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->url(AdminDashboardUrls::investments()),
        ];
    }
}