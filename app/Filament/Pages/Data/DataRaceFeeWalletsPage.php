<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Services\Blockchain\RaceFeeRecipientsReader;
/**
 * Read-only: the 4 wallets that receive the RACE 4% transfer fee, with live balances.
 * Balances are read from the chain on every page open (and auto-refresh while the page stays open).
 */
class DataRaceFeeWalletsPage extends DataBridgePage
{
    protected static ?string $slug = 'race-fee-wallets';

    protected function orchidView(): string
    {
        return 'orchid.race-fee-wallets';
    }

protected function pageData(): array
    {
        return [
            'fee' => app(RaceFeeRecipientsReader::class)->read(),
        ];
    }
}
