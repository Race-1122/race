<?php

namespace App\Filament\Resources\RaceCoinSwaps;

use App\Filament\Resources\RaceCoinSwaps\Pages\CreateRaceCoinSwap;
use App\Filament\Resources\RaceCoinSwaps\Pages\EditRaceCoinSwap;
use App\Filament\Resources\RaceCoinSwaps\Pages\ListRaceCoinSwaps;
use App\Filament\Resources\RaceCoinSwaps\Schemas\RaceCoinSwapForm;
use App\Filament\Resources\RaceCoinSwaps\Tables\RaceCoinSwapsTable;
use App\Models\RaceCoinSwap;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RaceCoinSwapResource extends Resource
{
    protected static ?string $model = RaceCoinSwap::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return RaceCoinSwapForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RaceCoinSwapsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRaceCoinSwaps::route('/'),
            'create' => CreateRaceCoinSwap::route('/create'),
            'edit' => EditRaceCoinSwap::route('/{record}/edit'),
        ];
    }
}
