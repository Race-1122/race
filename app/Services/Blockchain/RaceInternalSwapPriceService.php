<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Live RACE/USDT from InternalSwap vault (same price Swap UI uses).
 * Prefers effectivePriceUsdtPerRace (pool USDT÷RACE), else getReserves ratio, else stored priceUsdtPerRace.
 */
final class RaceInternalSwapPriceService
{
    private const EFFECTIVE_PRICE = '0x8d7f439a';

    private const STORED_PRICE = '0xe4c69bc8';

    private const GET_RESERVES = '0x0902f1ac';

    private const CACHE_KEY = 'race.internal_swap.price_usd';

    private const CACHE_TTL_SECONDS = 30;

    /**
     * USDT per 1 RACE (human float). Null when vault/RPC unavailable.
     * Display / soft quotes only — may use short cache.
     */
    public function priceUsd(): ?float
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_float($cached) || is_int($cached)) {
                $asFloat = (float) $cached;

                return $asFloat > 0 ? $asFloat : null;
            }
        } catch (\Throwable) {
            // Cache store unavailable — still fetch live price.
        }

        $price = $this->fetchLivePriceUsd();
        if ($price !== null && $price > 0) {
            $this->remember($price);
        }

        return $price;
    }

    /**
     * Withdraw mint gate: fresh InternalSwap eth_call only (no cache, no Pancake/ICO).
     * Retries up to $maxAttempts (capped at 10). Throws when live price cannot be read.
     *
     * @throws \RuntimeException
     */
    public function requireLivePriceUsd(int $maxAttempts = 10): float
    {
        $maxAttempts = max(1, min(10, $maxAttempts));

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                Cache::forget(self::CACHE_KEY);
            } catch (\Throwable) {
                // ignore
            }

            $price = $this->fetchLivePriceUsd();
            if ($price !== null && $price > 0) {
                $this->remember($price);

                return $price;
            }

            Log::warning('InternalSwap live price attempt failed', [
                'attempt' => $attempt,
                'max' => $maxAttempts,
            ]);

            if ($attempt < $maxAttempts) {
                usleep(200_000);
            }
        }

        throw new \RuntimeException(
            'Live InternalSwap price unavailable after '.$maxAttempts.' attempts.',
        );
    }

    private function remember(float $price): void
    {
        try {
            Cache::put(self::CACHE_KEY, $price, self::CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            // ignore cache write failures
        }
    }

    private function fetchLivePriceUsd(): ?float
    {
        try {
            $internal = strtolower(trim((string) config('blockchain.contracts.internal_swap', '')));
            if ($internal === '' || ! str_starts_with($internal, '0x') || strlen($internal) !== 42) {
                return null;
            }

            $rpc = BscJsonRpcClient::fromConfig();

            $wei = $this->readUint256($rpc, $internal, self::EFFECTIVE_PRICE);
            if ($wei === null || $wei === '0') {
                $wei = $this->reservesRatioWei($rpc, $internal);
            }
            if ($wei === null || $wei === '0') {
                $wei = $this->readUint256($rpc, $internal, self::STORED_PRICE);
            }

            if ($wei === null || $wei === '0') {
                return null;
            }

            if (function_exists('bcdiv')) {
                $human = bcdiv($wei, bcpow('10', '18', 0), 8);

                return (float) $human;
            }

            return ((float) $wei) / 1e18;
        } catch (\Throwable $e) {
            Log::warning('Race InternalSwap price fetch failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function reservesRatioWei(BscJsonRpcClient $rpc, string $to): ?string
    {
        $hex = $rpc->call('eth_call', [[
            'to' => $to,
            'data' => self::GET_RESERVES,
        ], 'latest']);

        if (! is_string($hex) || $hex === '' || $hex === '0x') {
            return null;
        }

        $raw = strtolower(ltrim($hex, '0x'));
        $raw = str_pad($raw, 128, '0', STR_PAD_LEFT);
        if (strlen($raw) < 128) {
            return null;
        }

        $raceWei = $this->hexToDec(substr($raw, 0, 64));
        $usdtWei = $this->hexToDec(substr($raw, 64, 64));
        if ($raceWei === '0' || bccomp($raceWei, '0', 0) <= 0) {
            return null;
        }

        // ratio = usdt * 1e18 / race (18-decimal USDT per 1 RACE)
        return bcdiv(bcmul($usdtWei, bcpow('10', '18', 0), 0), $raceWei, 0);
    }

    private function readUint256(BscJsonRpcClient $rpc, string $to, string $selector): ?string
    {
        $hex = $rpc->call('eth_call', [[
            'to' => $to,
            'data' => $selector,
        ], 'latest']);

        if (! is_string($hex) || $hex === '' || $hex === '0x') {
            return null;
        }

        $hex = strtolower(ltrim($hex, '0x'));
        if ($hex === '') {
            return '0';
        }

        return $this->hexToDec($hex);
    }

    private function hexToDec(string $hex): string
    {
        if (function_exists('gmp_init')) {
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
