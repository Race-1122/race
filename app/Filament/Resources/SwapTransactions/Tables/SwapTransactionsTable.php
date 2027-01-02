<?php

namespace App\Filament\Resources\SwapTransactions\Tables;

use App\Filament\Tables\Filters\BeforeTodayFilter;
use App\Filament\Tables\Filters\TodayOnlyFilter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SwapTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('member_number')
                    ->searchable(),
                TextColumn::make('wallet_address')
                    ->searchable(),
                TextColumn::make('side')
                    ->searchable(),
                TextColumn::make('route')
                    ->searchable(),
                TextColumn::make('amount_in')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('amount_out')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fee_usdt')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('price_usdt_per_race')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('token_in')
                    ->searchable(),
                TextColumn::make('token_out')
                    ->searchable(),
                TextColumn::make('tx_hash')
                    ->searchable(),
                TextColumn::make('block_number')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('source')
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                TodayOnlyFilter::make(),
                BeforeTodayFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
