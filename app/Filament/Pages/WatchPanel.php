<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Models\BlockchainEngineStake;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WatchPanel extends Page
{
    use AdminNavAccess;

    protected string $view = 'filament.pages.watch-panel';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static ?string $navigationLabel = 'Watch Panel';

    protected static ?int $navigationSort = 99;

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

    private function safeModelCount(string $table, string $modelClass, ?callable $scope = null): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $query = $modelClass::query();
        if ($scope !== null) {
            $scope($query);
        }

        return (int) $query->count();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'stats' => [
                'users' => $this->safeModelCount('users', User::class),
                'active_investments' => $this->safeModelCount('investments', Investment::class, fn ($q) => $q->where('status', Investment::STATUS_ACTIVE)),
                'engine_stakes' => $this->safeModelCount('blockchain_engine_stakes', BlockchainEngineStake::class),
                'withdrawals_completed' => $this->safeModelCount('withdrawals', Withdrawal::class, fn ($q) => $q->where('status', Withdrawal::STATUS_COMPLETED)),
                'ledger_rows' => $this->safeModelCount('ledger_entries', LedgerEntry::class),
            ],
            'ledgerToday' => $this->ledgerTodayRows(),
            'is_watch_only' => auth()->user()?->hasAccess('platform.watch') === true
                && auth()->user()?->hasAccess('platform.data') !== true,
        ];
    }
}