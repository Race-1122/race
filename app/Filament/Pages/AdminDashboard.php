<?php

namespace App\Filament\Pages;

use App\Services\Admin\AdminDashboardStats;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminDashboard extends BaseDashboard
{
    protected static bool $isDiscovered = false;

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Html::make(function (): string {
                    try {
                        $dashboard = app(AdminDashboardStats::class)->summarize();

                        return view('platform.dashboard-stats', compact('dashboard'))->render();
                    } catch (Throwable $e) {
                        Log::error('Admin dashboard stats failed', ['exception' => $e]);

                        return '<div class="fi-section rounded-xl p-4 text-sm text-danger-600">'
                            .e(__('Dashboard could not load: :msg', ['msg' => $e->getMessage()]))
                            .'</div>';
                    }
                })->key('race-dashboard-stats'),
            ]);
    }

    /**
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        return [];
    }
}