<?php

declare(strict_types=1);

namespace App\Support;

/**
 * ABI encode RaceSwapController distribution Multisig calldata (no private keys).
 * Selectors from ethers.id(...) against compiled RaceSwapController ABI.
 */
final class RaceDistributionCalldata
{
    /** setDistributionConfig(uint16[5],address[5]) */
    public const SET_CONFIG = 'd5abbc23';

    public const SET_ENABLED = '43bb18ff';

    public const SET_WALLET = '6fc03cfa';

    public static function setDistributionConfig(array $bps, array $wallets): string
    {
        self::assertBps($bps);
        self::assertWallets($wallets);

        $encodedBps = '';
        foreach ($bps as $b) {
            $encodedBps .= str_pad(dechex((int) $b), 64, '0', STR_PAD_LEFT);
        }
        $encodedWallets = '';
        foreach ($wallets as $w) {
            $encodedWallets .= str_pad(strtolower(substr($w, 2)), 64, '0', STR_PAD_LEFT);
        }

        return '0x'.self::SET_CONFIG.$encodedBps.$encodedWallets;
    }

    public static function setDistributionEnabled(bool $enabled): string
    {
        $word = str_pad($enabled ? '1' : '0', 64, '0', STR_PAD_LEFT);

        return '0x'.self::SET_ENABLED.$word;
    }

    public static function setDistributionWallet(int $category, string $wallet): string
    {
        if ($category < 1 || $category > 4) {
            throw new \InvalidArgumentException('category must be 1..4');
        }
        $wallet = strtolower(trim($wallet));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $wallet)) {
            throw new \InvalidArgumentException('bad wallet');
        }
        $cat = str_pad(dechex($category), 64, '0', STR_PAD_LEFT);
        $addr = str_pad(substr($wallet, 2), 64, '0', STR_PAD_LEFT);

        return '0x'.self::SET_WALLET.$cat.$addr;
    }

    /**
     * Locked BUY deposit distribution (bps; sum 10000).
     * Liquidity 55% · Treasury 20% · BTC/Crypto/Forex 10% · Personal 10% · Validators 5%.
     *
     * @return list<int>
     */
    public static function defaultCycleBps(): array
    {
        return [5500, 2000, 1000, 1000, 500];
    }

    public static function categories(): array
    {
        return [
            0 => 'Liquidity — 55% (InternalSwap / Pancake swap slice)',
            1 => 'Treasury — 20%',
            2 => 'BTC, Crypto & Forex — 10%',
            3 => 'Personal expenses — 10%',
            4 => 'Validators — 5%',
        ];
    }

    /** @param list<int> $bps */
    private static function assertBps(array $bps): void
    {
        if (count($bps) !== 5) {
            throw new \InvalidArgumentException('need 5 bps');
        }
        $locked = self::defaultCycleBps();
        for ($i = 0; $i < 5; $i++) {
            if ((int) $bps[$i] !== (int) $locked[$i]) {
                throw new \InvalidArgumentException('bps locked to 55/20/10/10/5 cycle');
            }
        }
    }

    /** @param list<string> $wallets */
    private static function assertWallets(array $wallets): void
    {
        if (count($wallets) !== 5) {
            throw new \InvalidArgumentException('need 5 wallets');
        }
        if (strtolower($wallets[0]) !== '0x0000000000000000000000000000000000000000') {
            throw new \InvalidArgumentException('wallets[0] must be zero (liquidity locked)');
        }
        $seen = [];
        for ($i = 1; $i < 5; $i++) {
            $w = strtolower($wallets[$i]);
            if (! preg_match('/^0x[a-f0-9]{40}$/', $w) || $w === '0x0000000000000000000000000000000000000000') {
                throw new \InvalidArgumentException("bad wallet $i");
            }
            if (isset($seen[$w])) {
                throw new \InvalidArgumentException('duplicate wallet');
            }
            $seen[$w] = true;
        }
    }
}
