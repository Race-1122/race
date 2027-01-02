<?php

declare(strict_types=1);

namespace App\Services\Blockchain;

/**
 * Read-only: BUY (0%) + platform fee wallet USDT balance for admin dashboard.
 */
final class SwapSellUsdtFeeBalanceReader
{
    private const SEL_BALANCE_OF = '0x70a08231';

    /**
     * @return array{ok: bool, error: ?string, rows: list<array{label: string, share: string, address: string, usdt: string}>}
     */
    public function read(): array
    {
        $rows = [
            [
                'label' => 'BUY fee',
                'share' => '0%',
                'address' => '',
                'usdt' => '—',
            ],
        ];

        $cfg = config('blockchain.contracts', []);
        $usdt = strtolower(trim((string) ($cfg['usdt'] ?? '')));
        $feeWallet = strtolower(trim((string) ($cfg['platform_fee_wallet'] ?? '')));

        if (! preg_match('/^0x[a-f0-9]{40}$/', $feeWallet)) {
            return [
                'ok' => false,
                'error' => 'Platform fee wallet address is not configured.',
                'rows' => $rows,
            ];
        }

        if (! preg_match('/^0x[a-f0-9]{40}$/', $usdt)) {
            return [
                'ok' => false,
                'error' => 'USDT contract is not configured.',
                'rows' => $rows,
            ];
        }

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $bal = $this->usdtBalance($rpc, $usdt, $feeWallet);
            $rows[] = [
                'label' => 'Fee wallet',
                'share' => 'SELL 2% USDT',
                'address' => $feeWallet,
                'usdt' => $bal ?? '—',
            ];
        } catch (\Throwable $e) {
            $rows[] = [
                'label' => 'Fee wallet',
                'share' => 'SELL 2% USDT',
                'address' => $feeWallet,
                'usdt' => '—',
            ];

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