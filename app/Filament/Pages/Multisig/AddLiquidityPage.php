<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Filament\Pages\Liquidity\LiquidityToolPage;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Support\MultisigAdminContext;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Session;

/**
 * Deploy-admin add liquidity + Multisig withdraw LP (single console).
 */
class AddLiquidityPage extends LiquidityToolPage
{
    public string $withdraw_to = '';

    public string $withdraw_purpose = 'LP withdraw';

    public string $withdraw_race_amount = '0';

    public string $withdraw_usdt_amount = '0';

    protected static ?string $slug = 'add-liquidity';

    protected function orchidView(): string
    {
        return 'filament.partials.liquidity-console';
    }

    protected function pageData(): array
    {
        $ctx = $this->multisigContext();
        $live = $this->readLive($ctx);
        $ops = Session::get('multisig_liquidity_ops', []);

        return array_merge($ctx, [
            'live' => $live,
            'admin_wallet' => $live['admin'] ?: '0x4b6e78fe59dffbc08a2b91048d2532ecfef74af6',
            'page_title' => __('Liquidity console'),
            'ops' => is_array($ops) ? $ops : [],
            'storage_prefix' => 'race.ms.liq',
        ]);
    }

    public function prepareWithdraw(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['internal_swap'] === '') {
            Notification::make()->title('RACE_INTERNAL_SWAP missing.')->send();

            return;
        }

        $to = strtolower(trim($this->withdraw_to));
        $purpose = trim($this->withdraw_purpose);
        $raceHuman = trim($this->withdraw_race_amount);
        $usdtHuman = trim($this->withdraw_usdt_amount);

        if (! preg_match('/^0x[a-f0-9]{40}$/', $to)) {
            Notification::make()->title(__('Invalid to wallet.'))->send();

            return;
        }
        if ($purpose === '') {
            Notification::make()->title(__('Purpose required.'))->send();

            return;
        }

        $raceWei = $this->toWei18($raceHuman);
        $usdtWei = $this->toWei18($usdtHuman);
        if ($raceWei === '0' && $usdtWei === '0') {
            Notification::make()->title(__('At least one of RACE or USDT must be > 0.'))->send();

            return;
        }

        $calldata = $this->encodeWithdrawLiquidity($raceWei, $usdtWei, $to, $purpose);
        $ops = [[
            'id' => 'liq-'.substr($to, 2, 8).'-'.substr(md5($calldata), 0, 6),
            'title' => 'withdrawLiquidity RACE='.$raceHuman.' USDT='.$usdtHuman,
            'hint' => 'InternalSwap → '.$to.' · '.$purpose,
            'target' => $ctx['internal_swap'],
            'calldata' => $calldata,
            'value' => '0',
        ]];

        Session::put('multisig_liquidity_ops', $ops);
        Notification::make()
            ->title(__('LP withdraw prepared'))
            ->body(__('Neeche Submit → Confirm (2 aur signers) → Execute.'))
            ->success()
            ->send();
    }

    public function clearWithdrawPrepared(): void
    {
        Session::forget('multisig_liquidity_ops');
        Notification::make()->title(__('Cleared.'))->send();
    }

    private function toWei18(string $human): string
    {
        $human = trim($human);
        if ($human === '' || $human === '0') {
            return '0';
        }
        if (! preg_match('/^\d+(\.\d+)?$/', $human)) {
            return '0';
        }
        [$w, $f] = array_pad(explode('.', $human, 2), 2, '0');
        $f = str_pad(substr($f, 0, 18), 18, '0');
        $combined = ltrim($w.$f, '0');

        return $combined === '' ? '0' : $combined;
    }

    private function encodeWithdrawLiquidity(string $raceWei, string $usdtWei, string $to, string $purpose): string
    {
        $selector = '6848c849';
        $head = MultisigAdminContext::padUint($raceWei)
            .MultisigAdminContext::padUint($usdtWei)
            .MultisigAdminContext::padAddress($to)
            .MultisigAdminContext::padUint(128);

        $bytes = bin2hex($purpose);
        $len = intdiv(strlen($bytes), 2);
        $pad = (32 - ($len % 32)) % 32;
        $tail = MultisigAdminContext::padUint((string) $len).$bytes.str_repeat('00', $pad);

        return '0x'.$selector.$head.$tail;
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