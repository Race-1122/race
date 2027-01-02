<?php

declare(strict_types=1);

namespace App\Support;

use App\Filament\Pages\Multisig\AddLiquidityPage;
use App\Filament\Pages\Multisig\MultisigBuyDistributionPage;
use App\Filament\Pages\Multisig\MultisigIncomeOpsPage;
use App\Filament\Pages\Multisig\MultisigLiquidityPage;
use App\Filament\Pages\Multisig\MultisigPausePage;
use App\Filament\Pages\Multisig\MultisigSetPricePage;
use App\Filament\Pages\Multisig\MultisigSwapOpsPage;
use App\Filament\Pages\Multisig\MultisigTokenOpsPage;
use App\Filament\Pages\Multisig\MultisigV3GoLivePage;
use App\Filament\Pages\Multisig\MultisigWithdrawFundsPage;

/**
 * Shared V3 Multisig addresses + signers for admin control pages.
 */
final class MultisigAdminContext
{
    /**
     * @return array{
     *   multisig: string,
     *   race_token: string,
     *   swap_controller: string,
     *   internal_swap: string,
     *   income_module: string,
     *   usdt: string,
     *   poster: string,
     *   fee_recipient: string,
     *   signers: list<string>,
     *   chain_id: int
     * }
     */
    public static function base(): array
    {
        $cfg = config('blockchain.contracts', []);

        $multisig = strtolower(trim((string) ($cfg['multisig'] ?? '')));
        if ($multisig === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $multisig)) {
            $multisig = '0xd656aba082159dc68e15f6dabc07a8184edc4a39';
        }

        $fee = strtolower(trim((string) (
            env('MAINNET_FEE_RECIPIENT')
            ?: env('ICO_ADMIN_WALLET')
            ?: '0x568b11c83a104c81c70cde58ccdbf4aa9c97b225'
        )));

