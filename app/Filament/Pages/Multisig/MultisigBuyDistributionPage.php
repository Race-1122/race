<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Services\Blockchain\BscJsonRpcClient;
use App\Support\MultisigAdminContext;
use App\Support\RaceDistributionCalldata;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Filament\Notifications\Notification;
/**
 * Easy Multisig flow: set BUY 55/45 wallets + Start / Pause distribution + Controller pause.
 */
class MultisigBuyDistributionPage extends MultisigToolPage
{
    public string $treasury = '';

    public string $trading = '';

    public string $expense = '';

    public string $validator = '';

    protected static ?string $slug = 'multisig-buy-distribution';

    public function mount(): void
    {
        $draft = Session::get('multisig_buy_dist_draft', []);
        if (! is_array($draft)) {
            return;
        }
        $this->treasury = (string) ($draft['treasury'] ?? '');
        $this->trading = (string) ($draft['trading'] ?? '');
        $this->expense = (string) ($draft['expense'] ?? '');
        $this->validator = (string) ($draft['validator'] ?? '');
    }

    protected function orchidView(): string
    {
        return 'orchid.multisig-buy-distribution-form';
    }

protected function pageData(): array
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
            'page_note' => __('Set 4 wallets → Prepare → Multisig 3/3 → then Start. Pause stops the split.'),
            'back_url' => \App\Filament\Pages\MultisigControlCenter::getUrl(),
        ]);
    }

    public function prepareWallets(Request $request): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Notification::make()->title('RACE_SWAP_CONTROLLER missing.')->send();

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
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $ops = [[
            'id' => 'set-dist-cfg-'.substr(md5(implode(',', $wallets)), 0, 8),
            'title' => 'setDistributionConfig — 55/20/10/10/5 + 4 wallets',
            'hint' => 'Liquidity bucket locked to InternalSwap (wallet[0]=0x0). Press Start after Execute.',
            'target' => $ctx['swap_controller'],
            'calldata' => $calldata,
            'value' => '0',
        ]];

        Session::put('multisig_buy_dist_ops', $ops);
        Notification::make()->title('Wallets prepared. 1 Submit → 2 Confirm → 3 Execute below. Then START the split.')->send();
    }

    public function prepareStart(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Notification::make()->title('RACE_SWAP_CONTROLLER missing.')->send();

            return;
        }

        $ops = [[
            'id' => 'dist-start',
            'title' => 'START — setDistributionEnabled(true)',
            'hint' => 'Wallets must be set and Execute must be finished first. After that, every BUY uses the 55/45 split.',
            'target' => $ctx['swap_controller'],
            'calldata' => MultisigAdminContext::setDistributionEnabledCalldata(true),
            'value' => '0',
        ]];

        Session::put('multisig_buy_dist_ops', $ops);
        Notification::make()->title('START prepared. Multisig 3/3 Execute.')->send();
    }

    public function preparePause(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Notification::make()->title('RACE_SWAP_CONTROLLER missing.')->send();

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
        Notification::make()->title('PAUSE split prepared.')->send();
    }

    public function prepareSwapStart(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Notification::make()->title('RACE_SWAP_CONTROLLER missing.')->send();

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
        Notification::make()->title('Swap START prepared (Controller ± InternalSwap unpause).')->send();
    }

    public function prepareSwapPause(): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['swap_controller'] === '') {
            Notification::make()->title('RACE_SWAP_CONTROLLER missing.')->send();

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
        Notification::make()->title('Swap PAUSE prepared.')->send();
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_buy_dist_ops');
        Notification::make()->title('Cleared prepared ops.')->send();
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
            $w = strtolower(trim((string) ($request->input($key) ?: $this->{$key} ?? '')));
            if (! preg_match('/^0x[a-f0-9]{40}$/', $w) || $w === '0x0000000000000000000000000000000000000000') {
                Notification::make()->title(ucfirst($key).' wallet invalid.')->danger()->send();

                return null;
            }
            if (isset($seen[$w])) {
                Notification::make()->title('Duplicate wallet — each category needs a different address.')->send();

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
