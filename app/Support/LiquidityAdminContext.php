<?php

declare(strict_types=1);

namespace App\Support;

use App\Filament\Pages\Multisig\AddLiquidityPage;
use App\Filament\Pages\Multisig\MultisigSetPricePage;

/**
 * InternalSwap pool — add (admin wallet) + Multisig set price / withdraw LP.
 */
final class LiquidityAdminContext
{
    /**
     * @return list<array{title: string, desc: string, url: string, group: string, sort: int, multisig: bool}>
     */
    public static function hubPages(): array
    {
        return [
            [
                'group' => __('Pool'),
                'sort' => 10,
                'multisig' => false,
                'title' => __('Liquidity console'),
                'desc' => __('Add LP (admin wallet) + Remove LP (Multisig 3/5) — ek page'),
                'url' => AddLiquidityPage::getUrl(),
            ],
            [
                'group' => __('Pool (Multisig 3/5)'),
                'sort' => 20,
                'multisig' => true,
                'title' => __('Set swap price'),
                'desc' => __('setPriceUsdtPerRace — member panel BUY/SELL rate'),
                'url' => MultisigSetPricePage::getUrl(),
            ],
        ];
    }

    /**
     * @return array<string, list<array{title: string, desc: string, url: string, group: string, sort: int, multisig: bool}>>
     */
    public static function hubPageGroups(): array
    {
        $groups = [];
        foreach (self::hubPages() as $page) {
            $groups[(string) $page['group']][] = $page;
        }

        return $groups;
    }
}