<?php

declare(strict_types=1);

namespace App\Filament\Pages\Multisig;

use App\Filament\Pages\Liquidity\LiquidityToolPage;
use App\Support\MultisigAdminContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Filament\Notifications\Notification;
/**
 * InternalSwap Multisig withdrawLiquidity (3-of-5).
 * Note: addLiquidity is deploy-admin only — not Multisig.
 */
class MultisigLiquidityPage extends LiquidityToolPage
{
    public function mount(): void
    {
        $this->redirect(AddLiquidityPage::getUrl().'#lp-withdraw');
    }

    public string $to = '';

    public string $purpose = '';

    public string $race_amount = '0';

    public string $usdt_amount = '0';

    protected static ?string $slug = 'multisig-liquidity';

    protected function orchidView(): string
    {
        return 'filament.partials.multisig-liquidity-withdraw';
    }

protected function pageData(): array
    {
        $ctx = $this->multisigContext();
        $ops = Session::get('multisig_liquidity_ops', []);

        return array_merge($ctx, [
            'ops' => is_array($ops) ? $ops : [],
            'storage_prefix' => 'race.ms.liq',
            'page_title' => __('Liquidity withdraw'),
            'page_note' => __('Withdraw RACE/USDT from InternalSwap (Multisig only). addLiquidity is done from the deploy-admin wallet — not here.'),
        ]);
    }

    public function prepare(Request $request): void
    {
        $ctx = $this->multisigContext();
        if ($ctx['internal_swap'] === '') {
            Notification::make()->title('RACE_INTERNAL_SWAP missing.')->send();

            return;
        }

        $to = strtolower(trim((string) ($request->input('to') ?: $this->to)));
        $purpose = trim((string) ($request->input('purpose') ?: $this->purpose));
        $raceHuman = trim((string) ($request->input('race_amount') ?: $this->race_amount));
        $usdtHuman = trim((string) ($request->input('usdt_amount') ?: $this->usdt_amount));

        if (! preg_match('/^0x[a-f0-9]{40}$/', $to)) {
            Notification::make()->title('Invalid to wallet.')->send();

            return;
        }
        if ($purpose === '') {
            Notification::make()->title('Purpose required.')->send();

            return;
        }

        $raceWei = $this->toWei18($raceHuman);
        $usdtWei = $this->toWei18($usdtHuman);
        if ($raceWei === '0' && $usdtWei === '0') {
            Notification::make()->title('At least one side > 0.')->send();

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
        Notification::make()->title('Prepared. Submit → Confirm → Execute below.')->send();
    }

    public function clearPrepared(): void
    {
        Session::forget('multisig_liquidity_ops');
        Notification::make()->title('Cleared.')->send();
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
