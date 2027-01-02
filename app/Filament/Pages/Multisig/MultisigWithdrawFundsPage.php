<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Support\MultisigAdminContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Select;
use Filament\Notifications\Notification;
/**
 * Multisig wallet → personal wallet (RACE / USDT / BNB).
 */
class MultisigWithdrawFundsPage extends MultisigToolPage
{
    protected static ?string $slug = 'multisig-withdraw-funds';

    protected function orchidView(): string
    {
        return 'filament.partials.multisig-withdraw-funds';
    }

protected function pageData(): array
    {
        $ctx = $this->multisigContext();
        $ops = Session::get('multisig_withdraw_ops', []);

        return array_merge($ctx, [
            'ops' => is_array($ops) ? $ops : [],
            'storage_prefix' => 'race.ms.withdraw',
            'page_title' => __('Withdraw funds to wallet'),
            'page_note' => __('Multisig ke andar jo RACE/USDT/BNB hai usko apne address pe bhejo. 3 signers approve.'),
            'back_url' => \App\Filament\Pages\MultisigControlCenter::getUrl(),
        ]);
    }

    public function prepare(Request $request): void
    {
        $ctx = $this->multisigContext();
        $asset = strtolower(trim((string) $request->input('asset', '')));
        $to = strtolower(trim((string) $request->input('to', '')));
        $amountHuman = trim((string) $request->input('amount', ''));

        if (! preg_match('/^0x[a-f0-9]{40}$/', $to)) {
            Notification::make()->title('Invalid to wallet.')->send();

            return;
        }
        if (! is_numeric($amountHuman) || (float) $amountHuman <= 0) {
            Notification::make()->title('Invalid amount.')->send();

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
                Notification::make()->title('RACE_TOKEN_CONTRACT missing.')->send();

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
            Notification::make()->title('Pick asset.')->send();

            return;
        }

        Session::put('multisig_withdraw_ops', $ops);
        Notification::make()->title('Prepared. Submit → Confirm → Execute below.')->send();
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_withdraw_ops');
        Notification::make()->title('Cleared.')->send();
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
