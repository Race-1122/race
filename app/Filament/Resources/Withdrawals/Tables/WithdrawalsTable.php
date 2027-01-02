<?php

namespace App\Filament\Resources\Withdrawals\Tables;

use App\Filament\Tables\Filters\BeforeTodayFilter;
use App\Filament\Tables\Filters\TodayOnlyFilter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WithdrawalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('amount_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fee_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('team_reward_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('admin_fee_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('net_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('race_amount')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('race_price_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('race_tx_hash')
                    ->searchable(),
                TextColumn::make('admin_fee_tx_hash')
                    ->searchable(),
                TextColumn::make('destination_address')
                    ->searchable(),
                TextColumn::make('status')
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
