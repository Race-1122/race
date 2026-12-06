<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Services\Blockchain\BscJsonRpcClient;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

/**
 * Deploy-admin wallet adds RACE+USDT to InternalSwap (not Multisig).
 */
class AdminAddLiquidityScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $live = $this->readLive($ctx);

        return array_merge($ctx, [
            'live' => $live,
            'admin_wallet' => $live['admin'] ?: '0x4b6e78fe59dffbc08a2b91048d2532ecfef74af6',
            'page_title' => __('Add liquidity (RACE + USDT)'),
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Add liquidity');
    }

    public function description(): ?string
    {
        return __('Add RACE+USDT to the InternalSwap pool from the deploy admin wallet (not the Multisig).');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.admin-add-liquidity'),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{
     *   rpc_ok: bool,
     *   admin: string|null,
     *   reserve_race: string|null,
     *   reserve_usdt: string|null,
     *   admin_race: string|null,
     *   admin_usdt: string|null,
     *   price: string|null,
     *   error: string|null
     * }
     */
    private function readLive(array $ctx): array
    {
        $out = [
            'rpc_ok' => false,
            'admin' => null,
            'reserve_race' => null,
            'reserve_usdt' => null,
            'admin_race' => null,
            'admin_usdt' => null,
            'price' => null,
            'error' => null,
        ];

        $internal = (string) ($ctx['internal_swap'] ?? '');
        $race = (string) ($ctx['race_token'] ?? '');
        $usdt = (string) ($ctx['usdt'] ?? '');
        if ($internal === '' || $race === '' || $usdt === '') {
            $out['error'] = 'InternalSwap / Race / USDT address missing in config';

            return $out;
        }

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $out['rpc_ok'] = true;

            $adminHex = $rpc->call('eth_call', [['to' => $internal, 'data' => '0xf851a440'], 'latest']);
            $admin = $this->decodeAddress($adminHex);
            $out['admin'] = $admin;

            $resHex = $rpc->call('eth_call', [['to' => $internal, 'data' => '0x0902f1ac'], 'latest']);
            $resHex = strtolower(preg_replace('/^0x/', '', (string) $resHex) ?? '');
            if (strlen($resHex) >= 128) {
                $out['reserve_race'] = $this->weiHexToHuman(substr($resHex, 0, 64));
                $out['reserve_usdt'] = $this->weiHexToHuman(substr($resHex, 64, 64));
            }

            $priceHex = $rpc->call('eth_call', [['to' => $internal, 'data' => '0xe4c69bc8'], 'latest']);
            $out['price'] = $this->weiHexToHuman(strtolower(preg_replace('/^0x/', '', (string) $priceHex) ?? ''));

            if ($admin !== null) {
                $balDataRace = '0x70a08231'.str_pad(substr($admin, 2), 64, '0', STR_PAD_LEFT);
                $balDataUsdt = '0x70a08231'.str_pad(substr($admin, 2), 64, '0', STR_PAD_LEFT);
                $out['admin_race'] = $this->weiHexToHuman(
                    strtolower(preg_replace('/^0x/', '', (string) $rpc->call('eth_call', [['to' => $race, 'data' => $balDataRace], 'latest'])) ?? '')
                );
                $out['admin_usdt'] = $this->weiHexToHuman(
                    strtolower(preg_replace('/^0x/', '', (string) $rpc->call('eth_call', [['to' => $usdt, 'data' => $balDataUsdt], 'latest'])) ?? '')
                );
            }
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    private function decodeAddress(?string $hex): ?string
    {
        $hex = strtolower(preg_replace('/^0x/', '', (string) $hex) ?? '');
        if (strlen($hex) < 64) {
            return null;
        }

        return '0x'.substr($hex, -40);
    }

    private function hexToDecString(string $hex): string
    {
        $hex = ltrim(strtolower($hex), '0');
        if ($hex === '') {
            return '0';
        }
        if (function_exists('gmp_init')) {
            return gmp_strval(gmp_init($hex, 16), 10);
        }

        return (string) hexdec($hex);
    }

    private function weiHexToHuman(string $hex64): string
    {
        $hex64 = str_pad(strtolower(preg_replace('/^0x/', '', $hex64) ?? ''), 64, '0', STR_PAD_LEFT);
        $dec = $this->hexToDecString($hex64);
        if ($dec === '0') {
            return '0';
        }
        if (strlen($dec) <= 18) {
            return '0.'.str_pad($dec, 18, '0', STR_PAD_LEFT);
        }

        $whole = substr($dec, 0, -18);
        $frac = rtrim(substr($dec, -18), '0');

        return $frac === '' ? $whole : $whole.'.'.$frac;
    }
}
