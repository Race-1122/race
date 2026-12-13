<?php

declare(strict_types=1);

namespace App\Services\Blockchain;

/**
 * Read-only. On each admin dashboard open, fetch the BUY split wallets
 * and their live USDT balances. Liquidity is the InternalSwap USDT reserve.
 */
final class BuyDistributionBalanceReader
{
    private const SEL_CONFIG = '0x45c09e6b';

    private const SEL_BALANCE_OF = '0x70a08231';

    /**
     * @return array{ok: bool, error: ?string, rows: list<array{label: string, share: string, address: string, usdt: string}>}
     */
    public function read(): array
    {
        $labels = [
            'Liquidity 55%',
            'Treasury 20%',
            'BTC / Crypto / Forex 10%',
            'Personal expense 10%',
            'Validators 5%',
        ];
        $shares = ['55%', '20%', '10%', '10%', '5%'];
        $rows = [];
        for ($i = 0; $i < 5; $i++) {
            $rows[] = [
                'label' => $labels[$i],
                'share' => $shares[$i],
                'address' => '',
                'usdt' => '—',
            ];
        }

        $pool = app(RaceInternalSwapPriceService::class)->reservesSnapshot();
        if (! empty($pool['reserve_usdt'])) {
            $rows[0]['address'] = (string) ($pool['internal_swap'] ?? '');
            $rows[0]['usdt'] = (string) $pool['reserve_usdt'];
        }

        $controller = strtolower(trim((string) config('blockchain.contracts.swap_controller', '')));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $controller)) {
            return [
                'ok' => $rows[0]['usdt'] !== '—',
                'error' => 'SwapController address is not set.',
                'rows' => $rows,
            ];
        }

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $cfgHex = strtolower(preg_replace('/^0x/', '', (string) $rpc->call('eth_call', [[
                'to' => $controller,
                'data' => self::SEL_CONFIG,
            ], 'latest'])) ?? '');
            $usdt = strtolower(trim((string) config('blockchain.contracts.usdt', '')));
            if (strlen($cfgHex) < 64 * 11 || ! preg_match('/^0x[a-f0-9]{40}$/', $usdt)) {
                return ['ok' => false, 'error' => 'Could not read BUY wallets from the chain.', 'rows' => $rows];
            }

            for ($i = 1; $i < 5; $i++) {
                $addr = '0x'.substr($cfgHex, 64 * (6 + $i) + 24, 40);
                $rows[$i]['address'] = $addr;
                if ($addr === '0x0000000000000000000000000000000000000000') {
                    continue;
                }
                $bal = $this->usdtBalance($rpc, $usdt, $addr);
                if ($bal !== null) {
                    $rows[$i]['usdt'] = $bal;
                }
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'rows' => $rows];
        }

        return ['ok' => true, 'error' => null, 'rows' => $rows];
    }

    private function usdtBalance(BscJsonRpcClient $rpc, string $usdt, string $address): ?string
    {
        $data = self::SEL_BALANCE_OF.str_pad(substr($address, 2), 64, '0', STR_PAD_LEFT);
        $raw = $rpc->call('eth_call', [['to' => $usdt, 'data' => $data], 'latest']);
        if (! is_string($raw) || ! preg_match('/^0x[0-9a-fA-F]+$/', $raw)) {
            return null;
        }
        $hex = ltrim(substr($raw, 2), '0');
        if ($hex === '') {
            return '0.00';
        }
        $dec = '0';
        foreach (str_split($hex) as $ch) {
            $dec = bcadd(bcmul($dec, '16', 0), (string) hexdec($ch), 0);
        }

        return number_format((float) bcdiv($dec, bcpow('10', '18', 0), 6), 2, '.', ',');
    }
}
