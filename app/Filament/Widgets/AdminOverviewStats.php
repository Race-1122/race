<?php

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardStats;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AdminOverviewStats extends AdminStatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $d = app(AdminDashboardStats::class)->summarize();

        $users = $d['users'] ?? [];
        $wd = $d['withdrawals'] ?? [];
        $swap = $d['company_swap'] ?? [];
        $price = $d['live_price']['price_usd'] ?? null;

        return [
            Stat::make(__('Members'), (string) ($users['total_count'] ?? 0))
                ->description(__('Today +:n', ['n' => $users['today_count'] ?? 0])),
            Stat::make(__('Withdrawals'), '$'.($wd['total_amount'] ?? '0.00'))
                ->description(__('Today $:a', ['a' => $wd['today_amount'] ?? '0.00'])),
            Stat::make(__('Swap net'), '$'.($swap['net_total'] ?? '0.00'))
                ->description(__('Today $:a', ['a' => $swap['net_today'] ?? '0.00'])),
            Stat::make(__('RACE price'), $price !== null ? '$'.number_format((float) $price, 6) : '—')
                ->description(__('InternalSwap live')),
        ];
    }
}