        return [
            'multisig' => $multisig,
            'race_token' => strtolower(trim((string) ($cfg['race_token'] ?? ''))),
            'swap_controller' => strtolower(trim((string) ($cfg['swap_controller'] ?? ''))),
            'internal_swap' => strtolower(trim((string) ($cfg['internal_swap'] ?? ''))),
            'income_module' => strtolower(trim((string) ($cfg['income_module'] ?? ''))),
            'usdt' => strtolower(trim((string) ($cfg['usdt'] ?? '0x55d398326f99059ff775485246999027b3197955'))),
            'poster' => strtolower(trim((string) config('race_income_mint.minter_address', ''))),
            'fee_recipient' => $fee,
            'signers' => [
                '0xCc2B87f8E8AABc295e1119E186c3021bA6F32339',
                '0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24',
                '0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150',
                '0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA',
                '0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9',
            ],
            'chain_id' => 56,
        ];
    }

    /**
     * @return list<array{title: string, desc: string, url: string, group: string, sort: int}>
     */
    public static function hubPages(): array
    {
        return [
            [
                'group' => __('Emergency'),
                'sort' => 10,
                'title' => __('Pause / Unpause'),
                'desc' => __('Token, Controller, InternalSwap pause / unpause / full pause'),
                'url' => MultisigPausePage::getUrl(),
            ],
            [
                'group' => __('Treasury & pool'),
                'sort' => 20,
                'title' => __('Withdraw funds'),
                'desc' => __('Multisig → your wallet (RACE / USDT / BNB)'),
                'url' => MultisigWithdrawFundsPage::getUrl(),
            ],
            [
                'group' => __('Treasury & pool'),
                'sort' => 21,
                'title' => __('Add liquidity'),
                'desc' => __('Deploy-admin wallet: RACE + USDT into InternalSwap (not Multisig)'),
                'url' => AddLiquidityPage::getUrl(),
            ],
            [
                'group' => __('Treasury & pool'),
                'sort' => 22,
                'title' => __('Set swap price'),
                'desc' => __('Multisig setPriceUsdtPerRace — member panel rate'),
                'url' => MultisigSetPricePage::getUrl(),
            ],
            [
                'group' => __('Treasury & pool'),
                'sort' => 23,
                'title' => __('Withdraw liquidity'),
                'desc' => __('Multisig withdrawLiquidity from vault'),
                'url' => MultisigLiquidityPage::getUrl(),
            ],
            [
                'group' => __('Token & swap'),
                'sort' => 30,
                'title' => __('Token settings'),
                'desc' => __('Fee-exempt, sell-burn market, freeze-related toggles'),
                'url' => MultisigTokenOpsPage::getUrl(),
            ],
            [
                'group' => __('Token & swap'),
                'sort' => 31,
                'title' => __('Swap settings'),
                'desc' => __('Pancake on/off, distribution on/off'),
                'url' => MultisigSwapOpsPage::getUrl(),
            ],
            [
                'group' => __('Token & swap'),
                'sort' => 32,
                'title' => __('BUY 55/45 wallets'),
                'desc' => __('4 wallets + START/PAUSE split + swap pause'),
                'url' => MultisigBuyDistributionPage::getUrl(),
            ],
            [
                'group' => __('Wiring & go-live'),
                'sort' => 40,
                'title' => __('Income / Poster'),
                'desc' => __('IncomeModule.setPoster + wiring checks'),
                'url' => MultisigIncomeOpsPage::getUrl(),
            ],
            [
                'group' => __('Wiring & go-live'),
                'sort' => 41,
                'title' => __('V3 Go-Live wiring'),
                'desc' => __('First-time Controller / Module / fee-exempt wire'),
                'url' => MultisigV3GoLivePage::getUrl(),
            ],
        ];
    }

    /**
     * @return array<string, list<array{title: string, desc: string, url: string, group: string, sort: int}>>
     */
    public static function hubPageGroups(): array
    {
        $groups = [];
        foreach (self::hubPages() as $page) {
            $key = (string) $page['group'];
            $groups[$key][] = $page;
        }

        return $groups;
    }

    public static function padAddress(string $addr): string
    {
        return str_pad(substr(strtolower($addr), 2), 64, '0', STR_PAD_LEFT);
    }

    public static function padUint(string|int $dec): string
    {
        if (is_string($dec) && str_starts_with(strtolower($dec), '0x')) {
            $hex = substr($dec, 2);
        } elseif (function_exists('gmp_strval')) {
            $hex = gmp_strval(gmp_init((string) $dec, 10), 16);
        } else {
            $hex = self::decStringToHex((string) $dec);
        }

        return str_pad(strtolower($hex), 64, '0', STR_PAD_LEFT);
    }

    /** Decimal string → hex without GMP / bcmath / int cast. */
    public static function decStringToHex(string $dec): string
    {
        $dec = preg_replace('/[^\d]/', '', $dec) ?: '0';
        $dec = ltrim($dec, '0');
        if ($dec === '') {
            return '0';
        }

        $hex = '';
        while ($dec !== '0' && $dec !== '') {
            $quotient = '';
            $remainder = 0;
            $len = strlen($dec);
            for ($i = 0; $i < $len; $i++) {
                $acc = $remainder * 10 + (int) $dec[$i];
                $digit = intdiv($acc, 16);
                $remainder = $acc % 16;
                if ($quotient !== '' || $digit > 0) {
                    $quotient .= (string) $digit;
                }
            }
            $hex = dechex($remainder).$hex;
            $dec = $quotient === '' ? '0' : $quotient;
        }

        return $hex === '' ? '0' : $hex;
    }

    public static function boolWord(bool $v): string
    {
        return str_pad($v ? '1' : '0', 64, '0', STR_PAD_LEFT);
    }

    /** ERC20 transfer(to, amountWei) */
    public static function transferCalldata(string $to, string $amountWei): string
    {
        return '0xa9059cbb'.self::padAddress($to).self::padUint($amountWei);
    }

    /** pause() */
    public static function pauseCalldata(): string
    {
        return '0x8456cb59';
    }

    /** unpause() */
    public static function unpauseCalldata(): string
    {
        return '0x3f4ba83a';
    }

    /** fullPause() — Controller */
    public static function fullPauseCalldata(): string
    {
        return '0x5693730b';
    }

    public static function setFeeExemptCalldata(string $account, bool $exempt): string
    {
        return '0x8ebfc796'.self::padAddress($account).self::boolWord($exempt);
    }

    public static function setSellBurnMarketCalldata(string $market, bool $on): string
    {
        return '0xf65fcdd3'.self::padAddress($market).self::boolWord($on);
    }

    public static function setPosterCalldata(string $poster, bool $on): string
    {
        return '0x33a170ff'.self::padAddress($poster).self::boolWord($on);
    }

    /** setPancakeEnabled(bool) — RaceSwapController */
    public static function setPancakeEnabledCalldata(bool $on): string
    {
        return '0xbfc42663'.self::boolWord($on);
    }

    /** setDistributionEnabled(bool) — RaceSwapController */
    public static function setDistributionEnabledCalldata(bool $on): string
    {
        return '0x43bb18ff'.self::boolWord($on);
    }

    /** setPriceUsdtPerRace(uint256) — RaceInternalSwap (wei, 18 decimals) */
    public static function setPriceUsdtPerRaceCalldata(string $priceWei): string
    {
        return '0xfbc18b9a'.self::padUint($priceWei);
    }
}