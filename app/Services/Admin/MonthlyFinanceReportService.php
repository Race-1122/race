<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\BlockchainEngineStake;
use App\Models\IcoPurchase;
use App\Models\Investment;
use App\Models\UserFundTransaction;
use App\Models\VirtualStakeCompound;
use App\Models\Withdrawal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class MonthlyFinanceReportService
{
    public function businessTimezone(): string
    {
        return (string) config('income.claim.timezone', 'Asia/Kolkata');
    }

    /**
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}
     */
    public function utcWindowForDates(string $startDate, string $endDate): array
    {
        $tz = $this->businessTimezone();
        $start = Carbon::parse($startDate, $tz)->startOfDay();
        $end = Carbon::parse($endDate, $tz)->endOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'filter.end_date' => __('End date must be on or after start date.'),
            ]);
        }

        return [$start->copy()->utc(), $end->copy()->utc()];
    }

    public function stakesInPeriod(
        string $startDate,
        string $endDate,
        string $search = '',
        ?string $sourceType = null,
    ): Builder {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $query = BlockchainEngineStake::query()
            ->with('user')
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        if ($sourceType !== null && $sourceType !== '') {
            $query->where('source_type', $sourceType);
        }

        $search = trim($search);
        if ($search !== '') {
            $this->applyStakeSearch($query, $search);
        }

        return $query;
    }

    public function withdrawalsInPeriod(string $startDate, string $endDate, string $search = ''): Builder
    {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $query = Withdrawal::query()
            ->with('user')
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $search = trim($search);
        if ($search !== '') {
            $this->applyWithdrawalSearch($query, $search);
        }

        return $query;
    }

    /**
     * @return array{count: int, usdt: string, race: string, members: int}
     */
    public function stakeChannelTotals(
        string $startDate,
        string $endDate,
        string $sourceType,
        string $search = '',
    ): array {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $idQuery = $this->stakesInPeriod($startDate, $endDate, $search, $sourceType);
        $ids = $idQuery->clone()->pluck('id');
        if ($ids->isEmpty()) {
            return ['count' => 0, 'usdt' => '0.00', 'race' => '0.0000', 'members' => 0];
        }

        $base = DB::table('blockchain_engine_stakes as s')
            ->whereIn('s.id', $ids)
            ->where('s.source_type', $sourceType)
            ->whereBetween('s.created_at', [$startUtc, $endUtc]);

        if (Schema::hasTable('blockchain_participations')) {
            $row = (clone $base)
                ->leftJoin('blockchain_participations as p', function ($join): void {
                    $join->on('p.stake_index', '=', 's.stake_index')
                        ->whereRaw('LOWER(p.wallet_address) = LOWER(s.wallet_address)');
                })
                ->selectRaw('COUNT(s.id) as c')
                ->selectRaw('SUM(COALESCE(p.principal_usdt, s.principal_usdt)) as usdt')
                ->selectRaw('SUM(s.staked_race) as race')
                ->selectRaw('COUNT(DISTINCT s.user_id) as members')
                ->first();
        } else {
            $row = (clone $base)
                ->selectRaw('COUNT(s.id) as c')
                ->selectRaw('SUM(s.principal_usdt) as usdt')
                ->selectRaw('SUM(s.staked_race) as race')
                ->selectRaw('COUNT(DISTINCT s.user_id) as members')
                ->first();
        }

        return [
            'count' => (int) ($row->c ?? 0),
            'usdt' => number_format((float) ($row->usdt ?? 0), 2, '.', ''),
            'race' => number_format((float) ($row->race ?? 0), 4, '.', ''),
            'members' => (int) ($row->members ?? 0),
        ];
    }

    public function build(string $startDate, string $endDate): array
    {
        $tz = $this->businessTimezone();
        $start = Carbon::parse($startDate, $tz)->startOfDay();
        $end = Carbon::parse($endDate, $tz)->endOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'filter.end_date' => __('End date must be on or after start date.'),
            ]);
        }

        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $engineCount = 0;
        $engineSum = 0.0;
        $engineRaceSum = 0.0;
        $engineUsers = 0;
        if (Schema::hasTable('blockchain_engine_stakes')) {
            $engineQ = DB::table('blockchain_engine_stakes')->whereBetween('created_at', [$startUtc, $endUtc]);
            $engineCount = (int) (clone $engineQ)->count();
            $engineSum = (float) (clone $engineQ)->sum('principal_usdt');
            $engineRaceSum = (float) (clone $engineQ)->sum('staked_race');
            $engineUsers = (int) (clone $engineQ)->distinct()->count('user_id');
        }

        $invQ = Investment::query()->whereBetween('created_at', [$startUtc, $endUtc]);
        $invCount = (int) (clone $invQ)->count();
        $invSum = (float) (clone $invQ)->sum('amount_usd');
        $invUsers = (int) (clone $invQ)->distinct()->count('user_id');

        $depositCount = $engineCount + $invCount;
        $depositSum = $engineSum + $invSum;

        $wdAll = Withdrawal::query()
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get([
                'user_id',
                'amount_usd',
                'fee_usd',
                'team_reward_usd',
                'admin_fee_usd',
                'net_usd',
                'status',
            ]);
        $withdrawal = $this->summarizeWithdrawals($wdAll);

        return [
            'period' => [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'timezone' => $tz,
                'label' => $start->format('d M Y').' – '.$end->format('d M Y').' ('.$tz.')',
                'days_inclusive' => (int) $start->diffInDays($end) + 1,
            ],
            'deposit' => [
                'engine_stake_count' => $engineCount,
                'engine_stake_usd' => number_format($engineSum, 2, '.', ''),
                'engine_stake_race' => number_format($engineRaceSum, 4, '.', ''),
                'engine_stake_unique_users' => $engineUsers,
                'investment_package_count' => $invCount,
                'investment_package_usd' => number_format($invSum, 2, '.', ''),
                'investment_package_unique_users' => $invUsers,
                'total_stake_count' => $depositCount,
                'total_stake_usd' => number_format($depositSum, 2, '.', ''),
            ],
            'withdrawal' => $withdrawal,
            'company_fund' => $this->summarizeCompanyFund($startUtc, $endUtc),
            'compound' => $this->summarizeCompounds($startUtc, $endUtc),
            'channels' => $this->summarizeStakeChannels($startUtc, $endUtc),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Withdrawal>  $rows
     * @return array<string, int|string>
     */
    private function summarizeWithdrawals($rows): array
    {
        $completed = $rows->where('status', Withdrawal::STATUS_COMPLETED);
        $pending = $rows->where('status', Withdrawal::STATUS_PENDING);
        $rejected = $rows->where('status', Withdrawal::STATUS_REJECTED);

        $grossCompleted = 0.0;
        $teamCompleted = 0.0;
        $adminCompleted = 0.0;
        $paidNet = 0.0;

        foreach ($completed as $row) {
            $gross = (float) $row->amount_usd;
            if ($gross <= 0) {
                continue;
            }
            $team = (float) ($row->team_reward_usd ?? $row->fee_usd ?? 0);
            $admin = (float) ($row->admin_fee_usd ?? 0);
            $grossCompleted += $gross;
            $teamCompleted += $team;
            $adminCompleted += $admin;
            $paidNet += max(0.0, $gross - $team - $admin);
        }

        return [
            'request_count' => $rows->count(),
            'unique_members' => $rows->pluck('user_id')->unique()->filter()->count(),
            'gross_usd' => number_format($grossCompleted, 2, '.', ''),
            'team_reward_usd' => number_format($teamCompleted, 2, '.', ''),
            'admin_fee_usd' => number_format($adminCompleted, 2, '.', ''),
            'paid_net_usd' => number_format($paidNet, 2, '.', ''),
            'net_usd' => number_format($paidNet, 2, '.', ''),
            'completed_count' => $completed->count(),
            'completed_gross_usd' => number_format($grossCompleted, 2, '.', ''),
            'pending_count' => $pending->count(),
            'pending_gross_usd' => number_format((float) $pending->sum('amount_usd'), 2, '.', ''),
            'rejected_count' => $rejected->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Canonical partner metric: USDT recorded when stakes are indexed (participations).
     *
     * @return array<string, mixed>
     */
    private function summarizeCompanyFund(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc): array
    {
        $stakeRows = 0;
        $stakeUsd = 0.0;
        $stakeMembers = 0;
        if (Schema::hasTable('blockchain_participations')) {
            $pq = DB::table('blockchain_participations')->whereBetween('created_at', [$startUtc, $endUtc]);
            $stakeRows = (int) (clone $pq)->count();
            $stakeUsd = (float) (clone $pq)->sum('principal_usdt');
            $stakeMembers = (int) (clone $pq)->distinct()->count('user_id');
        }

        $ledger = [];
        if (Schema::hasTable('user_fund_transactions')) {
            $types = [
                UserFundTransaction::TYPE_ICO_STAKE,
                UserFundTransaction::TYPE_ENGINE_STAKE,
                UserFundTransaction::TYPE_RACE_COIN_SWAP,
                UserFundTransaction::TYPE_WALLET_DEPOSIT,
            ];
            $rows = DB::table('user_fund_transactions')
                ->where('direction', UserFundTransaction::DIR_IN)
                ->whereIn('type', $types)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->selectRaw('type, COUNT(*) as c, SUM(amount_usd) as usdt')
                ->groupBy('type')
                ->get();
            foreach ($rows as $row) {
                $ledger[(string) $row->type] = [
                    'count' => (int) $row->c,
                    'usdt' => number_format((float) $row->usdt, 2, '.', ''),
                ];
            }
        }

        $ledgerStake = isset($ledger[UserFundTransaction::TYPE_ICO_STAKE])
            ? (float) $ledger[UserFundTransaction::TYPE_ICO_STAKE]['usdt']
            : 0.0;

        return [
            'stake_fund_usd' => number_format($stakeUsd, 2, '.', ''),
            'stake_fund_rows' => $stakeRows,
            'stake_fund_members' => $stakeMembers,
            'ledger_stake_usd' => number_format($ledgerStake, 2, '.', ''),
            'ledger_swap_usd' => $ledger[UserFundTransaction::TYPE_RACE_COIN_SWAP]['usdt'] ?? '0.00',
            'ledger_swap_count' => $ledger[UserFundTransaction::TYPE_RACE_COIN_SWAP]['count'] ?? 0,
            'ledger_wallet_deposit_usd' => $ledger[UserFundTransaction::TYPE_WALLET_DEPOSIT]['usdt'] ?? '0.00',
            'ledger' => $ledger,
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private function summarizeCompounds(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc): array
    {
        if (! Schema::hasTable('virtual_stake_compounds')) {
            return [
                'event_count' => 0,
                'unique_members' => 0,
                'usdt_usd' => '0.00',
            ];
        }

        $q = VirtualStakeCompound::query()->whereBetween('created_at', [$startUtc, $endUtc]);

        return [
            'event_count' => (int) (clone $q)->count(),
            'unique_members' => (int) (clone $q)->distinct()->count('user_id'),
            'usdt_usd' => number_format((float) (clone $q)->sum('usdt_amount'), 2, '.', ''),
        ];
    }

    private function summarizeStakeChannels(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc): array
    {
        $empty = static fn (int $count = 0): array => [
            'count' => $count,
            'usdt' => '0.00',
            'race' => '0.0000',
            'members' => 0,
        ];

        $icoBuys = $empty();
        if (Schema::hasTable('ico_purchases')) {
            $q = IcoPurchase::query()->whereBetween('created_at', [$startUtc, $endUtc]);
            $icoBuys = [
                'count' => (int) (clone $q)->count(),
                'usdt' => number_format((float) (clone $q)->sum('usdt_amount'), 2, '.', ''),
                'race' => number_format((float) (clone $q)->sum('race_amount'), 4, '.', ''),
                'members' => (int) (clone $q)->distinct()->count('user_id'),
            ];
        }

        return [
            'ico_purchases' => $icoBuys,
            'ico_stakes' => $this->summarizeEngineChannel($startUtc, $endUtc, BlockchainEngineStake::SOURCE_ICO),
            'wallet_race_stakes' => $this->summarizeEngineChannel($startUtc, $endUtc, BlockchainEngineStake::SOURCE_WALLET_RACE),
        ];
    }

    /**
     * Fund USDT prefers participation mirror; falls back to engine principal.
     *
     * @return array{count: int, usdt: string, race: string, members: int}
     */
    private function summarizeEngineChannel(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc, string $sourceType): array
    {
        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return ['count' => 0, 'usdt' => '0.00', 'race' => '0.0000', 'members' => 0];
        }

        $base = DB::table('blockchain_engine_stakes as s')
            ->whereBetween('s.created_at', [$startUtc, $endUtc])
            ->where('s.source_type', $sourceType);

        if (Schema::hasTable('blockchain_participations')) {
            $row = (clone $base)
                ->leftJoin('blockchain_participations as p', function ($join): void {
                    $join->on('p.stake_index', '=', 's.stake_index')
                        ->whereRaw('LOWER(p.wallet_address) = LOWER(s.wallet_address)');
                })
                ->selectRaw('COUNT(s.id) as c')
                ->selectRaw('SUM(COALESCE(p.principal_usdt, s.principal_usdt)) as usdt')
                ->selectRaw('SUM(s.staked_race) as race')
                ->selectRaw('COUNT(DISTINCT s.user_id) as members')
                ->first();
        } else {
            $row = (clone $base)
                ->selectRaw('COUNT(s.id) as c')
                ->selectRaw('SUM(s.principal_usdt) as usdt')
                ->selectRaw('SUM(s.staked_race) as race')
                ->selectRaw('COUNT(DISTINCT s.user_id) as members')
                ->first();
        }

        return [
            'count' => (int) ($row->c ?? 0),
            'usdt' => number_format((float) ($row->usdt ?? 0), 2, '.', ''),
            'race' => number_format((float) ($row->race ?? 0), 4, '.', ''),
            'members' => (int) ($row->members ?? 0),
        ];
    }

    private function applyWithdrawalSearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $query->where(function (Builder $q) use ($like, $search): void {
            $q->where('destination_address', 'like', $like)
                ->orWhere('race_tx_hash', 'like', $like)
                ->orWhere('status', 'like', $like);
            if (ctype_digit($search)) {
                $q->orWhere('id', (int) $search)
                    ->orWhere('user_id', (int) $search);
            }
            $q->orWhereHas('user', function (Builder $uq) use ($like): void {
                $uq->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('member_number', 'like', $like);
            });
        });
    }

    private function applyStakeSearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $query->where(function (Builder $q) use ($like, $search): void {
            $q->where('wallet_address', 'like', $like)
                ->orWhere('tx_hash', 'like', $like)
                ->orWhere('contract_address', 'like', $like)
                ->orWhere('status', 'like', $like);
            if (ctype_digit($search)) {
                $q->orWhere('id', (int) $search)
                    ->orWhere('user_id', (int) $search)
                    ->orWhere('stake_index', (int) $search)
                    ->orWhere('ico_purchase_id', (int) $search);
            }
            $q->orWhereHas('user', function (Builder $uq) use ($like): void {
                $uq->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('member_number', 'like', $like);
            });
        });
    }
}