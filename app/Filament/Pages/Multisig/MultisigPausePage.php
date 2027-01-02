<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Support\MultisigAdminContext;
class MultisigPausePage extends MultisigToolPage
{
    protected static ?string $slug = 'multisig-pause';

    protected function orchidView(): string
    {
        return 'orchid.multisig-ops-page';
    }

protected function pageData(): array
    {
        $ctx = $this->multisigContext();
        $ops = [];

        if ($ctx['race_token'] !== '') {
            $ops[] = [
                'id' => 'race-pause',
                'title' => 'RaceCoin.pause()',
                'hint' => 'Token EMERGENCY mode',
                'target' => $ctx['race_token'],
                'calldata' => MultisigAdminContext::pauseCalldata(),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'race-unpause',
                'title' => 'RaceCoin.unpause()',
                'hint' => 'Token NORMAL (Pancake is not auto-ON)',
                'target' => $ctx['race_token'],
                'calldata' => MultisigAdminContext::unpauseCalldata(),
                'value' => '0',
            ];
        }
        if ($ctx['swap_controller'] !== '') {
            $ops[] = [
                'id' => 'ctrl-pause',
                'title' => 'SwapController.pause()',
                'hint' => 'Controller pause',
                'target' => $ctx['swap_controller'],
                'calldata' => MultisigAdminContext::pauseCalldata(),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'ctrl-unpause',
                'title' => 'SwapController.unpause()',
                'hint' => 'Controller unpause',
                'target' => $ctx['swap_controller'],
                'calldata' => MultisigAdminContext::unpauseCalldata(),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'ctrl-fullpause',
                'title' => 'SwapController.fullPause()',
                'hint' => 'Token FULL_PAUSE + Internal pause + Pancake OFF',
                'target' => $ctx['swap_controller'],
                'calldata' => MultisigAdminContext::fullPauseCalldata(),
                'value' => '0',
            ];
        }
        if ($ctx['internal_swap'] !== '') {
            $ops[] = [
                'id' => 'vault-pause',
                'title' => 'InternalSwap.pause()',
                'hint' => 'Vault trading band',
                'target' => $ctx['internal_swap'],
                'calldata' => MultisigAdminContext::pauseCalldata(),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'vault-unpause',
                'title' => 'InternalSwap.unpause()',
                'hint' => 'Vault trading on',
                'target' => $ctx['internal_swap'],
                'calldata' => MultisigAdminContext::unpauseCalldata(),
                'value' => '0',
            ];
        }

        return array_merge($ctx, [
            'ops' => $ops,
            'storage_prefix' => 'race.ms.pause',
            'page_title' => __('Pause / Unpause'),
            'page_note' => __('Pause only after you mean to. fullPause is the strongest option.'),
            'back_url' => \App\Filament\Pages\MultisigControlCenter::getUrl(),
        ]);
    }
}
