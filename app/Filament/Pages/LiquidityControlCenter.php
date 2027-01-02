<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Support\LiquidityAdminContext;
use App\Support\MultisigAdminContext;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class LiquidityControlCenter extends Page
{
    use AdminNavAccess;

    protected static ?string $slug = 'liquidity-control-center';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?string $navigationLabel = 'Liquidity hub';

    protected static string|\UnitEnum|null $navigationGroup = 'Blockchain';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.liquidity-control-center';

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
            'page_groups' => LiquidityAdminContext::hubPageGroups(),
            'multisig_hub_url' => MultisigControlCenter::getUrl(),
        ]);
    }
}