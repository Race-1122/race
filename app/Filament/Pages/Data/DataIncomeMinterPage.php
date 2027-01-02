<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Pages\MultisigControlCenter;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Services\Blockchain\RaceCoinDirectMintService;
use App\Support\RaceErc20Calldata;
use Filament\Notifications\Notification;
/**
 * Multisig 3-of-5: IncomeModule.setPoster(EOA,true) + RaceCoin.setIncomeModule so withdraw settleTo mints RACE.
 */
class DataIncomeMinterPage extends DataBridgePage
{
    protected static ?string $slug = 'income-minter-multisig';

    public function mount(): void
    {
        $this->redirect(MultisigControlCenter::getUrl());
    }

    protected function orchidView(): string
    {
        return 'orchid.race-income-minter';
    }

protected function pageData(): array
    {
        $mintService = app(RaceCoinDirectMintService::class);
        $multisig = (string) config('blockchain.contracts.multisig', '');
        if ($multisig === '' || ! preg_match('/^0x[a-f0-9]{40}$/i', $multisig)) {
            $multisig = '0xd656Aba082159dC68E15F6Dabc07A8184edc4A39';
        }
        $raceToken = strtolower(trim((string) (config('race_income_mint.race_token')
            ?: config('blockchain.contracts.race_token', ''))));
        $incomeModule = strtolower(trim((string) (config('race_income_mint.income_module')
            ?: config('blockchain.contracts.income_module', ''))));
        $minter = strtolower(trim((string) config('race_income_mint.minter_address', '')));
        $mintOnWithdraw = (bool) config('race_income_mint.enabled', false);
        $serviceReady = $mintService->enabled();

        $isMinter = null;
        $isPoster = null;
        $moduleWired = null;
        $bnbBalance = null;
        $rpcError = null;
        $setMinterCalldata = null;
        $setPosterCalldata = null;
        $setIncomeModuleCalldata = null;

        try {
            $rpc = BscJsonRpcClient::fromConfig();

            if (preg_match('/^0x[a-f0-9]{40}$/', $incomeModule)) {
                $setIncomeModuleCalldata = '0xa58a6515'.str_pad(substr($incomeModule, 2), 64, '0', STR_PAD_LEFT);
                if (preg_match('/^0x[a-f0-9]{40}$/', $raceToken)) {
                    $modHex = $rpc->call('eth_call', [[
                        'to' => $raceToken,
                        'data' => '0x06ee3028', // incomeModule()
                    ], 'latest']);
                    if (is_string($modHex) && strlen($modHex) >= 66) {
                        $onchainMod = '0x'.substr($modHex, -40);
                        $moduleWired = strtolower($onchainMod) === $incomeModule;
                    }
                }
            }

            if (preg_match('/^0x[a-f0-9]{40}$/', $minter) && preg_match('/^0x[a-f0-9]{40}$/', $incomeModule)) {
                // setPoster(address,bool=true)
                $setPosterCalldata = '0x33a170ff'
                    .str_pad(substr($minter, 2), 64, '0', STR_PAD_LEFT)
                    .'0000000000000000000000000000000000000000000000000000000000000001';
                $setMinterCalldata = $setPosterCalldata; // Multisig UI buttons reuse this field
                $posterData = '0x1b25ba61'.str_pad(substr($minter, 2), 64, '0', STR_PAD_LEFT); // isPoster(address)
                $hex = $rpc->call('eth_call', [['to' => $incomeModule, 'data' => $posterData], 'latest']);
                if (is_string($hex) && str_starts_with($hex, '0x')) {
                    $trim = ltrim(substr($hex, 2), '0');
                    $isPoster = $trim !== '' && $trim !== '0';
                    $isMinter = $isPoster; // UI reuses "minter ready" language for poster
                }
                $balHex = $rpc->call('eth_getBalance', [$minter, 'latest']);
                if (is_string($balHex) && str_starts_with($balHex, '0x')) {
                    if (function_exists('gmp_init')) {
                        $wei = gmp_strval(gmp_init($balHex, 16), 10);
                    } else {
                        $wei = \App\Support\Hex::wordToDecimal($balHex);
                    }
                    $bnbBalance = bcdiv($wei, bcpow('10', '18', 0), 6);
                }
            }
        } catch (\Throwable $e) {
            $rpcError = $e->getMessage();
        }

        return [
            'multisig_contract' => $multisig,
            'race_token' => $raceToken,
            'income_module' => $incomeModule,
            'module_wired' => $moduleWired,
            'set_poster_calldata' => $setPosterCalldata,
            'set_income_module_calldata' => $setIncomeModuleCalldata,
            'is_poster' => $isPoster,
            'minter_address' => $minter,
            'mint_on_withdraw' => $mintOnWithdraw,
            'stake_claim_enabled' => \App\Models\SiteSetting::stakeMintClaimEnabled(),
            'stake_claim_minter_ready' => $mintService->configured(),
            'stake_claim_window' => app(\App\Services\Income\IncomeClaimService::class)->windowLabel(),
            'stake_claim_open_advances' => \App\Models\StakeMintAdvance::query()->where('days_outstanding', '>', 0)->count(),
            'stake_claim_pending_recoup' => (string) (\App\Models\StakeMintAdvance::query()->sum('recoup_pending_usdt') ?? '0'),
            'stake_claim_minted_race' => (string) (\App\Models\StakeMintClaim::query()
                ->where('status', \App\Models\StakeMintClaim::STATUS_COMPLETED)->sum('race_amount') ?? '0'),
            'stake_claim_stuck' => \App\Models\StakeMintClaim::query()
                ->where('status', \App\Models\StakeMintClaim::STATUS_PENDING)->whereNotNull('tx_hash')->count(),
            'service_ready' => $serviceReady,
            'is_minter' => $isMinter,
            'bnb_balance' => $bnbBalance,
            'rpc_error' => $rpcError,
            'set_minter_calldata' => $setMinterCalldata,
            'multisig_signers' => [
                '0xCc2B87f8E8AABc295e1119E186c3021bA6F32339',
                '0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24',
                '0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150',
                '0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA',
                '0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9',
            ],
        ];
    }
}
