<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\AdminContractAddressBook;
use App\Support\AdminHubStats;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminSwapHubScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        [, $start, , $dayLabel] = AdminHubStats::appDayWindow();
        $ctx = $this->multisigContext();

        return array_merge($ctx, [
            'day_label' => $dayLabel,
            'contracts' => AdminContractAddressBook::swapRelated(),
            'swap_today' => AdminHubStats::swapTransactionTotals($start),
            'swap_total' => AdminHubStats::swapTransactionTotals(),
            'pages' => [
                [
                    'title' => __('Swap transactions (today & all)'),
                    'desc' => __('Indexed BUY/SELL from InternalSwap + Pancake — company net USDT.'),
                    'route' => 'platform.data.swap-transactions',
                ],
                [
                    'title' => __('Race Coin swaps (ledger)'),
                    'desc' => __('DB swap credits tied to member Race Coin balance.'),
                    'route' => 'platform.data.race-coin-swaps',
                ],
                [
                    'title' => __('Set swap price'),
                    'desc' => __('Multisig setPriceUsdtPerRace for user panel.'),
                    'route' => 'platform.data.multisig-set-price',
                ],
                [
                    'title' => __('Swap settings'),
                    'desc' => __('Pancake on/off, distribution toggles.'),
                    'route' => 'platform.data.multisig-swap-ops',
                ],
                [
                    'title' => __('Add liquidity'),
                    'desc' => __('Pool RACE + USDT from admin wallet.'),
                    'route' => 'platform.data.add-liquidity',
                ],
                [
                    'title' => __('Company fund report — Swaps'),
                    'desc' => __('Date-range swap reference list (partner report).'),
                    'route' => 'platform.data.monthly-report',
                    'params' => ['tab' => 'swaps'],
                ],
            ],
        ]);
    }

    public function name(): ?string
    {
        return __('Swap');
    }

    public function description(): ?string
    {
        return __('All swap contracts, addresses, and lists on one page.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.swap-hub'),
        ];
    }
}