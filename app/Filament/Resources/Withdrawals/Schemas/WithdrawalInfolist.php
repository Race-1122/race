<?php

namespace App\Filament\Resources\Withdrawals\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class WithdrawalInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('user.name')
                    ->numeric(),
                TextEntry::make('amount_usd')
                    ->numeric(),
                TextEntry::make('fee_usd')
                    ->numeric(),
                TextEntry::make('team_reward_usd')
                    ->numeric(),
                TextEntry::make('admin_fee_usd')
                    ->numeric(),
                TextEntry::make('net_usd')
                    ->numeric(),
                TextEntry::make('race_amount')
                    ->numeric(),
                TextEntry::make('race_price_usd')
                    ->numeric(),
                TextEntry::make('race_tx_hash'),
                TextEntry::make('admin_fee_tx_hash'),
                TextEntry::make('destination_address'),
                TextEntry::make('status'),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
