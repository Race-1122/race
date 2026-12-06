<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\MultisigAdminContext;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminMultisigSwapOpsScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $ops = [];
        $c = $ctx['swap_controller'];

        if ($c !== '') {
            $ops[] = [
                'id' => 'pancake-off',
                'title' => 'setPancakeEnabled(false)',
                'hint' => 'Pancake route band (user panel already Internal-only)',
                'target' => $c,
                'calldata' => MultisigAdminContext::setPancakeEnabledCalldata(false),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'pancake-on',
                'title' => 'setPancakeEnabled(true)',
                'hint' => 'Sirf jab official pair ready ho',
                'target' => $c,
                'calldata' => MultisigAdminContext::setPancakeEnabledCalldata(true),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'dist-off',
                'title' => 'setDistributionEnabled(false)',
                'hint' => 'BUY USDT split OFF (default)',
                'target' => $c,
                'calldata' => MultisigAdminContext::setDistributionEnabledCalldata(false),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'dist-on',
                'title' => 'setDistributionEnabled(true)',
                'hint' => 'setDistributionConfig must be set from the Multisig first',
                'target' => $c,
                'calldata' => MultisigAdminContext::setDistributionEnabledCalldata(true),
                'value' => '0',
            ];
        }

        return array_merge($ctx, [
            'ops' => $ops,
            'storage_prefix' => 'race.ms.swap',
            'page_title' => __('Swap settings'),
            'page_note' => __('Pancake / quick toggles. For 4 wallets and easy START/PAUSE, use the BUY 55/45 page.'),
            'back_route' => 'platform.data.multisig-hub',
            'buy_dist_route' => 'platform.data.multisig-buy-distribution',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Swap settings');
    }

    public function description(): ?string
    {
        return __('Pancake + distribution toggles. Wallets set = BUY 55/45 page.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.multisig-swap-ops-notice'),
            Layout::view('orchid.multisig-ops-page'),
        ];
    }
}
