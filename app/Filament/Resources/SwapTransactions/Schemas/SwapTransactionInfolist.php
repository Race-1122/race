<?php

namespace App\Filament\Resources\SwapTransactions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class SwapTransactionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('user.name')
                    ->numeric(),
                TextEntry::make('member_number'),
                TextEntry::make('wallet_address'),
                TextEntry::make('side'),
                TextEntry::make('route'),
                TextEntry::make('amount_in')
                    ->numeric(),
                TextEntry::make('amount_out')
                    ->numeric(),
                TextEntry::make('fee_usdt')
                    ->numeric(),
                TextEntry::make('price_usdt_per_race')
                    ->numeric(),
                TextEntry::make('token_in'),
                TextEntry::make('token_out'),
                TextEntry::make('tx_hash'),
                TextEntry::make('block_number')
                    ->numeric(),
                TextEntry::make('status'),
                TextEntry::make('source'),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
