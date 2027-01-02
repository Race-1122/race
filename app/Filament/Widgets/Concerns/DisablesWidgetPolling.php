<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Concerns;

/**
 * Filament StatsOverviewWidget defaults to wire:poll every 5s — causes CSRF/session churn on prod.
 */
trait DisablesWidgetPolling
{
    protected function getPollingInterval(): ?string
    {
        return null;
    }
}