<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Pages\MultisigControlCenter;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Support\RaceErc20Calldata;
/**
 * Multisig 3-of-5: RaceCoin.setFeeExempt(WalletRaceStake, true)
 * so stake IN/OUT no longer pays the 4% transfer tax.
 */
class DataStakeFeeExemptPage extends DataBridgePage
{
    protected static ?string $slug = 'stake-fee-exempt-multisig';

    public function mount(): void
    {
        $this->redirect(MultisigControlCenter::getUrl());
    }

    protected function orchidView(): string
    {
        return 'orchid.stake-fee-exempt';
    }

protected function pageData(): array
    {
        $multisig = strtolower(trim((string) config('blockchain.contracts.multisig', '')));
        if ($multisig === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $multisig)) {
            $multisig = '0x81bffbf2c2a258e662e9df0a0f6e34150b33f3df';
        }

        $raceToken = strtolower(trim((string) (config('blockchain.contracts.race_token')
            ?: config('race_income_mint.race_token', ''))));
        $walletRace = strtolower(trim((string) config('blockchain.contracts.wallet_race_stake', '')));
        if ($walletRace === '') {
            $walletRace = strtolower(trim((string) env('RACE_WALLET_STAKE_CONTRACT', '')));
        }

        $isFeeExempt = null;
        $rpcError = null;
        $setFeeExemptCalldata = null;

        try {
            if (preg_match('/^0x[a-f0-9]{40}$/', $walletRace) && preg_match('/^0x[a-f0-9]{40}$/', $raceToken)) {
                $setFeeExemptCalldata = RaceErc20Calldata::setFeeExempt($walletRace, true);
                $rpc = BscJsonRpcClient::fromConfig();
                // isFeeExempt(address) selector 0x3f4218e0
                $data = '0x3f4218e0'.str_pad(substr($walletRace, 2), 64, '0', STR_PAD_LEFT);
                $hex = $rpc->call('eth_call', [['to' => $raceToken, 'data' => $data], 'latest']);
                if (is_string($hex) && str_starts_with($hex, '0x')) {
                    $trim = ltrim(substr($hex, 2), '0');
                    $isFeeExempt = $trim !== '' && $trim !== '0';
                }
            }
        } catch (\Throwable $e) {
            $rpcError = $e->getMessage();
        }

        return [
            'multisig_contract' => $multisig,
            'race_token' => $raceToken,
            'wallet_race_stake' => $walletRace,
            'is_fee_exempt' => $isFeeExempt,
            'rpc_error' => $rpcError,
            'set_fee_exempt_calldata' => $setFeeExemptCalldata,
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
