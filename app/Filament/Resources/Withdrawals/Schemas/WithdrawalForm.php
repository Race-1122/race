<?php

namespace App\Filament\Resources\Withdrawals\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class WithdrawalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->required(),
                TextInput::make('amount_usd')
                    ->required()
                    ->numeric(),
                TextInput::make('fee_usd')
                    ->required()
                    ->numeric(),
                TextInput::make('team_reward_usd')
                    ->numeric()
                    ->default(null),
                TextInput::make('admin_fee_usd')
                    ->numeric()
                    ->default(null),
                TextInput::make('net_usd')
                    ->required()
                    ->numeric(),
                TextInput::make('race_amount')
                    ->numeric()
                    ->default(null),
                TextInput::make('race_price_usd')
                    ->numeric()
                    ->default(null),
                TextInput::make('race_tx_hash')
                    ->default(null),
                TextInput::make('admin_fee_tx_hash')
                    ->default(null),
                TextInput::make('destination_address')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('completed'),
            ]);
    }
}
