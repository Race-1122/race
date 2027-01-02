<?php

namespace App\Filament\Resources\SwapTransactions\Pages;

use App\Filament\Resources\SwapTransactions\SwapTransactionResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSwapTransaction extends ViewRecord
{
    protected static string $resource = SwapTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
