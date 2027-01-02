<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Services\Blockchain\ContractWatchService;
class DataContractWatchPage extends DataBridgePage
{
    protected static ?string $slug = 'contracts-watch';

    protected function orchidView(): string
    {
        return 'orchid.contract-watch';
    }

protected function pageData(): array
    {
        return app(ContractWatchService::class)->snapshot();
    }
}
