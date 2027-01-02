<?php

namespace App\Filament\Resources\SwapTransactions\Pages;

use App\Filament\Resources\SwapTransactions\SwapTransactionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSwapTransactions extends ListRecords
{
    protected static string $resource = SwapTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
