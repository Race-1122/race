<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

/**
 * Multisig V3 control center — links to organized op pages.
 */
class AdminMultisigHubScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();

        return array_merge($ctx, [
            'pages' => [
                [
                    'title' => __('Pause / Unpause'),
                    'desc' => __('Token, Controller, InternalSwap pause / unpause / full pause'),
                    'route' => 'platform.data.multisig-pause',
                ],
                [
                    'title' => __('Withdraw funds'),
                    'desc' => __('Multisig se apne wallet me RACE / USDT / BNB bhejo'),
                    'route' => 'platform.data.multisig-withdraw-funds',
                ],
                [
                    'title' => __('Add liquidity'),
                    'desc' => __('Add RACE + USDT to the pool from the admin wallet'),
                    'route' => 'platform.data.add-liquidity',
                ],
                [
                    'title' => __('Set swap price'),
                    'desc' => __('User panel price — Multisig setPriceUsdtPerRace'),
                    'route' => 'platform.data.multisig-set-price',
                ],
                [
                    'title' => __('Liquidity withdraw'),
                    'desc' => __('InternalSwap vault se Multisig withdrawLiquidity'),
                    'route' => 'platform.data.multisig-liquidity',
                ],
                [
                    'title' => __('Token settings'),
                    'desc' => __('Fee-exempt, sell-burn market'),
                    'route' => 'platform.data.multisig-token-ops',
                ],
                [
                    'title' => __('Swap settings'),
                    'desc' => __('Pancake on/off, distribution on/off'),
                    'route' => 'platform.data.multisig-swap-ops',
                ],
                [
                    'title' => __('BUY 55/45 wallets'),
                    'desc' => __('4 wallets set + START/PAUSE split + Swap start/pause'),
                    'route' => 'platform.data.multisig-buy-distribution',
                ],
                [
                    'title' => __('Income / Poster'),
                    'desc' => __('IncomeModule.setPoster + wire checks'),
                    'route' => 'platform.data.multisig-income-ops',
                ],
                [
                    'title' => __('V3 Go-Live wiring'),
                    'desc' => __('Pehli baar Controller / Module / fee-exempt wire'),
                    'route' => 'platform.data.v3-golive-multisig',
                ],
            ],
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig Control Center');
    }

    public function description(): ?string
    {
        return __('Each action has its own page — Submit → Confirm (3) → Execute.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.multisig-hub'),
        ];
    }
}
