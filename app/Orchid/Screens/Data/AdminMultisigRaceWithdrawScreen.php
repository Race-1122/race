<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Support\RaceErc20Calldata;
use Orchid\Screen\Action;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

/**
 * Multisig V3: RaceCoin.transfer from Multisig RACE balance to a destination wallet.
 * Admin panel only builds calldata + wallet UX; 3-of-5 signers execute on-chain.
 */
class AdminMultisigRaceWithdrawScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $multisig = strtolower(trim((string) config('blockchain.contracts.multisig', '')));
        if ($multisig === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $multisig)) {
            $multisig = '0xd656aba082159dc68e15f6dabc07a8184edc4a39';
        }

        $raceToken = strtolower(trim((string) (config('blockchain.contracts.race_token')
            ?: config('race_income_mint.race_token', ''))));
        if ($raceToken === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $raceToken)) {
            $raceToken = '0xd1ae6d32e57edc607dae2c330952069c419bae5e';
        }

        $defaultTo = strtolower(trim((string) request()->query(
            'to',
            '0x4b6e78fe59dffbc08a2b91048d2532ecfef74af6'
        )));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $defaultTo)) {
            $defaultTo = '0x4b6e78fe59dffbc08a2b91048d2532ecfef74af6';
        }

        $defaultAmountRace = trim((string) request()->query('amount', '10000000'));
        if ($defaultAmountRace === '' || ! preg_match('/^\d+(\.\d{1,18})?$/', $defaultAmountRace)) {
            $defaultAmountRace = '10000000';
        }

        $transferCalldata = null;
        $amountWei = null;
        $multisigBalanceWei = null;
        $multisigBalanceRace = null;
        $rpcError = null;

        try {
            $amountWei = RaceErc20Calldata::raceToWei($defaultAmountRace);
            $transferCalldata = RaceErc20Calldata::transfer($defaultTo, $amountWei);

            $rpc = BscJsonRpcClient::fromConfig();
            // balanceOf(address) = 0x70a08231
            $balData = '0x70a08231'.str_pad(substr($multisig, 2), 64, '0', STR_PAD_LEFT);
            $hex = $rpc->call('eth_call', [['to' => $raceToken, 'data' => $balData], 'latest']);
            if (is_string($hex) && str_starts_with($hex, '0x') && strlen($hex) >= 3) {
                $multisigBalanceWei = $this->hexToDec($hex);
                $multisigBalanceRace = bcdiv($multisigBalanceWei, bcpow('10', '18', 0), 4);
            }
        } catch (\Throwable $e) {
            $rpcError = $e->getMessage();
        }

        return [
            'multisig_contract' => $multisig,
            'race_token' => $raceToken,
            'default_to' => $defaultTo,
            'default_amount_race' => $defaultAmountRace,
            'amount_wei' => $amountWei,
            'transfer_calldata' => $transferCalldata,
            'multisig_balance_wei' => $multisigBalanceWei,
            'multisig_balance_race' => $multisigBalanceRace,
            'rpc_error' => $rpcError,
            'chain_id' => 56,
            'multisig_signers' => [
                '0xCc2B87f8E8AABc295e1119E186c3021bA6F32339',
                '0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24',
                '0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150',
                '0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA',
                '0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9',
            ],
        ];
    }

    public function name(): ?string
    {
        return __('Multisig RACE withdraw');
    }

    public function description(): ?string
    {
        return __('Send RACE from Multisig V3 balance via RaceCoin.transfer — 3-of-5 Submit → Confirm → Execute.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.multisig-race-withdraw'),
        ];
    }

    private function hexToDec(string $hex): string
    {
        $hex = strtolower(ltrim($hex, '0x'));
        $hex = ltrim($hex, '0');
        if ($hex === '') {
            return '0';
        }
        if (function_exists('gmp_strval') && function_exists('gmp_init')) {
            return gmp_strval(gmp_init($hex, 16), 10);
        }
        $dec = '0';
        $len = strlen($hex);
        for ($i = 0; $i < $len; $i++) {
            $dec = bcmul($dec, '16', 0);
            $dec = bcadd($dec, (string) hexdec($hex[$i]), 0);
        }

        return $dec;
    }
}
