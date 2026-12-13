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

    /**
     * Admin / ops snapshot: vault reserves + live USDT-per-RACE price.
     *
     * @return array{
     *     ok: bool,
     *     internal_swap: string,
     *     reserve_race: string|null,
     *     reserve_usdt: string|null,
     *     price_usd: string|null,
     *     tvl_usdt: string|null,
     *     error: string|null
     * }
     */
    public function reservesSnapshot(): array
    {
        $internal = strtolower(trim((string) config('blockchain.contracts.internal_swap', '')));
        $out = [
            'ok' => false,
            'internal_swap' => $internal,
            'reserve_race' => null,
            'reserve_usdt' => null,
            'price_usd' => null,
            'tvl_usdt' => null,
            'error' => null,
        ];

        if ($internal === '' || ! str_starts_with($internal, '0x') || strlen($internal) !== 42) {
            $out['error'] = 'RACE_INTERNAL_SWAP not configured';

            return $out;
        }

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $reserves = $this->readReserves($rpc, $internal);
            $race = $reserves['race'] ?? '0';
            $usdt = $reserves['usdt'] ?? '0';

            $out['reserve_race'] = $this->weiToHuman($race);
            $out['reserve_usdt'] = $this->weiToHuman($usdt);

            $priceWei = null;
            if (bccomp($race, '0', 0) > 0 && bccomp($usdt, '0', 0) > 0) {
                $priceWei = bcdiv(bcmul($usdt, bcpow('10', '18', 0), 0), $race, 0);
            }
            if ($priceWei === null || $priceWei === '0') {
                $priceWei = $this->readUint256($rpc, $internal, self::EFFECTIVE_PRICE);
            }
            if ($priceWei === null || $priceWei === '0') {
                $priceWei = $this->readUint256($rpc, $internal, self::STORED_PRICE);
            }

            if ($priceWei !== null && $priceWei !== '0') {
                $priceHuman = $this->weiToHuman($priceWei, 8);
                $out['price_usd'] = $priceHuman;
                $this->remember((float) $priceHuman);
            }

            // TVL ≈ USDT reserve + (RACE reserve × price)
            if ($out['reserve_usdt'] !== null && $out['price_usd'] !== null && $out['reserve_race'] !== null) {
                $raceUsd = bcmul($out['reserve_race'], $out['price_usd'], 8);
                $out['tvl_usdt'] = number_format((float) bcadd($out['reserve_usdt'], $raceUsd, 8), 2, '.', '');
            }

            $out['ok'] = true;
        } catch (\Throwable $e) {
            Log::warning('InternalSwap reserves snapshot failed', ['error' => $e->getMessage()]);
            $out['error'] = $e->getMessage();
        }

        return $out;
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
                $reserves = $this->readReserves($rpc, $internal);
                $race = $reserves['race'] ?? '0';
                $usdt = $reserves['usdt'] ?? '0';
                if (bccomp($race, '0', 0) > 0 && bccomp($usdt, '0', 0) > 0) {
                    $wei = bcdiv(bcmul($usdt, bcpow('10', '18', 0), 0), $race, 0);
                }
            }
            if ($wei === null || $wei === '0') {
                $wei = $this->readUint256($rpc, $internal, self::STORED_PRICE);
            }

            if ($wei === null || $wei === '0') {
                return null;
            }

            return (float) $this->weiToHuman($wei, 8);
        } catch (\Throwable $e) {
            Log::warning('Race InternalSwap price fetch failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{race: string, usdt: string}
     */
    private function readReserves(BscJsonRpcClient $rpc, string $to): array
    {
        $hex = $rpc->call('eth_call', [[
            'to' => $to,
            'data' => self::GET_RESERVES,
        ], 'latest']);

        if (! is_string($hex) || $hex === '' || $hex === '0x') {
            return ['race' => '0', 'usdt' => '0'];
        }

        $raw = strtolower(ltrim($hex, '0x'));
        $raw = str_pad($raw, 128, '0', STR_PAD_LEFT);
        if (strlen($raw) < 128) {
            return ['race' => '0', 'usdt' => '0'];
        }

        return [
            'race' => $this->hexToDec(substr($raw, 0, 64)),
            'usdt' => $this->hexToDec(substr($raw, 64, 64)),
        ];
    }

    private function weiToHuman(string $wei, int $decimals = 6): string
    {
        if (function_exists('bcdiv')) {
            $human = bcdiv($wei, bcpow('10', '18', 0), max(2, $decimals));

            return rtrim(rtrim($human, '0'), '.') ?: '0';
        }

        return number_format(((float) $wei) / 1e18, $decimals, '.', '');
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
