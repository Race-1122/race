<?php

namespace App\Filament\Resources\SwapTransactions\Pages;

use App\Filament\Resources\SwapTransactions\SwapTransactionResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSwapTransaction extends EditRecord
{
    protected static string $resource = SwapTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
