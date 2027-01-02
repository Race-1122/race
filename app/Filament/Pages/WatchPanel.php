<?php

namespace App\Filament\Pages;

use App\Models\BlockchainEngineStake;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WatchPanel extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.watch-panel';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static ?string $navigationLabel = 'Watch Panel';

    protected static ?int $navigationSort = 99;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.watch') || $user->hasAccess('platform.data'));
    }

    public function table(Table $table): Table
    {
        $rows = $this->ledgerTodayRows();

        return $table
            ->records(fn (): Collection => $rows)
            ->columns([
                TextColumn::make('entry_type')
                    ->label(__('Type'))
                    ->fontFamily('mono'),
                TextColumn::make('c')
                    ->label(__('Count'))
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('s')
                    ->label(__('Sum USD'))
                    ->money('USD')
                    ->alignEnd(),
            ])
            ->paginated(false)
            ->striped();
    }

    /**
     * @return Collection<int, object>
     */
    private function ledgerTodayRows(): Collection
    {
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $todayStart = now()->timezone($tz)->startOfDay()->utc();

        $incomeTypes = [
            LedgerEntry::TYPE_COMMUNITY_REFERRAL,
            LedgerEntry::TYPE_ROI_ACCRUAL,
            LedgerEntry::TYPE_AFFILIATE_NETWORK_ROI,
            LedgerEntry::TYPE_COMMUNITY_LEADERSHIP,
            LedgerEntry::TYPE_COMMUNITY_TEAM_REWARD,
            LedgerEntry::TYPE_INCOME_CLAIM,
        ];

        if (! Schema::hasTable('ledger_entries')) {
            return collect();
        }

        return DB::table('ledger_entries')
            ->where('created_at', '>=', $todayStart)
            ->whereIn('entry_type', $incomeTypes)
            ->where('amount_usd', '>', 0)
            ->selectRaw('entry_type, count(*) as c, sum(amount_usd) as s')
            ->groupBy('entry_type')
            ->orderByDesc('s')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'stats' => [
                'users' => User::query()->count(),
                'active_investments' => Investment::query()->where('status', 'active')->count(),
                'engine_stakes' => BlockchainEngineStake::query()->count(),
                'withdrawals_completed' => Withdrawal::query()->where('status', 'completed')->count(),
                'ledger_rows' => Schema::hasTable('ledger_entries') ? LedgerEntry::query()->count() : 0,
            ],
            'ledgerToday' => $this->ledgerTodayRows(),
            'is_watch_only' => auth()->user()?->hasAccess('platform.watch') === true
                && auth()->user()?->hasAccess('platform.data') !== true,
        ];
    }
}