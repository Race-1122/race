<?php

namespace App\Filament\Resources\RaceCoinSwaps\Pages;

use App\Filament\Resources\RaceCoinSwaps\RaceCoinSwapResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRaceCoinSwaps extends ListRecords
{
    protected static string $resource = RaceCoinSwapResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
