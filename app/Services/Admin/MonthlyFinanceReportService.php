<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\BlockchainEngineStake;
use App\Models\Investment;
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
     * @return array<string, mixed>
     */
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

    public function stakesInPeriod(string $startDate, string $endDate, string $search = ''): Builder
    {
        [$startUtc, $endUtc] = $this->utcWindowForDates($startDate, $endDate);

        $query = BlockchainEngineStake::query()
            ->with('user')
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $search = trim($search);
        if ($search !== '') {
            $this->applyStakeSearch($query, $search);
        }

        return $query;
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

        $wdQ = Withdrawal::query()->whereBetween('created_at', [$startUtc, $endUtc]);
        $wdAll = (clone $wdQ)->get(['user_id', 'amount_usd', 'net_usd', 'status']);
        $wdCompleted = $wdAll->where('status', Withdrawal::STATUS_COMPLETED);
        $wdPending = $wdAll->where('status', Withdrawal::STATUS_PENDING);
        $wdRejected = $wdAll->where('status', Withdrawal::STATUS_REJECTED);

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
            'withdrawal' => [
                'request_count' => $wdAll->count(),
                'unique_members' => $wdAll->pluck('user_id')->unique()->filter()->count(),
                'gross_usd' => number_format((float) $wdAll->sum('amount_usd'), 2, '.', ''),
                'net_usd' => number_format((float) $wdAll->sum('net_usd'), 2, '.', ''),
                'completed_count' => $wdCompleted->count(),
                'completed_gross_usd' => number_format((float) $wdCompleted->sum('amount_usd'), 2, '.', ''),
                'pending_count' => $wdPending->count(),
                'rejected_count' => $wdRejected->count(),
            ],
        ];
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