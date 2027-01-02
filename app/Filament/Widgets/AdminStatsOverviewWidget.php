<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\DisablesWidgetPolling;
use Filament\Widgets\StatsOverviewWidget;

abstract class AdminStatsOverviewWidget extends StatsOverviewWidget
{
    use DisablesWidgetPolling;
}