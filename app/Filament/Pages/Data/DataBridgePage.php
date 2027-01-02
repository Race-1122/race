<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Concerns\AdminNavAccess;
use App\Filament\Pages\AdminAllTools;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

abstract class DataBridgePage extends Page
{
    use AdminNavAccess;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|\UnitEnum|null $navigationGroup = 'Legacy data';

    protected string $view = 'filament.pages.admin-orchid-bridge';

    abstract protected function orchidView(): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function pageData(): array;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return array_merge(
            $this->pageData(),
            [
                'orchid_view' => $this->orchidView(),
                'back_url' => AdminAllTools::getUrl(),
            ],
        );
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAccess('platform.data') === true;
    }
}