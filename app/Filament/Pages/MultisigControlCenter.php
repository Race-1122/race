<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Filament\Pages\LiquidityControlCenter;
use App\Support\MultisigAdminContext;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class MultisigControlCenter extends Page
{
    use AdminNavAccess;

    protected static ?string $slug = 'multisig-control-center';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'Multisig V3';

    protected static string|\UnitEnum|null $navigationGroup = 'Blockchain';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.multisig-control-center';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAccess('platform.data') === true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return array_merge(MultisigAdminContext::base(), [
            'pages' => MultisigAdminContext::hubPages(),
            'page_groups' => MultisigAdminContext::hubPageGroups(),
            'liquidity_hub_url' => LiquidityControlCenter::getUrl(),
        ]);
    }
}