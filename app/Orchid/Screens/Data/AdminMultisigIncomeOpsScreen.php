<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\MultisigAdminContext;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminMultisigIncomeOpsScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $ops = [];
        $module = $ctx['income_module'];
        $poster = $ctx['poster'];
        $race = $ctx['race_token'];

        if ($race !== '' && $module !== '') {
            $ops[] = [
                'id' => 'set-income-module',
                'title' => 'RaceCoin.setIncomeModule(module)',
                'hint' => 'Withdraw → settleTo mint path',
                'target' => $race,
                'calldata' => '0xa58a6515'.MultisigAdminContext::padAddress($module),
                'value' => '0',
            ];
        }
        if ($module !== '' && preg_match('/^0x[a-f0-9]{40}$/', $poster)) {
            $ops[] = [
                'id' => 'set-poster-on',
                'title' => 'IncomeModule.setPoster(EOA, true)',
                'hint' => 'Backend settleTo allow',
                'target' => $module,
                'calldata' => MultisigAdminContext::setPosterCalldata($poster, true),
                'value' => '0',
            ];
            $ops[] = [
                'id' => 'set-poster-off',
                'title' => 'IncomeModule.setPoster(EOA, false)',
                'hint' => 'Poster revoke',
                'target' => $module,
                'calldata' => MultisigAdminContext::setPosterCalldata($poster, false),
                'value' => '0',
            ];
        }

        return array_merge($ctx, [
            'ops' => $ops,
            'storage_prefix' => 'race.ms.income',
            'page_title' => __('Income / Poster'),
            'page_note' => $poster !== ''
                ? __('Poster EOA: '.$poster.' — server pe RACE_INCOME_MINTER_* set hona chahiye.')
                : __('Pehle .env me RACE_INCOME_MINTER_ADDRESS set karo.'),
            'back_route' => 'platform.data.multisig-hub',
            'mint_on_withdraw' => (bool) config('race_income_mint.enabled', false),
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Income / Poster');
    }

    public function description(): ?string
    {
        return __('IncomeModule wire + poster approve.');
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
