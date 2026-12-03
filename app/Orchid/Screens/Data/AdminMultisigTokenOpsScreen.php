<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\MultisigAdminContext;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminMultisigTokenOpsScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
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
                'hint' => 'Controller hops pe transfer tax nahi',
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
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Token settings');
    }

    public function description(): ?string
    {
        return __('Fee-exempt + sell-burn market.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [Layout::view('orchid.multisig-ops-page')];
    }
}
