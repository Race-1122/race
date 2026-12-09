<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Support\MultisigAdminContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

/**
 * Multisig: InternalSwap.setPriceUsdtPerRace — user panel price yahi se aata hai.
 */
class AdminMultisigSetPriceScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $live = $this->readLive((string) ($ctx['internal_swap'] ?? ''));
        $ops = Session::get('multisig_set_price_ops', []);
        $draft = Session::get('multisig_set_price_draft', $live['suggested'] ?? '0.4');

        return array_merge($ctx, [
            'ops' => is_array($ops) ? $ops : [],
            'live' => $live,
            'draft_price' => $draft,
            'storage_prefix' => 'race.ms.price',
            'page_title' => __('Set InternalSwap price (USDT per RACE)'),
            'page_note' => __('The user panel shows 0.05 because the on-chain priceUsdtPerRace is 0.05. Set the new rate from the Multisig.'),
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Set swap price');
    }

    public function description(): ?string
    {
        return __('InternalSwap.setPriceUsdtPerRace — 3-of-5 Multisig.');
    }

    public function commandBar(): iterable
    {
        return [
            Button::make(__('Prepare Multisig setPrice'))
                ->method('prepare')
                ->class('btn btn-primary'),
            Button::make(__('Use LP ratio (USDT÷RACE)'))
                ->method('prepareFromLp')
                ->class('btn btn-success'),
            Button::make(__('Clear prepared'))
                ->method('clearPrepared')
                ->class('btn btn-outline-secondary'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.multisig-set-price-status'),
            Layout::rows([
                Input::make('price')
                    ->title(__('New price (USDT per 1 RACE)'))
                    ->placeholder('e.g. 0.4')
                    ->value(Session::get('multisig_set_price_draft', '0.4')),
            ]),
            Layout::view('orchid.multisig-ops-page'),
        ];
    }

    public function prepare(Request $request): void
    {
        $priceHuman = trim((string) $request->input('price', ''));
        $this->prepareWithPrice($priceHuman);
    }

    public function prepareFromLp(): void
    {
        $ctx = $this->multisigContext();
        $live = $this->readLive((string) ($ctx['internal_swap'] ?? ''));
        $suggested = (string) ($live['suggested'] ?? '');
        if ($suggested === '' || $suggested === '0') {
            Toast::error('Pool is empty — add liquidity first.');

            return;
        }
        $this->prepareWithPrice($suggested);
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_set_price_ops');
        Toast::info('Cleared.');
    }

    private function prepareWithPrice(string $priceHuman): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['internal_swap'] === '') {
            Toast::error('RACE_INTERNAL_SWAP missing.');

            return;
        }
        if (! preg_match('/^\d+(\.\d+)?$/', $priceHuman) || (float) $priceHuman <= 0) {
            Toast::error('Invalid price.');

            return;
        }

        $wei = $this->toWei18($priceHuman);
        Session::put('multisig_set_price_draft', $priceHuman);
        Session::put('multisig_set_price_ops', [[
            'id' => 'set-price-'.substr(md5($wei), 0, 8),
            'title' => 'setPriceUsdtPerRace('.$priceHuman.')',
            'hint' => 'InternalSwap — user panel BUY/SELL isi rate pe quote karega',
            'target' => $ctx['internal_swap'],
            'calldata' => MultisigAdminContext::setPriceUsdtPerRaceCalldata($wei),
            'value' => '0',
        ]]);
        Toast::info('Prepared '.$priceHuman.' USDT/RACE. Submit → Confirm → Execute below.');
    }

    private function toWei18(string $human): string
    {
        [$w, $f] = array_pad(explode('.', $human, 2), 2, '0');
        $f = str_pad(substr($f, 0, 18), 18, '0');
        $combined = ltrim($w.$f, '0');

        return $combined === '' ? '0' : $combined;
    }

    /**
     * @return array{rpc_ok: bool, price: ?string, reserve_race: ?string, reserve_usdt: ?string, suggested: ?string, error: ?string}
     */
    private function readLive(string $internal): array
    {
        $out = [
            'rpc_ok' => false,
            'price' => null,
            'reserve_race' => null,
            'reserve_usdt' => null,
            'suggested' => null,
            'error' => null,
        ];
        if ($internal === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $internal)) {
            $out['error'] = 'InternalSwap missing';

            return $out;
        }
        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $out['rpc_ok'] = true;
            $priceHex = strtolower(preg_replace('/^0x/', '', (string) $rpc->call('eth_call', [['to' => $internal, 'data' => '0xe4c69bc8'], 'latest'])) ?? '');
            $out['price'] = $this->weiToHuman($priceHex);
            $resHex = strtolower(preg_replace('/^0x/', '', (string) $rpc->call('eth_call', [['to' => $internal, 'data' => '0x0902f1ac'], 'latest'])) ?? '');
            if (strlen($resHex) >= 128) {
                $race = $this->weiToHuman(substr($resHex, 0, 64));
                $usdt = $this->weiToHuman(substr($resHex, 64, 64));
                $out['reserve_race'] = $race;
                $out['reserve_usdt'] = $usdt;
                $r = (float) $race;
                $u = (float) $usdt;
                if ($r > 0) {
                    $out['suggested'] = rtrim(rtrim(sprintf('%.8f', $u / $r), '0'), '.');
                }
            }
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    private function weiToHuman(string $hex64): string
    {
        $hex64 = str_pad(strtolower(preg_replace('/^0x/', '', $hex64) ?? ''), 64, '0', STR_PAD_LEFT);
        $hex = ltrim($hex64, '0');
        if ($hex === '') {
            return '0';
        }
        $dec = function_exists('gmp_init')
            ? gmp_strval(gmp_init($hex, 16), 10)
            : (string) hexdec($hex);
        if (strlen($dec) <= 18) {
            return '0.'.str_pad($dec, 18, '0', STR_PAD_LEFT);
        }
        $whole = substr($dec, 0, -18);
        $frac = rtrim(substr($dec, -18), '0');

        return $frac === '' ? $whole : $whole.'.'.$frac;
    }
}
