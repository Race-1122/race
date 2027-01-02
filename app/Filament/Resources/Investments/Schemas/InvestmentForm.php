<?php

namespace App\Filament\Resources\Investments\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class InvestmentForm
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
                TextInput::make('duration_days')
                    ->numeric()
                    ->default(null),
                TextInput::make('roi_percent_monthly')
                    ->required()
                    ->numeric(),
                TextInput::make('roi_percent_daily')
                    ->numeric()
                    ->default(null),
                TextInput::make('total_roi_paid_usd')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('accrued_reward_usd')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('roi_payouts_done')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('cap_multiplier')
                    ->required()
                    ->numeric()
                    ->default(3.0),
                TextInput::make('status')
                    ->required()
                    ->default('active'),
                DateTimePicker::make('next_roi_at'),
                DateTimePicker::make('holding_completed_at'),
                TextInput::make('rollover_count')
                    ->required()
                    ->numeric()
                    ->default(0),
            ]);
    }
}
