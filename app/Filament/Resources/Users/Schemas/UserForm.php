<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('member_number')
                    ->numeric()
                    ->default(null),
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                TextInput::make('level')
                    ->required()
                    ->numeric()
                    ->default(1),
                TextInput::make('referral_code')
                    ->default(null),
                TextInput::make('joined_with_code')
                    ->default(null),
                TextInput::make('referred_by')
                    ->numeric()
                    ->default(null),
                Toggle::make('is_blocked')
                    ->required(),
                Toggle::make('withdrawals_disabled')
                    ->required(),
                DateTimePicker::make('withdrawals_locked_until'),
                TextInput::make('lending_user_status')
                    ->required()
                    ->default('ACTIVE'),
                DateTimePicker::make('lending_blocked_at'),
                TextInput::make('lending_blocked_by')
                    ->numeric()
                    ->default(null),
                Textarea::make('lending_block_reason')
                    ->default(null)
                    ->columnSpanFull(),
                DateTimePicker::make('id_activated_at'),
                DateTimePicker::make('bonza_rank_at'),
                DateTimePicker::make('bonza_direct_bonus_at'),
                DateTimePicker::make('placement_l1_done_at'),
                DateTimePicker::make('placement_l2_done_at'),
                DateTimePicker::make('participation_activated_at'),
                Toggle::make('compound_rewards_enabled')
                    ->required(),
                DateTimePicker::make('last_income_claim_at'),
                DateTimePicker::make('email_verified_at'),
                TextInput::make('password')
                    ->password()
                    ->required(),
                TextInput::make('wallet_address')
                    ->default(null),
                TextInput::make('balance_usd')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                Textarea::make('permissions')
                    ->default(null)
                    ->columnSpanFull(),
            ]);
    }
}
