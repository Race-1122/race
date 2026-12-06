<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Services\Blockchain\BscJsonRpcClient;
use Orchid\Screen\Action;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

/**
 * One admin page: all Multisig V3 wiring steps for new RaceCoin + Swap + IncomeModule.
 */
class AdminV3GoLiveMultisigScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $cfg = config('blockchain.contracts', []);
        $multisig = strtolower(trim((string) ($cfg['multisig'] ?? '')));
        if ($multisig === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $multisig)) {
            $multisig = '0xd656aba082159dc68e15f6dabc07a8184edc4a39';
        }

        $race = strtolower(trim((string) ($cfg['race_token'] ?? '')));
        $controller = strtolower(trim((string) ($cfg['swap_controller'] ?? '')));
        $internal = strtolower(trim((string) ($cfg['internal_swap'] ?? '')));
        $module = strtolower(trim((string) ($cfg['income_module'] ?? '')));
        $feeRecipient = strtolower(trim((string) (
            env('MAINNET_FEE_RECIPIENT')
            ?: env('ICO_ADMIN_WALLET')
            ?: '0x568b11c83a104c81c70cde58ccdbf4aa9c97b225'
        )));
        $poster = strtolower(trim((string) config('race_income_mint.minter_address', '')));

        return [
            'multisig' => $multisig,
            'race_token' => $race,
            'swap_controller' => $controller,
            'internal_swap' => $internal,
            'income_module' => $module,
            'poster' => $poster,
            'fee_recipient' => $feeRecipient,
            'steps' => $this->buildSteps($race, $controller, $internal, $module, $feeRecipient, $poster),
            'live' => $this->readLiveStatus($race, $controller, $internal, $module, $poster),
            'signers' => [
                '0xCc2B87f8E8AABc295e1119E186c3021bA6F32339',
                '0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24',
                '0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150',
                '0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA',
                '0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9',
            ],
            'chain_id' => 56,
            'mint_on_withdraw' => (bool) config('race_income_mint.enabled', false),
        ];
    }

    /**
     * @return list<array{id:string,title:string,target:string,calldata:string,hint:string}>
     */
    private function buildSteps(
        string $race,
        string $controller,
        string $internal,
        string $module,
        string $feeRecipient,
        string $poster,
    ): array {
        $pad = static fn (string $addr) => str_pad(substr(strtolower($addr), 2), 64, '0', STR_PAD_LEFT);
        $true = str_pad('1', 64, '0', STR_PAD_LEFT);
        $steps = [];

        if ($race !== '' && $module !== '') {
            $steps[] = [
                'id' => 'setIncomeModule',
                'title' => '1. RaceCoin.setIncomeModule',
                'target' => $race,
                'calldata' => '0xa58a6515'.$pad($module),
                'hint' => 'Withdraw → naya RACE mint',
            ];
        }
        if ($race !== '' && $controller !== '') {
            $steps[] = [
                'id' => 'setTradeGateway',
                'title' => '2. RaceCoin.setTradeGateway(Controller)',
                'target' => $race,
                'calldata' => '0xe338e1c8'.$pad($controller),
                'hint' => 'Official swap gateway',
            ];
            $steps[] = [
                'id' => 'setTradingController',
                'title' => '3. RaceCoin.setTradingController(Controller)',
                'target' => $race,
                'calldata' => '0x72a00c23'.$pad($controller),
                'hint' => 'Trading mode controller',
            ];
            $steps[] = [
                'id' => 'setFeeExemptController',
                'title' => '4. RaceCoin.setFeeExempt(Controller, true)',
                'target' => $race,
                'calldata' => '0x8ebfc796'.$pad($controller).$true,
                'hint' => 'No tax on controller hops',
            ];
        }
        if ($race !== '' && $internal !== '') {
            $steps[] = [
                'id' => 'setFeeExemptInternal',
                'title' => '5. RaceCoin.setFeeExempt(InternalSwap, true)',
                'target' => $race,
                'calldata' => '0x8ebfc796'.$pad($internal).$true,
                'hint' => 'No tax into vault',
            ];
            $steps[] = [
                'id' => 'setSellBurnMarket',
                'title' => '6. RaceCoin.setSellBurnMarket(InternalSwap, true)',
                'target' => $race,
                'calldata' => '0xf65fcdd3'.$pad($internal).$true,
                'hint' => 'Sell-burn on internal sell',
            ];
        }
        if ($internal !== '' && $controller !== '') {
            $steps[] = [
                'id' => 'setExecutor',
                'title' => '7. InternalSwap.setExecutor(Controller)',
                'target' => $internal,
                'calldata' => '0x1c3c0ea8'.$pad($controller),
                'hint' => 'Controller may swap on vault',
            ];
        }
        if ($internal !== '' && $feeRecipient !== '') {
            $steps[] = [
                'id' => 'setFeeRecipient',
                'title' => '8. InternalSwap.setFeeRecipient',
                'target' => $internal,
                'calldata' => '0xe74b981b'.$pad($feeRecipient),
                'hint' => 'SELL 2% fee wallet (same fee format)',
            ];
        }
        if ($module !== '' && preg_match('/^0x[a-f0-9]{40}$/', $poster)) {
            $steps[] = [
                'id' => 'setPoster',
                'title' => '9. IncomeModule.setPoster(backend, true)',
                'target' => $module,
                'calldata' => '0x33a170ff'.$pad($poster).$true,
                'hint' => 'Backend settleTo on withdraw',
            ];
        }

        return $steps;
    }

    /**
     * @return array<string, mixed>
     */
    private function readLiveStatus(
        string $race,
        string $controller,
        string $internal,
        string $module,
        string $poster,
    ): array {
        $out = [
            'rpc_ok' => false,
            'income_module_wired' => null,
            'trade_gateway' => null,
            'executor' => null,
            'is_poster' => null,
            'error' => null,
        ];

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $out['rpc_ok'] = true;

            if ($race !== '') {
                $mod = $rpc->call('eth_call', [['to' => $race, 'data' => '0x06ee3028'], 'latest']);
                if (is_string($mod) && strlen($mod) >= 66) {
                    $on = strtolower('0x'.substr($mod, -40));
                    $out['income_module_wired'] = $module !== '' && $on === $module;
                }
                $gw = $rpc->call('eth_call', [['to' => $race, 'data' => '0xe40d1dfb'], 'latest']);
                if (is_string($gw) && strlen($gw) >= 66) {
                    $out['trade_gateway'] = strtolower('0x'.substr($gw, -40));
                }
            }
            if ($internal !== '') {
                $ex = $rpc->call('eth_call', [['to' => $internal, 'data' => '0xc34c08e5'], 'latest']);
                if (is_string($ex) && strlen($ex) >= 66) {
                    $out['executor'] = strtolower('0x'.substr($ex, -40));
                }
            }
            if ($module !== '' && preg_match('/^0x[a-f0-9]{40}$/', $poster)) {
                $data = '0x1b25ba61'.str_pad(substr($poster, 2), 64, '0', STR_PAD_LEFT);
                $hex = $rpc->call('eth_call', [['to' => $module, 'data' => $data], 'latest']);
                if (is_string($hex) && str_starts_with($hex, '0x')) {
                    $trim = ltrim(substr($hex, 2), '0');
                    $out['is_poster'] = $trim !== '' && $trim !== '0';
                }
            }
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    public function name(): ?string
    {
        return __('V3 Go-Live Multisig');
    }

    public function description(): ?string
    {
        return __('One page — Multisig V3 wiring. Each step: Submit → Confirm (3 wallets) → Execute. The old token and balances are not touched.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.v3-golive-multisig'),
        ];
    }
}
