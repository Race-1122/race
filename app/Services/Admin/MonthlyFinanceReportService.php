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
    /**
     * On-chain indexed stakes that count as new partner / company fund IN (never compounds).
     *
     * @return list<string>
     */
    public function externalStakeSourceTypes(): array
    {
        return [
            BlockchainEngineStake::SOURCE_ICO,
            BlockchainEngineStake::SOURCE_WALLET_RACE,
            BlockchainEngineStake::SOURCE_PARTICIPATION,
        ];
    }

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

        $query = BlockchainEngineStake::query()->with('user');

        if (Schema::hasTable('blockchain_participations')) {
            $query
                ->leftJoin('blockchain_participations as bp', function ($join): void {
                    $join->on('bp.stake_index', '=', 'blockchain_engine_stakes.stake_index')
                        ->whereRaw('LOWER(bp.wallet_address) = LOWER(blockchain_engine_stakes.wallet_address)');
                })
                ->select('blockchain_engine_stakes.*')
                ->selectRaw('COALESCE(bp.principal_usdt, blockchain_engine_stakes.principal_usdt) as report_fund_usdt')
                ->whereBetween('blockchain_engine_stakes.created_at', [$startUtc, $endUtc]);
        } else {
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        }

        if ($sourceType === 'pure') {
            $col = Schema::hasTable('blockchain_participations')
                ? 'blockchain_engine_stakes.source_type'
                : 'source_type';
            $query->whereIn($col, $this->externalStakeSourceTypes());
        } elseif ($sourceType !== null && $sourceType !== '') {
            $col = Schema::hasTable('blockchain_participations')
                ? 'blockchain_engine_stakes.source_type'
                : 'source_type';
            $query->where($col, $sourceType);
        }

        $search = trim($search);
        if ($search !== '') {
            $this->applyStakeSearch($query, $search);
        }

        return $query;
    }

    public function compoundsInPeriod(string $startDate, string $endDate, string $search = ''): Builder
    {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $query = VirtualStakeCompound::query()
            ->with('user')
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $search = trim($search);
        if ($search !== '') {
            $this->applyCompoundSearch($query, $search);
        }

        return $query;
    }

    public function swapsInPeriod(string $startDate, string $endDate, string $search = ''): Builder
    {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $query = UserFundTransaction::query()
            ->with('user')
            ->where('direction', UserFundTransaction::DIR_IN)
            ->where('type', UserFundTransaction::TYPE_RACE_COIN_SWAP)
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $search = trim($search);
        if ($search !== '') {
            $this->applySwapSearch($query, $search);
        }

        return $query;
    }

    public function withdrawalsInPeriod(string $startDate, string $endDate, string $search = ''): Builder
    {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $query = $this->completedWithdrawalsPaidInWindow($startUtc, $endUtc)->with('user');

        $search = trim($search);
        if ($search !== '') {
            $this->applyWithdrawalSearch($query, $search);
        }

        return $query;
    }

    /**
     * Fund OUT month = when withdrawal was marked completed (paid), not request created_at.
     */
    public function completedWithdrawalsPaidInWindow(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc): Builder
    {
        return Withdrawal::query()
            ->where('status', Withdrawal::STATUS_COMPLETED)
            ->whereBetween('updated_at', [$startUtc, $endUtc]);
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

        $companyFund = $this->summarizeCompanyFund($startUtc, $endUtc);
        $deposit = $this->summarizeDepositFundIn($startUtc, $endUtc, $companyFund);

        $wdCompleted = $this->completedWithdrawalsPaidInWindow($startUtc, $endUtc)->get([
            'user_id',
            'amount_usd',
            'fee_usd',
            'team_reward_usd',
            'admin_fee_usd',
            'net_usd',
            'status',
        ]);
        $withdrawal = $this->summarizeCompletedWithdrawals($wdCompleted, $startUtc, $endUtc, $startDate, $endDate);

        return [
            'period' => [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'timezone' => $tz,
                'label' => $start->format('d M Y').' – '.$end->format('d M Y').' ('.$tz.')',
                'days_inclusive' => (int) $start->diffInDays($end) + 1,
            ],
            'deposit' => $deposit,
            'withdrawal' => $withdrawal,
            'company_fund' => $companyFund,
            'compound' => $this->summarizeCompounds($startUtc, $endUtc),
            'channels' => $this->summarizeStakeChannels($startUtc, $endUtc),
            'definitions' => [
                'fund_in' => 'Sum of indexed participation USDT for ICO, swap→stake (wallet_race), and on-chain participation stakes in the date window. Compounds are internal re-stake only — not included.',
                'fund_out' => 'Completed withdrawals paid in the window (updated_at when paid). Paid = gross − team − admin per row.',
                'swap_ledger' => 'Reference only — USDT recorded on RACE swap; already represented in wallet_race stake fund IN. Do not add to fund IN total.',
            ],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Withdrawal>  $completedPaidInWindow
     * @return array<string, int|string>
     */
    private function summarizeCompletedWithdrawals(
        $completedPaidInWindow,
        \Carbon\Carbon $startUtc,
        \Carbon\Carbon $endUtc,
        string $startDate,
        string $endDate,
    ): array {
        $grossCompleted = 0.0;
        $teamCompleted = 0.0;
        $adminCompleted = 0.0;
        $paidNet = 0.0;
        $skippedZeroGross = 0;

        foreach ($completedPaidInWindow as $row) {
            $gross = (float) $row->amount_usd;
            if ($gross <= 0) {
                $skippedZeroGross++;

                continue;
            }
            $grossCompleted += $gross;
            $teamCompleted += (float) $row->teamRewardUsd();
            $adminCompleted += (float) $row->adminFeeUsd();
            $paidNet += (float) $row->paidNetUsd();
        }

        $listSum = 0.0;
        foreach ($this->completedWithdrawalsPaidInWindow($startUtc, $endUtc)->get() as $row) {
            if ((float) $row->amount_usd > 0) {
                $listSum += (float) $row->paidNetUsd();
            }
        }
        $reconcileOk = abs($paidNet - $listSum) < 0.02;

        $pendingInWindow = Withdrawal::query()
            ->where('status', Withdrawal::STATUS_PENDING)
            ->whereBetween('created_at', [$startUtc, $endUtc]);
        $rejectedInWindow = Withdrawal::query()
            ->where('status', Withdrawal::STATUS_REJECTED)
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        return [
            'request_count' => $completedPaidInWindow->count(),
            'unique_members' => $completedPaidInWindow->pluck('user_id')->unique()->filter()->count(),
            'gross_usd' => number_format($grossCompleted, 2, '.', ''),
            'team_reward_usd' => number_format($teamCompleted, 2, '.', ''),
            'admin_fee_usd' => number_format($adminCompleted, 2, '.', ''),
            'paid_net_usd' => number_format($paidNet, 2, '.', ''),
            'net_usd' => number_format($paidNet, 2, '.', ''),
            'completed_count' => $completedPaidInWindow->count(),
            'completed_gross_usd' => number_format($grossCompleted, 2, '.', ''),
            'pending_count' => (int) (clone $pendingInWindow)->count(),
            'pending_gross_usd' => number_format((float) (clone $pendingInWindow)->sum('amount_usd'), 2, '.', ''),
            'rejected_count' => (int) (clone $rejectedInWindow)->count(),
            'skipped_zero_gross_completed' => $skippedZeroGross,
            'list_paid_net_usd' => number_format($listSum, 2, '.', ''),
            'list_reconciled' => $reconcileOk,
            'date_basis' => 'completed_updated_at',
        ];
    }

    /**
     * Fund IN = indexed participation USDT in window (same as company_fund headline).
     *
     * @param  array<string, mixed>  $companyFund
     * @return array<string, int|string>
     */
    private function summarizeDepositFundIn(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc, array $companyFund): array
    {
        $memberSplit = $this->summarizeParticipationMemberSplit($startUtc, $endUtc);

        $invCount = 0;
        $invSum = 0.0;
        $invUsers = 0;
        if (Schema::hasTable('investments')) {
            $invQ = Investment::query()->whereBetween('created_at', [$startUtc, $endUtc]);
            $invCount = (int) (clone $invQ)->count();
            $invSum = (float) (clone $invQ)->sum('amount_usd');
            $invUsers = (int) (clone $invQ)->distinct()->count('user_id');
        }

        return array_merge([
            'fund_in_usd' => $companyFund['stake_fund_usd'],
            'stake_index_count' => $companyFund['stake_fund_rows'],
            'stake_index_members' => $companyFund['stake_fund_members'],
            'ledger_swap_usd' => $companyFund['ledger_swap_usd'] ?? '0.00',
            'ledger_wallet_deposit_usd' => $companyFund['ledger_wallet_deposit_usd'] ?? '0.00',
            'investment_package_count' => $invCount,
            'investment_package_usd' => number_format($invSum, 2, '.', ''),
            'investment_package_unique_users' => $invUsers,
            // Legacy keys for old blades (align to participation index, not engine principal).
            'total_stake_usd' => $companyFund['stake_fund_usd'],
            'total_stake_count' => $companyFund['stake_fund_rows'],
            'engine_stake_usd' => $companyFund['stake_fund_usd'],
            'engine_stake_count' => $companyFund['stake_fund_rows'],
            'engine_stake_unique_users' => $companyFund['stake_fund_members'],
            'engine_stake_race' => '0.0000',
        ], $memberSplit);
    }

    /**
     * New vs returning members who indexed a stake in the period.
     *
     * @return array<string, int|string>
     */
    private function summarizeParticipationMemberSplit(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc): array
    {
        $empty = [
            'new_member_stake_count' => 0,
            'new_member_fund_usd' => '0.00',
            'new_member_count' => 0,
            'returning_member_stake_count' => 0,
            'returning_member_fund_usd' => '0.00',
            'returning_member_count' => 0,
        ];
        if (! Schema::hasTable('blockchain_participations')) {
            return $empty;
        }

        $row = DB::table('blockchain_participations as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->whereBetween('p.created_at', [$startUtc, $endUtc])
            ->selectRaw('SUM(CASE WHEN u.created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as new_stakes', [$startUtc, $endUtc])
            ->selectRaw('SUM(CASE WHEN u.created_at BETWEEN ? AND ? THEN p.principal_usdt ELSE 0 END) as new_usdt', [$startUtc, $endUtc])
            ->selectRaw('COUNT(DISTINCT CASE WHEN u.created_at BETWEEN ? AND ? THEN p.user_id END) as new_members', [$startUtc, $endUtc])
            ->selectRaw('SUM(CASE WHEN u.created_at < ? THEN 1 ELSE 0 END) as ret_stakes', [$startUtc])
            ->selectRaw('SUM(CASE WHEN u.created_at < ? THEN p.principal_usdt ELSE 0 END) as ret_usdt', [$startUtc])
            ->selectRaw('COUNT(DISTINCT CASE WHEN u.created_at < ? THEN p.user_id END) as ret_members', [$startUtc])
            ->first();

        return [
            'new_member_stake_count' => (int) ($row->new_stakes ?? 0),
            'new_member_fund_usd' => number_format((float) ($row->new_usdt ?? 0), 2, '.', ''),
            'new_member_count' => (int) ($row->new_members ?? 0),
            'returning_member_stake_count' => (int) ($row->ret_stakes ?? 0),
            'returning_member_fund_usd' => number_format((float) ($row->ret_usdt ?? 0), 2, '.', ''),
            'returning_member_count' => (int) ($row->ret_members ?? 0),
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
        $pure = $this->summarizePurePartnerFundIn($startUtc, $endUtc);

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
            'stake_fund_usd' => $pure['total_usdt'],
            'stake_fund_rows' => $pure['stake_count'],
            'stake_fund_members' => $pure['member_count'],
            'fund_in_ico_usdt' => $pure['ico_usdt'],
            'fund_in_wallet_race_usdt' => $pure['wallet_race_usdt'],
            'fund_in_participation_usdt' => $pure['participation_usdt'],
            'excluded_non_partner_usdt' => $pure['excluded_usdt'],
            'audit_all_participations_usdt' => $pure['audit_all_usdt'],
            'swap_stake_with_prior_swap' => $pure['swap_stake_with_prior_swap'],
            'ledger_stake_usd' => number_format($ledgerStake, 2, '.', ''),
            'ledger_swap_usd' => $ledger[UserFundTransaction::TYPE_RACE_COIN_SWAP]['usdt'] ?? '0.00',
            'ledger_swap_count' => $ledger[UserFundTransaction::TYPE_RACE_COIN_SWAP]['count'] ?? 0,
            'ledger_wallet_deposit_usd' => $ledger[UserFundTransaction::TYPE_WALLET_DEPOSIT]['usdt'] ?? '0.00',
            'ledger' => $ledger,
        ];
    }

    /**
     * Partner fund IN = external indexed stakes only (compounds are a separate bucket).
     *
     * @return array{
     *     total_usdt: string,
     *     stake_count: int,
     *     member_count: int,
     *     ico_usdt: string,
     *     wallet_race_usdt: string,
     *     participation_usdt: string,
     *     excluded_usdt: string,
     *     audit_all_usdt: string,
     *     swap_stake_with_prior_swap: int
     * }
     */
    private function summarizePurePartnerFundIn(\Carbon\Carbon $startUtc, \Carbon\Carbon $endUtc): array
    {
        $zero = static fn (): array => [
            'total_usdt' => '0.00',
            'stake_count' => 0,
            'member_count' => 0,
            'ico_usdt' => '0.00',
            'wallet_race_usdt' => '0.00',
            'participation_usdt' => '0.00',
            'excluded_usdt' => '0.00',
            'audit_all_usdt' => '0.00',
            'swap_stake_with_prior_swap' => 0,
        ];

        if (! Schema::hasTable('blockchain_participations')) {
            return $zero();
        }

        $auditAll = (float) DB::table('blockchain_participations')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->sum('principal_usdt');

        $bucketExpr = Schema::hasTable('blockchain_engine_stakes')
            ? "CASE
                WHEN s.source_type = '".BlockchainEngineStake::SOURCE_ICO."' THEN 'ico'
                WHEN s.source_type = '".BlockchainEngineStake::SOURCE_WALLET_RACE."' THEN 'wallet_race'
                WHEN s.source_type = '".BlockchainEngineStake::SOURCE_PARTICIPATION."' THEN 'participation'
                WHEN s.id IS NULL THEN 'participation'
                ELSE 'excluded'
              END"
            : "'participation'";

        $base = DB::table('blockchain_participations as p');
        if (Schema::hasTable('blockchain_engine_stakes')) {
            $base->leftJoin('blockchain_engine_stakes as s', function ($join): void {
                $join->on('s.stake_index', '=', 'p.stake_index')
                    ->whereRaw('LOWER(s.wallet_address) = LOWER(p.wallet_address)');
            });
        }

        $rows = (clone $base)
            ->whereBetween('p.created_at', [$startUtc, $endUtc])
            ->selectRaw("{$bucketExpr} as bucket")
            ->selectRaw('SUM(p.principal_usdt) as usdt')
            ->selectRaw('COUNT(p.id) as c')
            ->selectRaw('COUNT(DISTINCT p.user_id) as members')
            ->groupByRaw($bucketExpr)
            ->get();

        $ico = 0.0;
        $wallet = 0.0;
        $part = 0.0;
        $excluded = 0.0;
        $count = 0;
        foreach ($rows as $row) {
            $usd = (float) ($row->usdt ?? 0);
            $c = (int) ($row->c ?? 0);
            $bucket = (string) $row->bucket;
            if ($bucket === 'ico') {
                $ico += $usd;
                $count += $c;
            } elseif ($bucket === 'wallet_race') {
                $wallet += $usd;
                $count += $c;
            } elseif ($bucket === 'participation') {
                $part += $usd;
                $count += $c;
            } else {
                $excluded += $usd;
            }
        }

        $memberCount = (int) (clone $base)
            ->whereBetween('p.created_at', [$startUtc, $endUtc])
            ->whereRaw("{$bucketExpr} <> 'excluded'")
            ->distinct()
            ->count('p.user_id');

        $swapLinked = 0;
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'sqlite'
            && Schema::hasTable('user_fund_transactions')
            && Schema::hasTable('blockchain_engine_stakes')) {
            $swapWindowSql = $driver === 'pgsql'
                ? "uft.created_at >= p.created_at - interval '30 days'"
                : 'uft.created_at >= DATE_SUB(p.created_at, INTERVAL 30 DAY)';
            $swapLinked = (int) DB::table('blockchain_participations as p')
                ->join('blockchain_engine_stakes as s', function ($join): void {
                    $join->on('s.stake_index', '=', 'p.stake_index')
                        ->whereRaw('LOWER(s.wallet_address) = LOWER(p.wallet_address)')
                        ->where('s.source_type', BlockchainEngineStake::SOURCE_WALLET_RACE);
                })
                ->whereBetween('p.created_at', [$startUtc, $endUtc])
                ->whereExists(function ($q) use ($swapWindowSql): void {
                    $q->selectRaw('1')
                        ->from('user_fund_transactions as uft')
                        ->whereColumn('uft.user_id', 'p.user_id')
                        ->where('uft.type', UserFundTransaction::TYPE_RACE_COIN_SWAP)
                        ->where('uft.direction', UserFundTransaction::DIR_IN)
                        ->whereRaw('uft.created_at <= p.created_at')
                        ->whereRaw($swapWindowSql);
                })
                ->count('p.id');
        }

        $total = $ico + $wallet + $part;

        return [
            'total_usdt' => number_format($total, 2, '.', ''),
            'stake_count' => $count,
            'member_count' => $memberCount,
            'ico_usdt' => number_format($ico, 2, '.', ''),
            'wallet_race_usdt' => number_format($wallet, 2, '.', ''),
            'participation_usdt' => number_format($part, 2, '.', ''),
            'excluded_usdt' => number_format($excluded, 2, '.', ''),
            'audit_all_usdt' => number_format($auditAll, 2, '.', ''),
            'swap_stake_with_prior_swap' => $swapLinked,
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
            'race_amount' => number_format((float) (clone $q)->sum('race_amount'), 4, '.', ''),
            'note' => 'internal_restake',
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

    private function applyCompoundSearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $query->where(function (Builder $q) use ($like, $search): void {
            if (ctype_digit($search)) {
                $q->where('id', (int) $search)
                    ->orWhere('user_id', (int) $search)
                    ->orWhere('stake_index', (int) $search);
            }
            $q->orWhereHas('user', function (Builder $uq) use ($like): void {
                $uq->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('member_number', 'like', $like);
            });
        });
    }

    private function applySwapSearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $query->where(function (Builder $q) use ($like, $search): void {
            $q->where('tx_hash', 'like', $like);
            if (ctype_digit($search)) {
                $q->orWhere('id', (int) $search)
                    ->orWhere('user_id', (int) $search)
                    ->orWhere('stake_index', (int) $search);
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
        $t = $query->getModel()->getTable();
        $query->where(function (Builder $q) use ($like, $search, $t): void {
            $q->where("{$t}.wallet_address", 'like', $like)
                ->orWhere("{$t}.tx_hash", 'like', $like)
                ->orWhere("{$t}.contract_address", 'like', $like)
                ->orWhere("{$t}.status", 'like', $like)
                ->orWhere("{$t}.source_type", 'like', $like);
            if (ctype_digit($search)) {
                $q->orWhere("{$t}.id", (int) $search)
                    ->orWhere("{$t}.user_id", (int) $search)
                    ->orWhere("{$t}.stake_index", (int) $search)
                    ->orWhere("{$t}.ico_purchase_id", (int) $search);
            }
            $q->orWhereHas('user', function (Builder $uq) use ($like): void {
                $uq->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('member_number', 'like', $like);
            });
        });
    }
}