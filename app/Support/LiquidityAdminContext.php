<?php

declare(strict_types=1);

namespace App\Support;

use App\Filament\Pages\Multisig\AddLiquidityPage;
use App\Filament\Pages\Multisig\MultisigLiquidityPage;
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
                'title' => __('Add liquidity'),
                'desc' => __('Deploy-admin wallet only — Approve RACE/USDT + addLiquidity. Koi Multisig nahi.'),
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
            [
                'group' => __('Pool (Multisig 3/5)'),
                'sort' => 21,
                'multisig' => true,
                'title' => __('Remove liquidity'),
                'desc' => __('withdrawLiquidity — RACE/USDT vault se bahar'),
                'url' => MultisigLiquidityPage::getUrl(),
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