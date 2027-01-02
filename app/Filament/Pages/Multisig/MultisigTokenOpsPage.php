<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Support\MultisigAdminContext;
class MultisigTokenOpsPage extends MultisigToolPage
{
    protected static ?string $slug = 'multisig-token-ops';

    protected function orchidView(): string
    {
        return 'orchid.multisig-ops-page';
    }

protected function pageData(): array
    {
        $ctx = $this->multisigContext();
        $ops = [];
        $race = $ctx['race_token'];
        $controller = $ctx['swap_controller'];
        $internal = $ctx['internal_swap'];

        if ($race !== '' && $controller !== '') {
            $ops[] = [
                'id' => 'fee-exempt-ctrl-on',
                'title' => 'setFeeExempt(Controller, true)',
                'hint' => 'No transfer tax on controller hops',
                'target' => $race,
                'calldata' => MultisigAdminContext::setFeeExemptCalldata($controller, true),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'fee-exempt-ctrl-off',
                'title' => 'setFeeExempt(Controller, false)',
                'hint' => 'Tax wapas on',
                'target' => $race,
                'calldata' => MultisigAdminContext::setFeeExemptCalldata($controller, false),
                'value' => '0',
            ];
        }
        if ($race !== '' && $internal !== '') {
            $ops[] = [
                'id' => 'fee-exempt-vault-on',
                'title' => 'setFeeExempt(InternalSwap, true)',
                'hint' => 'Vault me RACE tax-free',
                'target' => $race,
                'calldata' => MultisigAdminContext::setFeeExemptCalldata($internal, true),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'sell-burn-on',
                'title' => 'setSellBurnMarket(InternalSwap, true)',
                'hint' => 'Internal sell pe burn path',
                'target' => $race,
                'calldata' => MultisigAdminContext::setSellBurnMarketCalldata($internal, true),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'sell-burn-off',
                'title' => 'setSellBurnMarket(InternalSwap, false)',
                'hint' => 'Sell-burn off',
                'target' => $race,
                'calldata' => MultisigAdminContext::setSellBurnMarketCalldata($internal, false),
                'value' => '0',
            ];
        }

        return array_merge($ctx, [
            'ops' => $ops,
            'storage_prefix' => 'race.ms.token',
            'page_title' => __('Token settings'),
            'page_note' => __('RaceCoin Multisig-only settings.'),
            'back_url' => \App\Filament\Pages\MultisigControlCenter::getUrl(),
        ]);
    }
}
