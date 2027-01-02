<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

/**
 * Read-only Multisig fund addresses (Company / Dev / Marketing / Ops).
 * Does NOT execute withdrawals — outflows require on-chain RaceMultiSig 3-of-5.
 */
class DataMultisigFundsPage extends DataBridgePage
{
    protected static ?string $slug = 'multisig-funds';

    protected function orchidView(): string
    {
        return 'orchid.multisig-funds';
    }

protected function pageData(): array
    {
        $c = config('blockchain.contracts', []);

        return [
            'funds' => [
                [
                    'label' => 'Company Treasury',
                    'purpose' => 'Fixed maturity 10% company fee + company reserves',
                    'address' => (string) ($c['treasury'] ?? ''),
                    'tokens' => 'RACE (contract supports RACE only)',
                ],
                [
                    'label' => 'Development Treasury',
                    'purpose' => 'Developer salaries, infra, software',
                    'address' => (string) ($c['development_treasury'] ?? ''),
                    'tokens' => 'RACE + USDT BEP20',
                ],
                [
                    'label' => 'Marketing Treasury',
                    'purpose' => 'Ads, campaigns, partnerships, promotions',
                    'address' => (string) ($c['marketing_treasury'] ?? ''),
                    'tokens' => 'RACE + USDT BEP20',
                ],
                [
                    'label' => 'Operations Treasury',
                    'purpose' => 'Legal, accounting, emergency / misc ops',
                    'address' => (string) ($c['operations_treasury'] ?? ''),
                    'tokens' => 'RACE + USDT BEP20',
                ],
            ],
            'multisig' => (string) ($c['multisig'] ?? ''),
            'threshold' => '3-of-5',
            'note' => 'Withdrawals are NOT available from this admin panel. Propose/confirm/execute only via RaceMultiSig signers. Laravel stores addresses for display/indexing only — no fake balances.',
        ];
    }
}
