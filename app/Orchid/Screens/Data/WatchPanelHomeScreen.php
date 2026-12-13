<?php

namespace App\Orchid\Screens\Data;

use App\Models\BlockchainEngineStake;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchid\Screen\Action;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class WatchPanelHomeScreen extends Screen
{
    public function name(): ?string
    {
        return __('Watch Panel');
    }

    public function description(): ?string
    {
        return __('Read-only overview of all members and incomes. No edits.');
    }

    public function permission(): ?iterable
    {
        return ['platform.watch', 'platform.data'];
    }

    /**
     * @return array<string, mixed>
     */
    public function query(Request $request): iterable
    {
        $tz = 'Asia/Kolkata';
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
            'is_watch_only' => $request->user()?->hasAccess('platform.watch')
                && ! $request->user()?->hasAccess('platform.data'),
        ];
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.watch-panel-home'),
        ];
    }
}
