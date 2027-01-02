<?php

namespace App\Filament\Resources\RaceCoinSwaps\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class RaceCoinSwapForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->required(),
                TextInput::make('swap_type')
                    ->required(),
                TextInput::make('usdt_amount')
                    ->numeric()
                    ->default(null),
                TextInput::make('coins_amount')
                    ->required()
                    ->numeric(),
                TextInput::make('balance_after_coins')
                    ->required()
                    ->numeric(),
                TextInput::make('tx_hash')
                    ->default(null),
                Textarea::make('meta')
                    ->default(null)
                    ->columnSpanFull(),
            ]);
    }
}
