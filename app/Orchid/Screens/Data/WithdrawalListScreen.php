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
use Carbon\Carbon;
use Orchid\Screen\Action;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class WithdrawalListScreen extends Screen
{
    use HasAdminListSearch;
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $this->loadSearchFromRequest();
        $q = Withdrawal::query()->with('user:id,name,email,member_number,level');
        $this->applyAdminSearch($q, $this->search, [
            'status',
            'destination_address',
            'race_tx_hash',
            'admin_fee_tx_hash',
        ]);

        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $start = Carbon::now($tz)->startOfDay()->utc();
        $end = Carbon::now($tz)->endOfDay()->utc();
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

        return [
            'search' => $this->search,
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
        return __('Withdrawals');
    }

    public function description(): ?string
    {
        return __('All withdrawal requests and payouts.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return $this->searchCommandBar('platform.data.withdrawals');
    }

    public function layout(): iterable
    {
        return [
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
