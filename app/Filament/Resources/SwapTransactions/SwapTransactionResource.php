<?php

namespace App\Filament\Resources\SwapTransactions;

use App\Filament\Concerns\AdminNavAccess;
use App\Filament\Resources\SwapTransactions\Pages\CreateSwapTransaction;
use App\Filament\Resources\SwapTransactions\Pages\EditSwapTransaction;
use App\Filament\Resources\SwapTransactions\Pages\ListSwapTransactions;
use App\Filament\Resources\SwapTransactions\Pages\ViewSwapTransaction;
use App\Filament\Resources\SwapTransactions\Schemas\SwapTransactionForm;
use App\Filament\Resources\SwapTransactions\Schemas\SwapTransactionInfolist;
use App\Filament\Resources\SwapTransactions\Tables\SwapTransactionsTable;
use App\Models\SwapTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SwapTransactionResource extends Resource
{
    use AdminNavAccess;

    protected static ?string $model = SwapTransaction::class;

    protected static ?string $navigationLabel = 'Swap';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    public static function form(Schema $schema): Schema
    {
        return SwapTransactionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SwapTransactionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SwapTransactionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSwapTransactions::route('/'),
            'create' => CreateSwapTransaction::route('/create'),
            'view' => ViewSwapTransaction::route('/{record}'),
            'edit' => EditSwapTransaction::route('/{record}/edit'),
        ];
    }
}
