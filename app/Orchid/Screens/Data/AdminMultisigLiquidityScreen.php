<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Orchid\Concerns\ProvidesMultisigAdminContext;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\MultisigAdminContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

/**
 * InternalSwap Multisig withdrawLiquidity (3-of-5).
 * Note: addLiquidity is deploy-admin only — not Multisig.
 */
class AdminMultisigLiquidityScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $ops = Session::get('multisig_liquidity_ops', []);

        return array_merge($ctx, [
            'ops' => is_array($ops) ? $ops : [],
            'storage_prefix' => 'race.ms.liq',
            'page_title' => __('Liquidity withdraw'),
            'page_note' => __('Withdraw RACE/USDT from InternalSwap (Multisig only). addLiquidity is done from the deploy-admin wallet — not here.'),
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Liquidity');
    }

    public function description(): ?string
    {
        return __('Vault withdrawLiquidity via Multisig.');
    }

    public function commandBar(): iterable
    {
        return [
            Button::make(__('Prepare withdrawLiquidity'))
                ->method('prepare')
                ->class('btn btn-primary'),
            Button::make(__('Clear prepared'))
                ->method('clearPrepared')
                ->class('btn btn-outline-secondary'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::rows([
                Input::make('race_amount')
                    ->title(__('RACE amount (human) — 0 = skip side'))
                    ->value('0'),
                Input::make('usdt_amount')
                    ->title(__('USDT amount (human) — 0 = skip side'))
                    ->value('0'),
                Input::make('to')
                    ->title(__('To wallet'))
                    ->placeholder('0x…')
                    ->required(),
                Input::make('purpose')
                    ->title(__('Purpose (required on-chain)'))
                    ->value('ops-withdraw')
                    ->required(),
            ]),
            Layout::view('orchid.multisig-ops-page'),
        ];
    }

    public function prepare(Request $request): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['internal_swap'] === '') {
            Toast::error('RACE_INTERNAL_SWAP missing.');

            return;
        }

        $to = strtolower(trim((string) $request->input('to', '')));
        $purpose = trim((string) $request->input('purpose', ''));
        $raceHuman = trim((string) $request->input('race_amount', '0'));
        $usdtHuman = trim((string) $request->input('usdt_amount', '0'));

        if (! preg_match('/^0x[a-f0-9]{40}$/', $to)) {
            Toast::error('Invalid to wallet.');

            return;
        }
        if ($purpose === '') {
            Toast::error('Purpose required.');

            return;
        }

        $raceWei = $this->toWei18($raceHuman);
        $usdtWei = $this->toWei18($usdtHuman);
        if ($raceWei === '0' && $usdtWei === '0') {
            Toast::error('At least one side > 0.');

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
        Toast::info('Prepared. Submit → Confirm → Execute below.');
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_liquidity_ops');
        Toast::info('Cleared.');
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

    /** ABI encode withdrawLiquidity(uint256,uint256,address,string) */
    private function encodeWithdrawLiquidity(string $raceWei, string $usdtWei, string $to, string $purpose): string
    {
        $selector = '6848c849';
        $head = MultisigAdminContext::padUint($raceWei)
            .MultisigAdminContext::padUint($usdtWei)
            .MultisigAdminContext::padAddress($to)
            .MultisigAdminContext::padUint(128); // offset to string = 4*32

        $bytes = bin2hex($purpose);
        $len = intdiv(strlen($bytes), 2);
        $pad = (32 - ($len % 32)) % 32;
        $tail = MultisigAdminContext::padUint((string) $len).$bytes.str_repeat('00', $pad);

        return '0x'.$selector.$head.$tail;
    }
}
