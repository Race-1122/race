<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Models\BlockchainParticipation;
use App\Support\AdminContractAddressBook;
use App\Support\AdminHubStats;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Url;

class StakesOverview extends Page implements HasTable
{
    use AdminNavAccess;
    use InteractsWithTable;

    protected string $view = 'filament.pages.stakes-overview';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Stakes Overview';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 15;

    #[Url]
    public string $scope = 'all';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Schema::hasTable('blockchain_participations')
                    ? BlockchainParticipation::query()->with('user:id,name,email,member_number')
                    : BlockchainParticipation::query()->whereRaw('0 = 1'),
            )
            ->modifyQueryUsing(function ($query): void {
                [, $start] = AdminHubStats::appDayWindow();
                if ($this->scope === 'today') {
                    $query->where('synced_at', '>=', $start);
                } elseif ($this->scope === 'before_today') {
                    $query->where('synced_at', '<', $start);
                }

                $search = trim($this->search);
                if ($search !== '') {
                    $query->where(function ($inner) use ($search): void {
                        $like = '%'.$search.'%';
                        $inner->where('wallet_address', 'like', $like)
                            ->orWhere('tx_hash', 'like', $like)
                            ->orWhere('contract_address', 'like', $like);
                    });
                }
            })
            ->columns([
                TextColumn::make('id')
                    ->label(__('ID'))
                    ->sortable(),
                TextColumn::make('user.member_number')
                    ->label(__('Member'))
                    ->placeholder('#')
                    ->formatStateUsing(fn ($state, BlockchainParticipation $record) => $state
                        ? '#'.$state
                        : '#'.$record->user_id),
                TextColumn::make('wallet_address')
                    ->label(__('Wallet'))
                    ->fontFamily('mono')
                    ->limit(18)
                    ->copyable()
                    ->searchable(),
                TextColumn::make('principal_usdt')
                    ->label(__('Principal'))
                    ->money('USD')
                    ->sortable(),
                TextColumn::make('contract_address')
                    ->label(__('Contract'))
                    ->fontFamily('mono')
                    ->limit(14)
                    ->toggleable(),
                TextColumn::make('tx_hash')
                    ->label(__('Tx'))
                    ->fontFamily('mono')
                    ->limit(14)
                    ->copyable()
                    ->toggleable(),
                TextColumn::make('synced_at')
                    ->label(__('Synced'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->paginated([25, 50, 100])
            ->striped()
            ->poll(null);
    }

    #[Url]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetTable();
    }

    public function setScope(string $scope): void
    {
        if (! in_array($scope, ['today', 'before_today', 'all'], true)) {
            return;
        }
        $this->scope = $scope;
        $this->resetTable();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        [, $start, , $dayLabel] = AdminHubStats::appDayWindow();

        return [
            'day_label' => $dayLabel,
            'stakes_today' => AdminHubStats::stakeParticipationTotals($start),
            'stakes_before' => AdminHubStats::stakeParticipationTotals(null, $start),
            'stakes_all' => AdminHubStats::stakeParticipationTotals(),
            'contracts' => AdminContractAddressBook::stakeRelated(),
            'scope' => $this->scope,
        ];
    }
}