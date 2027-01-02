<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Support\MultisigAdminContext;
class MultisigSwapOpsPage extends MultisigToolPage
{
    protected static ?string $slug = 'multisig-swap-ops';

    protected function orchidView(): string
    {
        return 'orchid.multisig-ops-page';
    }

protected function pageData(): array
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
            'back_url' => \App\Filament\Pages\MultisigControlCenter::getUrl(),
            'buy_dist_url' => MultisigBuyDistributionPage::getUrl(),
        ]);
    }
}
