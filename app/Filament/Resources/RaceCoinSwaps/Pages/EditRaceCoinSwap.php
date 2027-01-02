<?php

namespace App\Filament\Resources\RaceCoinSwaps\Pages;

use App\Filament\Resources\RaceCoinSwaps\RaceCoinSwapResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRaceCoinSwap extends EditRecord
{
    protected static string $resource = RaceCoinSwapResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
