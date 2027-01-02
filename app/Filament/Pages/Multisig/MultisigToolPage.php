<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Filament\Concerns\AdminNavAccess;
use App\Filament\Concerns\ProvidesMultisigAdminContext;
use App\Filament\Pages\MultisigControlCenter;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

abstract class MultisigToolPage extends Page
{
    use AdminNavAccess;
    use ProvidesMultisigAdminContext;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Blockchain';

    protected string $view = 'filament.pages.multisig-bridge';

    /**
     * @return array<string, mixed>
     */
    abstract protected function pageData(): array;

    abstract protected function orchidView(): string;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return array_merge(
            $this->pageData(),
            [
                'orchid_view' => $this->orchidView(),
                'back_url' => MultisigControlCenter::getUrl(),
                'back_label' => __('Multisig hub'),
            ],
        );
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAccess('platform.data') === true;
    }
}