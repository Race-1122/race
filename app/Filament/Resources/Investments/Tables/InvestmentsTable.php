<?php

namespace App\Filament\Resources\Investments\Tables;

use App\Filament\Tables\Filters\BeforeTodayFilter;
use App\Filament\Tables\Filters\TodayOnlyFilter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class InvestmentsTable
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
                TextColumn::make('duration_days')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('roi_percent_monthly')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('roi_percent_daily')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('total_roi_paid_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('accrued_reward_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('roi_payouts_done')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cap_multiplier')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('next_roi_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('holding_completed_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('rollover_count')
                    ->numeric()
                    ->sortable(),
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
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
