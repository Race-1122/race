<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DashboardAdminMenuWidget;
use App\Filament\Widgets\DashboardBuySplitWalletsWidget;
use App\Filament\Widgets\DashboardFeeWalletsWidget;
use App\Filament\Widgets\DashboardLiveSwapWidget;
use App\Filament\Widgets\DashboardTodayStats;
use App\Filament\Widgets\DashboardTotalStats;
use Filament\Pages\Dashboard as BaseDashboard;

class AdminDashboard extends BaseDashboard
{
    protected static bool $isDiscovered = false;

    /**
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        return [
            DashboardAdminMenuWidget::class,
            DashboardLiveSwapWidget::class,
            DashboardBuySplitWalletsWidget::class,
            DashboardFeeWalletsWidget::class,
            DashboardTodayStats::class,
            DashboardTotalStats::class,
        ];
    }
}