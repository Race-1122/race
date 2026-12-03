<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\RaceBuyDistributionProposal;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\RaceDistributionCalldata;
use Illuminate\Http\Request;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

/**
 * Admin prepares BUY USDT distribution proposals.
 * On-chain changes require Multisig 3-of-5 — website never writes config directly.
 */
class AdminBuyDistributionScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $controller = strtolower(trim((string) config('blockchain.contracts.swap_controller', '')));
        $multisig = strtolower(trim((string) config('blockchain.contracts.multisig', '')));

        return [
            'categories' => RaceDistributionCalldata::categories(),
            'default_bps' => RaceDistributionCalldata::defaultCycleBps(),
            'swap_controller' => $controller,
            'multisig_contract' => $multisig,
            'proposals' => RaceBuyDistributionProposal::query()->latest()->limit(25)->get(),
            'note' => 'Locked deposit cycle: Liquidity 55% · Treasury 20% · BTC/Crypto/Forex 10% · Personal 10% · Validators 5%. On-chain only after Multisig setDistributionConfig + enable. Default distributionEnabled=false.',
        ];
    }

    public function name(): ?string
    {
        return __('BUY USDT distribution settings');
    }

    public function description(): ?string
    {
        return __('Prepare Multisig calldata for RaceSwapController distribution. Blockchain is source of truth.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.buy-distribution-settings'),
        ];
    }

    public function saveProposal(Request $request): void
    {
        $bps = [];
        for ($i = 0; $i < 5; $i++) {
            $bps[] = (int) $request->input("bps.$i", 0);
        }
        $wallets = [];
        for ($i = 0; $i < 5; $i++) {
            $wallets[] = strtolower(trim((string) $request->input("wallets.$i", '')));
        }
        if ($wallets[0] === '') {
            $wallets[0] = '0x0000000000000000000000000000000000000000';
        }
        $enabled = $request->boolean('proposed_enabled');

        try {
            $callConfig = RaceDistributionCalldata::setDistributionConfig($bps, $wallets);
            $callEnable = RaceDistributionCalldata::setDistributionEnabled($enabled);
        } catch (\Throwable $e) {
            Toast::error($e->getMessage());

            return;
        }

        RaceBuyDistributionProposal::query()->create([
            'created_by' => optional($request->user())->id,
            'status' => 'draft',
            'proposed_enabled' => $enabled,
            'proposed_bps' => $bps,
            'proposed_wallets' => $wallets,
            'calldata_config' => $callConfig,
            'calldata_enable' => $callEnable,
            'notes' => (string) $request->input('notes', ''),
        ]);

        Toast::info(__('Proposal saved. Submit calldata via Multisig (target = SwapController). DB is not on-chain truth.'));
    }
}
