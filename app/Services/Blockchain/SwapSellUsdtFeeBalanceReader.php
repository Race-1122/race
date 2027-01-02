<?php

declare(strict_types=1);

namespace App\Services\Blockchain;

/**
 * Read-only: BUY (0%) + SELL (2% USDT) fee wallet addresses and live USDT balance.
 */
final class SwapSellUsdtFeeBalanceReader
{
    /** Mainnet platform / treasury fee wallet (always shown on admin dashboard). */
    public const PLATFORM_FEE_WALLET = '0x9e6f084c64098d661673424eb18ca4212b8b493f';

    private const SEL_FEE_RECIPIENT = '0x46904840';

    private const SEL_BALANCE_OF = '0x70a08231';

    /**
     * @return array{
     *     ok: bool,
     *     error: ?string,
     *     sell_wallet: ?array{address: string, usdt: string, controller: ?string, internal: ?string, source: string},
     *     platform_wallet: ?array{address: string, usdt: string, label: string, note: string},
     *     rows: list<array{label: string, share: string, address: string, address_hint: ?string, usdt: string}>
     * }
     */
    public function read(): array
    {
        $rows = [
            [
                'label' => 'BUY fee',
                'share' => '0%',
                'address' => '',
                'address_hint' => 'No separate fee wallet — USDT goes to 55% pool + 45% wallets above',
                'usdt' => '—',
            ],
        ];

        $cfg = config('blockchain.contracts', []);
        $usdt = strtolower(trim((string) ($cfg['usdt'] ?? '')));
        $configured = strtolower(trim((string) ($cfg['platform_fee_wallet'] ?? '')));

        $chain = $this->readChainFeeRecipients();
        $sellAddress = $this->resolveSellFeeRecipient($configured, $chain);
        $source = ($chain['controller'] !== null || $chain['internal'] !== null) ? 'on-chain feeRecipient' : 'configured .env';

        if ($sellAddress === null) {
            return [
                'ok' => false,
                'error' => 'SELL fee wallet address is not configured on-chain or in .env.',
                'sell_wallet' => null,
                'platform_wallet' => null,
                'rows' => $rows,
            ];
        }

        if (! preg_match('/^0x[a-f0-9]{40}$/', $usdt)) {
            return [
                'ok' => false,
                'error' => 'USDT contract is not configured.',
                'sell_wallet' => null,
                'platform_wallet' => null,
                'rows' => $rows,
            ];
        }

        $sellWallet = [
            'address' => $sellAddress,
            'usdt' => '—',
            'controller' => $chain['controller'],
            'internal' => $chain['internal'],
            'source' => $source,
        ];

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $bal = $this->usdtBalance($rpc, $usdt, $sellAddress);
            $sellWallet['usdt'] = $bal ?? '—';
            $rows[] = [
                'label' => 'Swap SELL fee wallet (on-chain)',
                'share' => '2% USDT',
                'address' => $sellAddress,
                'address_hint' => null,
                'usdt' => $sellWallet['usdt'],
            ];

            $platformWallet = $this->readPlatformWallet($rpc, $usdt);
            if ($platformWallet !== null && strtolower($platformWallet['address']) !== strtolower($sellAddress)) {
                $rows[] = [
                    'label' => $platformWallet['label'],
                    'share' => 'Fee treasury',
                    'address' => $platformWallet['address'],
                    'address_hint' => $platformWallet['note'],
                    'usdt' => $platformWallet['usdt'],
                ];
            }
        } catch (\Throwable $e) {
            $rows[] = [
                'label' => 'Swap SELL fee wallet',
                'share' => '2% USDT',
                'address' => $sellAddress,
                'address_hint' => null,
                'usdt' => '—',
            ];

            $platformWallet = null;

            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'sell_wallet' => $sellWallet,
                'platform_wallet' => $platformWallet,
                'rows' => $rows,
            ];
        }

        return [
            'ok' => true,
            'error' => null,
            'sell_wallet' => $sellWallet,
            'platform_wallet' => $platformWallet ?? null,
            'rows' => $rows,
        ];
    }

    /**
     * @return ?array{address: string, usdt: string, label: string, note: string}
     */
    private function readPlatformWallet(BscJsonRpcClient $rpc, string $usdt): ?array
    {
        $address = $this->resolvePlatformDisplayWallet();
        if (! preg_match('/^0x[a-f0-9]{40}$/', $address)) {
            return null;
        }

        $bal = $this->usdtBalance($rpc, $usdt, $address);

        return [
            'address' => $address,
            'usdt' => $bal ?? '—',
            'label' => 'Platform fee wallet',
            'note' => 'MAINNET_FEE_RECIPIENT — monitor USDT balance (may differ from on-chain feeRecipient until Multisig update)',
        ];
    }

    private function resolvePlatformDisplayWallet(): string
    {
        $fromEnv = strtolower(trim((string) env('MAINNET_FEE_RECIPIENT', '')));
        if (preg_match('/^0x[a-f0-9]{40}$/', $fromEnv)) {
            return $fromEnv;
        }

        return self::PLATFORM_FEE_WALLET;
    }

    /**
     * @return array{controller: ?string, internal: ?string}
     */
    private function readChainFeeRecipients(): array
    {
        $out = ['controller' => null, 'internal' => null];
        $cfg = config('blockchain.contracts', []);

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $map = ['controller' => 'swap_controller', 'internal' => 'internal_swap'];
            foreach ($map as $label => $key) {
                $contract = strtolower(trim((string) ($cfg[$key] ?? '')));
                if (! preg_match('/^0x[a-f0-9]{40}$/', $contract)) {
                    continue;
                }
                $addr = $this->readFeeRecipient($rpc, $contract);
                if ($addr !== null && $addr !== '0x0000000000000000000000000000000000000000') {
                    $out[$label] = $addr;
                }
            }
        } catch (\Throwable) {
            // ignore
        }

        return $out;
    }

    /**
     * @param array{controller: ?string, internal: ?string} $chain
     */
    private function resolveSellFeeRecipient(string $configured, array $chain): ?string
    {
        $fromChain = [];
        foreach (['controller', 'internal'] as $key) {
            $addr = $chain[$key] ?? null;
            if (is_string($addr) && $addr !== '') {
                $fromChain[$addr] = true;
            }
        }

        if (count($fromChain) === 1) {
            return (string) array_key_first($fromChain);
        }

        if (count($fromChain) > 1) {
            if (isset($fromChain[$configured])) {
                return $configured;
            }

            return (string) array_key_first($fromChain);
        }

        if (preg_match('/^0x[a-f0-9]{40}$/', $configured)) {
            return $configured;
        }

        return null;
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