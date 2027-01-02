<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Support\AdminMenuCatalog;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AdminAllTools extends Page
{
    use AdminNavAccess;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'All admin tools';

    protected static ?int $navigationSort = -100;

    protected static ?string $title = 'All admin tools';

    protected string $view = 'filament.pages.admin-all-tools';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'sections' => AdminMenuCatalog::sections(),
        ];
    }
}