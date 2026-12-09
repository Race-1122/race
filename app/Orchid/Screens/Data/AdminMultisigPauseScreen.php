<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\MultisigAdminContext;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminMultisigPauseScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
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
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Pause / Unpause');
    }

    public function description(): ?string
    {
        return __('Each contract pauses separately — 3 Multisig confirms.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.multisig-ops-page'),
        ];
    }
}
