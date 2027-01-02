<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\AdminAllTools;
use App\Filament\Widgets\Concerns\DisablesWidgetPolling;
use Filament\Widgets\Widget;

class DashboardAdminMenuWidget extends Widget
{
    use DisablesWidgetPolling;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.dashboard-admin-menu';
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    protected function getViewData(): array
    {
        return [
            'url' => AdminAllTools::getUrl(),
        ];
    }
}