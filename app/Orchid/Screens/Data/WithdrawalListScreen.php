<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use App\Orchid\Concerns\HasAdminListSearch;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\AdminListSearchLayout;
use App\Orchid\Layouts\Data\WithdrawalListLayout;
use App\Support\AdminHubStats;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class WithdrawalListScreen extends Screen
{
    use HasAdminListSearch;
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $this->loadSearchFromRequest();
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $start = Carbon::now($tz)->startOfDay()->utc();
        $end = Carbon::now($tz)->endOfDay()->utc();
        $listView = request()->query('view', 'all') === 'today' ? 'today' : 'all';

        $q = Withdrawal::query()->with('user:id,name,email,member_number,level');
        if ($listView === 'today') {
            $q->whereBetween('created_at', [$start, $end]);
        }
        $this->applyAdminSearch($q, $this->search, [
            'status',
            'destination_address',
            'race_tx_hash',
            'admin_fee_tx_hash',
        ]);
        $today = Withdrawal::query()
            ->with('user:id,name,member_number')
            ->where('status', '!=', Withdrawal::STATUS_REJECTED)
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('id')
            ->get();
        $todayIds = $today->pluck('id')->all();

        $rewards = $todayIds === []
            ? collect()
            : LedgerEntry::query()
                ->with('user:id,name,member_number')
                ->where('entry_type', LedgerEntry::TYPE_COMMUNITY_TEAM_REWARD)
                ->where('reference_type', 'withdrawal')
                ->whereIn('reference_id', $todayIds)
                ->orderByDesc('id')
                ->get();

        $unallocated = $todayIds === []
            ? '0.00'
            : number_format((float) LedgerEntry::query()
                ->where('entry_type', LedgerEntry::TYPE_WITHDRAWAL_ADMIN_FEE)
                ->where('reference_type', 'withdrawal')
                ->whereIn('reference_id', $todayIds)
                ->where('meta->source', 'team_reward_unallocated')
                ->sum('amount_usd'), 2, '.', '');

        $fromIds = $rewards
            ->map(fn (LedgerEntry $row) => (int) ($row->meta['from_user_id'] ?? 0))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $fromUsers = $fromIds === []
            ? collect()
            : User::query()->whereIn('id', $fromIds)->get(['id', 'name', 'member_number'])->keyBy('id');

        $todayCreated = Withdrawal::query()
            ->where('status', '!=', Withdrawal::STATUS_REJECTED)
            ->whereBetween('created_at', [$start, $end]);
        $todayPaid = Withdrawal::query()
            ->where('status', Withdrawal::STATUS_COMPLETED)
            ->where('amount_usd', '>', 0)
            ->whereBetween('updated_at', [$start, $end]);
        $allWithdrawals = Withdrawal::query()->where('status', '!=', Withdrawal::STATUS_REJECTED);

        return [
            'withdraw_today' => AdminHubStats::withdrawalTotals($todayCreated),
            'withdraw_today_paid' => AdminHubStats::withdrawalTotals($todayPaid),
            'withdraw_total' => AdminHubStats::withdrawalTotals($allWithdrawals),
            'search' => $this->search,
            'list_view' => $listView,
            'withdrawals' => $q->defaultSort('id', 'desc')->paginate(30)->withQueryString(),
            'today_label' => Carbon::now($tz)->toDateString(),
            'today_user_count' => $today->pluck('user_id')->unique()->count(),
            'today_withdrawal_count' => $today->count(),
            'today_gross_usd' => number_format((float) $today->sum('amount_usd'), 2, '.', ''),
            'today_team_reward_usd' => number_format((float) $today->sum(fn (Withdrawal $row) => (float) $row->teamRewardUsd()), 2, '.', ''),
            'today_withdrawals' => $today,
            'today_unallocated_usd' => $unallocated,
            'today_team_rewards' => $rewards->map(function (LedgerEntry $row) use ($fromUsers, $today) {
                $fromId = (int) ($row->meta['from_user_id'] ?? 0);
                $from = $fromUsers->get($fromId);
                $source = $today->firstWhere('id', (int) $row->reference_id);

                return [
                    'member_code' => $row->user?->member_code ?? '—',
                    'name' => $row->user?->name ?? '—',
                    'level' => (int) ($row->meta['level'] ?? 0),
                    'amount_usd' => number_format((float) $row->amount_usd, 2, '.', ''),
                    'from_code' => $from?->member_code ?? '—',
                    'from_gross' => $source ? number_format((float) $source->amount_usd, 2, '.', '') : '—',
                ];
            })->all(),
        ];
    }

    public function name(): ?string
    {
        return __('Transactions');
    }

    public function description(): ?string
    {
        $view = request()->query('view', 'all') === 'today' ? 'today' : 'all';

        return $view === 'today'
            ? __('Withdrawal requests created today (main list filtered).')
            : __('All withdrawal requests and payouts.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        $view = request()->query('view', 'all') === 'today' ? 'today' : 'all';
        $search = $this->search;

        return array_merge($this->searchCommandBar('platform.data.withdrawals'), [
            Link::make(__('Ledger'))->icon('bs.journal-text')->route('platform.data.ledger-entries'),
            Link::make(__('Today'))->icon('bs.sun')
                ->route('platform.data.withdrawals', array_filter(['view' => 'today', 'search' => $search !== '' ? $search : null]))
                ->class($view === 'today' ? 'btn btn-primary' : 'btn btn-link'),
            Link::make(__('All'))->icon('bs.list-ul')
                ->route('platform.data.withdrawals', array_filter(['view' => 'all', 'search' => $search !== '' ? $search : null]))
                ->class($view === 'all' ? 'btn btn-primary' : 'btn btn-link'),
        ]);
    }

    public function search(Request $request): RedirectResponse
    {
        $search = trim((string) $request->input('search', ''));

        return redirect()->route('platform.data.withdrawals', array_filter([
            'search' => $search !== '' ? $search : null,
            'view' => request()->query('view') === 'today' ? 'today' : null,
        ]));
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.withdrawal-totals-strip'),
            Layout::view('orchid.today-withdrawal-team-reward'),
            AdminListSearchLayout::class,
            WithdrawalListLayout::class,
        ];
    }

    protected function searchRedirectRoute(): string
    {
        return 'platform.data.withdrawals';
    }
}
