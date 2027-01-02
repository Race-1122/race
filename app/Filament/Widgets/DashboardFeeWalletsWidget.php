<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\Data\DataRaceFeeWalletsPage;
use App\Filament\Widgets\Concerns\DisablesWidgetPolling;
use App\Services\Blockchain\RaceFeeRecipientsReader;
use App\Services\Blockchain\SwapSellUsdtFeeBalanceReader;
use Filament\Widgets\Widget;

class DashboardFeeWalletsWidget extends Widget
{
    use DisablesWidgetPolling;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.dashboard-fee-wallets';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    protected function getViewData(): array
    {
        return [
            'sellUsdtFee' => app(SwapSellUsdtFeeBalanceReader::class)->read(),
            'raceTransferFee' => app(RaceFeeRecipientsReader::class)->read(),
            'detailUrl' => DataRaceFeeWalletsPage::getUrl(),
            'fetchedAt' => now()->timezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i:s T'),
        ];
    }
}