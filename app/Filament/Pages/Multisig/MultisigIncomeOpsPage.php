<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Support\MultisigAdminContext;
class MultisigIncomeOpsPage extends MultisigToolPage
{
    protected static ?string $slug = 'multisig-income-ops';

    protected function orchidView(): string
    {
        return 'orchid.multisig-ops-page';
    }

protected function pageData(): array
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
                ? __('Poster EOA: '.$poster.' — RACE_INCOME_MINTER_* must be set on the server.')
                : __('Set RACE_INCOME_MINTER_ADDRESS in .env first.'),
            'back_url' => \App\Filament\Pages\MultisigControlCenter::getUrl(),
            'mint_on_withdraw' => (bool) config('race_income_mint.enabled', false),
        ]);
    }
}
