<?php

declare(strict_types=1);

namespace App\Services\Blockchain;

use App\Support\MultisigAdminContext;

/**
 * Read-only: BUY (0%) + SELL (2% USDT) fee wallets for admin dashboard — merged with BUY split table.
 */
final class SwapSellUsdtFeeBalanceReader
{
    private const SEL_FEE_RECIPIENT = '0x46904840';

    private const SEL_BALANCE_OF = '0x70a08231';

    /**
     * Up to 3 rows: BUY fee + one SELL row per distinct on-chain feeRecipient (Controller / InternalSwap).
     *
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
        $sources = [
            'SwapController' => strtolower(trim((string) ($cfg['swap_controller'] ?? ''))),
            'InternalSwap' => strtolower(trim((string) ($cfg['internal_swap'] ?? ''))),
        ];

        $byAddress = [];
        $rpc = null;

        foreach ($sources as $source => $contract) {
            if (! preg_match('/^0x[a-f0-9]{40}$/', $contract)) {
                continue;
            }
            try {
                $rpc ??= BscJsonRpcClient::fromConfig();
                $addr = $this->readFeeRecipient($rpc, $contract);
                if ($addr === null || $addr === '0x0000000000000000000000000000000000000000') {
                    continue;
                }
                $byAddress[$addr]['sources'][] = $source;
            } catch (\Throwable) {
                continue;
            }
        }

        $configured = strtolower(trim((string) MultisigAdminContext::base()['fee_recipient']));
        if (preg_match('/^0x[a-f0-9]{40}$/', $configured) && $configured !== '0x0000000000000000000000000000000000000000') {
            $byAddress[$configured]['sources'][] = 'configured';
        }

        if ($byAddress === [] || ! preg_match('/^0x[a-f0-9]{40}$/', $usdt)) {
            return [
                'ok' => false,
                'error' => 'Could not read SELL fee wallet from the chain.',
                'rows' => $rows,
            ];
        }

        try {
            $rpc ??= BscJsonRpcClient::fromConfig();
            foreach ($byAddress as $addr => $meta) {
                $sources = array_values(array_unique($meta['sources'] ?? []));
                $label = count($sources) === 1
                    ? 'SELL fee ('.$sources[0].')'
                    : 'SELL fee wallet';
                $bal = $this->usdtBalance($rpc, $usdt, $addr);
                $rows[] = [
                    'label' => $label,
                    'share' => '2% USDT',
                    'address' => $addr,
                    'usdt' => $bal ?? '—',
                ];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'rows' => $rows];
        }

        return ['ok' => true, 'error' => null, 'rows' => $rows];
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