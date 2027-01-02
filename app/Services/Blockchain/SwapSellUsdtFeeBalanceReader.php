<?php

declare(strict_types=1);

namespace App\Services\Blockchain;

/**
 * Read-only: SELL swap USDT fee recipient(s) on Controller / InternalSwap + live USDT balance.
 */
final class SwapSellUsdtFeeBalanceReader
{
    private const SEL_FEE_RECIPIENT = '0x46904840';

    private const SEL_BALANCE_OF = '0x70a08231';

    /**
     * @return array{ok: bool, error: ?string, rows: list<array{label: string, share: string, contract: string, address: string, usdt: string}>}
     */
    public function read(): array
    {
        $rows = [];
        $contracts = [
            ['label' => 'SELL fee (SwapController)', 'key' => 'swap_controller'],
            ['label' => 'SELL fee (InternalSwap)', 'key' => 'internal_swap'],
        ];

        $cfg = config('blockchain.contracts', []);
        $usdt = strtolower(trim((string) ($cfg['usdt'] ?? '')));
        $rpc = null;

        foreach ($contracts as $def) {
            $contract = strtolower(trim((string) ($cfg[$def['key']] ?? '')));
            $row = [
                'label' => $def['label'],
                'share' => '2% USDT on SELL',
                'contract' => $contract,
                'address' => '',
                'usdt' => '—',
            ];

            if (! preg_match('/^0x[a-f0-9]{40}$/', $contract)) {
                $rows[] = $row;

                continue;
            }

            try {
                $rpc ??= BscJsonRpcClient::fromConfig();
                $addr = $this->readFeeRecipient($rpc, $contract);
                $row['address'] = $addr ?? '';
                if ($addr !== null && $addr !== '0x0000000000000000000000000000000000000000' && preg_match('/^0x[a-f0-9]{40}$/', $usdt)) {
                    $bal = $this->usdtBalance($rpc, $usdt, $addr);
                    if ($bal !== null) {
                        $row['usdt'] = $bal;
                    }
                }
            } catch (\Throwable) {
                // keep partial row
            }

            $rows[] = $row;
        }

        $anyUsdt = collect($rows)->contains(fn (array $r) => ($r['usdt'] ?? '—') !== '—');
        $anyAddr = collect($rows)->contains(fn (array $r) => ($r['address'] ?? '') !== '');

        return [
            'ok' => $anyUsdt || $anyAddr,
            'error' => $anyAddr || $anyUsdt ? null : 'Could not read SELL fee wallets from the chain.',
            'rows' => $rows,
        ];
    }

    private function readFeeRecipient(BscJsonRpcClient $rpc, string $contract): ?string
    {
        $raw = $rpc->call('eth_call', [['to' => $contract, 'data' => self::SEL_FEE_RECIPIENT], 'latest']);
        if (! is_string($raw) || strlen($raw) < 42) {
            return null;
        }

        $address = '0x'.strtolower(substr($raw, -40));

        return preg_match('/^0x[a-f0-9]{40}$/', $address) ? $address : null;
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