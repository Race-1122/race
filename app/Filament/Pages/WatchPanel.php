<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\RendersFilamentBlade;
use App\Models\BlockchainEngineStake;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WatchPanel extends Page
{
    use RendersFilamentBlade;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static ?string $navigationLabel = 'Watch Panel';

    protected static ?int $navigationSort = 99;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.watch') || $user->hasAccess('platform.data'));
    }

    protected function pageBodyView(): string
    {
        return 'filament.partials.watch-panel';
    }

    /**
     * @return array<string, mixed>
     */
    protected function pageBodyData(): array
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

        $ledgerToday = Schema::hasTable('ledger_entries')
            ? DB::table('ledger_entries')
                ->where('created_at', '>=', $todayStart)
                ->whereIn('entry_type', $incomeTypes)
                ->where('amount_usd', '>', 0)
                ->selectRaw('entry_type, count(*) c, sum(amount_usd) s')
                ->groupBy('entry_type')
                ->orderByDesc('s')
                ->get()
            : collect();

        return [
            'stats' => [
                'users' => User::query()->count(),
                'active_investments' => Investment::query()->where('status', 'active')->count(),
                'engine_stakes' => BlockchainEngineStake::query()->count(),
                'withdrawals_completed' => Withdrawal::query()->where('status', 'completed')->count(),
                'ledger_rows' => Schema::hasTable('ledger_entries') ? LedgerEntry::query()->count() : 0,
            ],
            'ledger_today' => $ledgerToday,
            'is_watch_only' => auth()->user()?->hasAccess('platform.watch') === true
                && auth()->user()?->hasAccess('platform.data') !== true,
        ];
    }
}