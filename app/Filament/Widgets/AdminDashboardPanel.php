<?php

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardStats;
use Filament\Widgets\Widget;

class AdminDashboardPanel extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.admin-dashboard-panel';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'dashboard' => app(AdminDashboardStats::class)->summarize(),
        ];
    }
}