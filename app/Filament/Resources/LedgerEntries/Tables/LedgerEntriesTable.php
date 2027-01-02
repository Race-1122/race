<?php

namespace App\Filament\Resources\LedgerEntries\Tables;

use App\Filament\Tables\Filters\BeforeTodayFilter;
use App\Filament\Tables\Filters\TodayOnlyFilter;
use App\Models\LedgerEntry;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LedgerEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('entry_type')
                    ->searchable(),
                TextColumn::make('amount_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('balance_after_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('reference_type')
                    ->searchable(),
                TextColumn::make('reference_id')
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
                SelectFilter::make('entry_type')
                    ->label(__('Entry type'))
                    ->options([
                        LedgerEntry::TYPE_WALLET_DEPOSIT => __('Wallet deposit'),
                        LedgerEntry::TYPE_WALLET_WITHDRAWAL => __('Wallet withdrawal'),
                        LedgerEntry::TYPE_INVESTMENT_DEBIT => __('Investment debit'),
                        LedgerEntry::TYPE_COMMUNITY_REFERRAL => __('Community referral'),
                        LedgerEntry::TYPE_ROI_ACCRUAL => __('ROI accrual'),
                        LedgerEntry::TYPE_INCOME_CLAIM => __('Income claim'),
                    ]),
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
