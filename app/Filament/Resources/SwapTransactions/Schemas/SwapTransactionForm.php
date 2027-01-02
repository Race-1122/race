<?php

namespace App\Filament\Resources\SwapTransactions\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class SwapTransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->default(null),
                TextInput::make('member_number')
                    ->default(null),
                TextInput::make('wallet_address')
                    ->required(),
                TextInput::make('side')
                    ->required(),
                TextInput::make('route')
                    ->required()
                    ->default('internal'),
                TextInput::make('amount_in')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('amount_out')
                    ->numeric()
                    ->default(null),
                TextInput::make('fee_usdt')
                    ->numeric()
                    ->default(null),
                TextInput::make('price_usdt_per_race')
                    ->numeric()
                    ->default(null),
                TextInput::make('token_in')
                    ->default(null),
                TextInput::make('token_out')
                    ->default(null),
                TextInput::make('tx_hash')
                    ->required(),
                TextInput::make('block_number')
                    ->numeric()
                    ->default(null),
                TextInput::make('status')
                    ->required()
                    ->default('confirmed'),
                TextInput::make('source')
                    ->required()
                    ->default('client'),
                Textarea::make('meta')
                    ->default(null)
                    ->columnSpanFull(),
            ]);
    }
}
