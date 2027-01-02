<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Tables\Filters\BeforeTodayFilter;
use App\Filament\Tables\Filters\TodayOnlyFilter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member_number')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable(),
                TextColumn::make('level')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('referral_code')
                    ->searchable(),
                TextColumn::make('joined_with_code')
                    ->searchable(),
                TextColumn::make('referred_by')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('is_blocked')
                    ->boolean(),
                IconColumn::make('withdrawals_disabled')
                    ->boolean(),
                TextColumn::make('withdrawals_locked_until')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('lending_user_status')
                    ->searchable(),
                TextColumn::make('lending_blocked_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('lending_blocked_by')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('id_activated_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('bonza_rank_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('bonza_direct_bonus_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('placement_l1_done_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('placement_l2_done_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('participation_activated_at')
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('compound_rewards_enabled')
                    ->boolean(),
                TextColumn::make('last_income_claim_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('email_verified_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('wallet_address')
                    ->searchable(),
                TextColumn::make('balance_usd')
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
