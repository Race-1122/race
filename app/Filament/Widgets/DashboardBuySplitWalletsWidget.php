<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\Multisig\MultisigBuyDistributionPage;
use App\Filament\Widgets\Concerns\DisablesWidgetPolling;
use App\Services\Admin\SwapFeeCollectedTotals;
use App\Services\Blockchain\BuyDistributionBalanceReader;
use App\Services\Blockchain\SwapSellUsdtFeeBalanceReader;
use Filament\Widgets\Widget;

class DashboardBuySplitWalletsWidget extends Widget
{
    use DisablesWidgetPolling;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.dashboard-buy-split-wallets';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    protected function getViewData(): array
    {
        $split = app(BuyDistributionBalanceReader::class)->read();
        $swapFees = app(SwapSellUsdtFeeBalanceReader::class)->read();

        return [
            'buySplit' => $split,
            'swapFees' => $swapFees,
            'feeCollected' => app(SwapFeeCollectedTotals::class)->read(),
            'configUrl' => MultisigBuyDistributionPage::getUrl(),
            'fetchedAt' => now()->timezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i:s T'),
        ];
    }
}