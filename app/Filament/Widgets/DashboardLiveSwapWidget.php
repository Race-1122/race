<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\Multisig\AddLiquidityPage;
use App\Filament\Pages\Multisig\MultisigSetPricePage;
use App\Services\Blockchain\RaceInternalSwapPriceService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardLiveSwapWidget extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected ?string $heading = 'Live Internal Swap (on-chain)';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $snap = app(RaceInternalSwapPriceService::class)->reservesSnapshot();
        $race = $snap['reserve_race'] ?? '—';
        $usdt = $snap['reserve_usdt'] ?? '—';
        $price = $snap['price_usd'] ?? null;
        $ok = (bool) ($snap['ok'] ?? false);
        $contract = $snap['internal_swap'] ?? '';

        $priceLabel = $price !== null && (float) $price > 0
            ? '$'.number_format((float) $price, 6)
            : '—';

        return [
            Stat::make(__('USDT in pool'), $ok ? ('$'.($usdt ?? '0')) : '—')
                ->description($contract !== '' ? substr($contract, 0, 10).'…' : __('RPC'))
                ->descriptionIcon(Heroicon::OutlinedCurrencyDollar)
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(AddLiquidityPage::getUrl()),
            Stat::make(__('RACE in pool'), $ok ? (string) $race : '—')
                ->description(__('InternalSwap reserves'))
                ->descriptionIcon(Heroicon::OutlinedCube)
                ->icon(Heroicon::OutlinedRectangleStack),
            Stat::make(__('Price (USDT/RACE)'), $priceLabel)
                ->description($ok ? __('Live contract') : ($snap['error'] ?? __('Unavailable')))
                ->descriptionIcon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->icon(Heroicon::OutlinedChartBar)
                ->url(MultisigSetPricePage::getUrl()),
        ];
    }
}