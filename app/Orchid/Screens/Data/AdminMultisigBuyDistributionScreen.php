<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Support\MultisigAdminContext;
use App\Support\RaceDistributionCalldata;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

/**
 * Easy Multisig flow: set BUY 55/45 wallets + Start / Pause distribution + Controller pause.
 */
class AdminMultisigBuyDistributionScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $ops = Session::get('multisig_buy_dist_ops', []);
        $draft = Session::get('multisig_buy_dist_draft', [
            'treasury' => '',
            'trading' => '',
            'expense' => '',
            'validator' => '',
        ]);
        $live = $this->readLive($ctx['swap_controller']);

        return array_merge($ctx, [
            'ops' => is_array($ops) ? $ops : [],
            'draft' => $draft,
            'live' => $live,
            'categories' => RaceDistributionCalldata::categories(),
            'default_bps' => RaceDistributionCalldata::defaultCycleBps(),
            'storage_prefix' => 'race.ms.buydist',
            'page_title' => __('BUY USDT split — 55% liquidity + 45% wallets'),
            'page_note' => __('4 wallets set karo → Prepare → Multisig 3/3 → phir Start. Pause se split band.'),
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — BUY 55/45 wallets');
    }

    public function description(): ?string
    {
        return __('User BUY pe 55% liquidity + 45% 4 wallets. Multisig se set / Start / Pause.');
    }

    public function commandBar(): iterable
    {
        return [
            Button::make(__('1) Prepare: set 4 wallets'))
                ->method('prepareWallets')
                ->class('btn btn-primary'),
            Button::make(__('2) Prepare: START split'))
                ->method('prepareStart')
                ->class('btn btn-success'),
            Button::make(__('Prepare: PAUSE split'))
                ->method('preparePause')
                ->class('btn btn-warning'),
            Button::make(__('Prepare: Swap START (unpause)'))
                ->method('prepareSwapStart')
                ->class('btn btn-outline-success'),
            Button::make(__('Prepare: Swap PAUSE'))
                ->method('prepareSwapPause')
                ->class('btn btn-outline-danger'),
            Button::make(__('Clear prepared'))
                ->method('clearPrepared')
                ->class('btn btn-outline-secondary'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.multisig-buy-distribution-status'),
            Layout::rows([
                Input::make('treasury')
                    ->title(__('Treasury wallet — 20%'))
                    ->placeholder('0x…')
                    ->value(Session::get('multisig_buy_dist_draft.treasury', '')),
                Input::make('trading')
                    ->title(__('BTC / Crypto / Forex wallet — 10%'))
                    ->placeholder('0x…')
                    ->value(Session::get('multisig_buy_dist_draft.trading', '')),
                Input::make('expense')
                    ->title(__('Personal expense wallet — 10%'))
                    ->placeholder('0x…')
                    ->value(Session::get('multisig_buy_dist_draft.expense', '')),
                Input::make('validator')
                    ->title(__('Validators wallet — 5%'))
                    ->placeholder('0x…')
                    ->value(Session::get('multisig_buy_dist_draft.validator', '')),
            ]),
            Layout::view('orchid.multisig-ops-page'),
        ];
    }

    public function prepareWallets(Request $request): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Toast::error('RACE_SWAP_CONTROLLER missing.');

            return;
        }

        $wallets = $this->collectWallets($request);
        if ($wallets === null) {
            return;
        }

        Session::put('multisig_buy_dist_draft', [
            'treasury' => $wallets[1],
            'trading' => $wallets[2],
            'expense' => $wallets[3],
            'validator' => $wallets[4],
        ]);

        try {
            $bps = RaceDistributionCalldata::defaultCycleBps();
            $calldata = RaceDistributionCalldata::setDistributionConfig($bps, $wallets);
        } catch (\Throwable $e) {
            Toast::error($e->getMessage());

            return;
        }

        $ops = [[
            'id' => 'set-dist-cfg-'.substr(md5(implode(',', $wallets)), 0, 8),
            'title' => 'setDistributionConfig — 55/20/10/10/5 + 4 wallets',
            'hint' => 'Liquidity bucket locked to InternalSwap (wallet[0]=0x0). Execute ke baad Start dabao.',
            'target' => $ctx['swap_controller'],
            'calldata' => $calldata,
            'value' => '0',
        ]];

        Session::put('multisig_buy_dist_ops', $ops);
        Toast::info('Wallets prepared. Neeche 1 Submit → 2 Confirm → 3 Execute. Phir START split.');
    }

    public function prepareStart(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Toast::error('RACE_SWAP_CONTROLLER missing.');

            return;
        }

        $ops = [[
            'id' => 'dist-start',
            'title' => 'START — setDistributionEnabled(true)',
            'hint' => 'Pehle wallets set + Execute ho chuke hone chahiye. Iske baad har BUY pe 55/45 split.',
            'target' => $ctx['swap_controller'],
            'calldata' => MultisigAdminContext::setDistributionEnabledCalldata(true),
            'value' => '0',
        ]];

        Session::put('multisig_buy_dist_ops', $ops);
        Toast::info('START prepared. Multisig 3/3 Execute.');
    }

    public function preparePause(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Toast::error('RACE_SWAP_CONTROLLER missing.');

            return;
        }

        $ops = [[
            'id' => 'dist-pause',
            'title' => 'PAUSE split — setDistributionEnabled(false)',
            'hint' => 'BUY phir 100% liquidity me jayega (split OFF). Wallets on-chain rehte hain.',
            'target' => $ctx['swap_controller'],
            'calldata' => MultisigAdminContext::setDistributionEnabledCalldata(false),
            'value' => '0',
        ]];

        Session::put('multisig_buy_dist_ops', $ops);
        Toast::info('PAUSE split prepared.');
    }

    public function prepareSwapStart(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Toast::error('RACE_SWAP_CONTROLLER missing.');

            return;
        }

        $ops = [[
            'id' => 'ctrl-unpause',
            'title' => 'Swap START — Controller.unpause()',
            'hint' => 'Controller unpause — users buy/sell again (agar InternalSwap bhi unpaused ho).',
            'target' => $ctx['swap_controller'],
            'calldata' => MultisigAdminContext::unpauseCalldata(),
            'value' => '0',
        ]];

        if ($ctx['internal_swap'] !== '') {
            $ops[] = [
                'id' => 'vault-unpause',
                'title' => 'InternalSwap.unpause()',
                'hint' => 'Vault bhi unpause — Internal BUY/SELL ke liye.',
                'target' => $ctx['internal_swap'],
                'calldata' => MultisigAdminContext::unpauseCalldata(),
                'value' => '0',
            ];
        }

        Session::put('multisig_buy_dist_ops', $ops);
        Toast::info('Swap START prepared (Controller ± InternalSwap unpause).');
    }

    public function prepareSwapPause(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Toast::error('RACE_SWAP_CONTROLLER missing.');

            return;
        }

        $ops = [[
            'id' => 'ctrl-pause',
            'title' => 'Swap PAUSE — Controller.pause()',
            'hint' => 'Controller pause — buy/sell band.',
            'target' => $ctx['swap_controller'],
            'calldata' => MultisigAdminContext::pauseCalldata(),
            'value' => '0',
        ]];

        Session::put('multisig_buy_dist_ops', $ops);
        Toast::info('Swap PAUSE prepared.');
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_buy_dist_ops');
        Toast::info('Cleared prepared ops.');
    }

    /**
     * @return list<string>|null
     */
    private function collectWallets(Request $request): ?array
    {
        $keys = ['treasury', 'trading', 'expense', 'validator'];
        $out = ['0x0000000000000000000000000000000000000000'];
        $seen = [];

        foreach ($keys as $key) {
            $w = strtolower(trim((string) $request->input($key, '')));
            if (! preg_match('/^0x[a-f0-9]{40}$/', $w) || $w === '0x0000000000000000000000000000000000000000') {
                Toast::error(ucfirst($key).' wallet invalid.');

                return null;
            }
            if (isset($seen[$w])) {
                Toast::error('Duplicate wallet — har category alag address.');

                return null;
            }
            $seen[$w] = true;
            $out[] = $w;
        }

        return $out;
    }

    /**
     * @return array{
     *   rpc_ok: bool,
     *   enabled: bool|null,
     *   paused: bool|null,
     *   bps: list<int>|null,
     *   wallets: list<string>|null,
     *   error: string|null
     * }
     */
    private function readLive(string $controller): array
    {
        $out = [
            'rpc_ok' => false,
            'enabled' => null,
            'paused' => null,
            'bps' => null,
            'wallets' => null,
            'error' => null,
        ];

        if ($controller === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $controller)) {
            $out['error'] = 'SwapController address missing';

            return $out;
        }

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $out['rpc_ok'] = true;

            $cfgHex = $rpc->call('eth_call', [['to' => $controller, 'data' => '0x45c09e6b'], 'latest']);
            $cfgHex = strtolower(preg_replace('/^0x/', '', (string) $cfgHex) ?? '');
            if (strlen($cfgHex) >= 64 * 11) {
                $out['enabled'] = (int) hexdec(substr($cfgHex, 0, 64)) === 1;
                $bps = [];
                $wallets = [];
                for ($i = 0; $i < 5; $i++) {
                    $bps[] = (int) hexdec(substr($cfgHex, 64 * (1 + $i), 64));
                }
                for ($i = 0; $i < 5; $i++) {
                    $wallets[] = '0x'.substr($cfgHex, 64 * (6 + $i) + 24, 40);
                }
                $out['bps'] = $bps;
                $out['wallets'] = $wallets;
            }

            $pausedHex = $rpc->call('eth_call', [['to' => $controller, 'data' => '0x5c975abb'], 'latest']);
            $pausedHex = strtolower(preg_replace('/^0x/', '', (string) $pausedHex) ?? '');
            if (strlen($pausedHex) >= 64) {
                $out['paused'] = (int) hexdec(substr($pausedHex, 0, 64)) === 1;
            }
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
        }

        return $out;
    }
}
