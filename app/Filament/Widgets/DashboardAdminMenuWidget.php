<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\AdminAllTools;
use Filament\Widgets\Widget;

class DashboardAdminMenuWidget extends Widget
{
    protected ?string $pollingInterval = null;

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