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
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

/**
 * Multisig wallet → personal wallet (RACE / USDT / BNB).
 */
class AdminMultisigWithdrawFundsScreen extends Screen
{
    use RequiresPlatformDataPermission;
    use ProvidesMultisigAdminContext;

    public function query(): iterable
    {
        $ctx = $this->multisigContext();
        $ops = Session::get('multisig_withdraw_ops', []);

        return array_merge($ctx, [
            'ops' => is_array($ops) ? $ops : [],
            'storage_prefix' => 'race.ms.withdraw',
            'page_title' => __('Withdraw funds to wallet'),
            'page_note' => __('Multisig ke andar jo RACE/USDT/BNB hai usko apne address pe bhejo. 3 signers approve.'),
            'back_route' => 'platform.data.multisig-hub',
        ]);
    }

    public function name(): ?string
    {
        return __('Multisig — Withdraw funds');
    }

    public function description(): ?string
    {
        return __('Apne wallet me RACE / USDT / BNB.');
    }

    public function commandBar(): iterable
    {
        return [
            Button::make(__('Prepare Multisig op'))
                ->method('prepare')
                ->class('btn btn-primary'),
            Button::make(__('Clear prepared'))
                ->method('clearPrepared')
                ->class('btn btn-outline-secondary'),
        ];
    }

    public function layout(): iterable
    {
        $ctx = $this->multisigContext();

        return [
            Layout::rows([
                Select::make('asset')
                    ->title(__('Asset'))
                    ->options([
                        'race' => 'RACE ('.$ctx['race_token'].')',
                        'usdt' => 'USDT ('.$ctx['usdt'].')',
                        'bnb' => 'BNB (native)',
                    ])
                    ->required(),
                Input::make('to')
                    ->title(__('To wallet'))
                    ->placeholder('0x…')
                    ->required(),
                Input::make('amount')
                    ->title(__('Amount (human, e.g. 100 or 0.5)'))
                    ->required(),
            ]),
            Layout::view('orchid.multisig-ops-page'),
        ];
    }

    public function prepare(Request $request): void
    {
        $ctx = $this->multisigContext();
        $asset = strtolower(trim((string) $request->input('asset', '')));
        $to = strtolower(trim((string) $request->input('to', '')));
        $amountHuman = trim((string) $request->input('amount', ''));

        if (! preg_match('/^0x[a-f0-9]{40}$/', $to)) {
            Toast::error('Invalid to wallet.');

            return;
        }
        if (! is_numeric($amountHuman) || (float) $amountHuman <= 0) {
            Toast::error('Invalid amount.');

            return;
        }

        $amountWei = $this->toWei18($amountHuman);
        $ops = [];

        if ($asset === 'bnb') {
            $ops[] = [
                'id' => 'bnb-'.substr($to, 2, 8).'-'.substr($amountWei, -6),
                'title' => 'Send '.$amountHuman.' BNB → '.$to,
                'hint' => 'Multisig native BNB transfer',
                'target' => $to,
                'calldata' => '0x',
                'value' => $amountWei,
            ];
        } elseif ($asset === 'race') {
            if ($ctx['race_token'] === '') {
                Toast::error('RACE_TOKEN_CONTRACT missing.');

                return;
            }
            $ops[] = [
                'id' => 'race-'.substr($to, 2, 8).'-'.substr($amountWei, -6),
                'title' => 'transfer '.$amountHuman.' RACE → '.$to,
                'hint' => 'Multisig calls RaceCoin.transfer',
                'target' => $ctx['race_token'],
                'calldata' => MultisigAdminContext::transferCalldata($to, $amountWei),
                'value' => '0',
            ];
        } elseif ($asset === 'usdt') {
            $ops[] = [
                'id' => 'usdt-'.substr($to, 2, 8).'-'.substr($amountWei, -6),
                'title' => 'transfer '.$amountHuman.' USDT → '.$to,
                'hint' => 'Multisig calls USDT.transfer',
                'target' => $ctx['usdt'],
                'calldata' => MultisigAdminContext::transferCalldata($to, $amountWei),
                'value' => '0',
            ];
        } else {
            Toast::error('Pick asset.');

            return;
        }

        Session::put('multisig_withdraw_ops', $ops);
        Toast::info('Prepared. Neeche Submit → Confirm → Execute.');
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_withdraw_ops');
        Toast::info('Cleared.');
    }

    private function toWei18(string $human): string
    {
        $human = trim($human);
        if (! preg_match('/^\d+(\.\d+)?$/', $human)) {
            return '0';
        }
        [$w, $f] = array_pad(explode('.', $human, 2), 2, '0');
        $f = str_pad(substr($f, 0, 18), 18, '0');
        $combined = ltrim($w.$f, '0');

        return $combined === '' ? '0' : $combined;
    }
}
