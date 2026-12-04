<?php

namespace App\Console\Commands;

use App\Models\BlockchainEngineStake;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Services\Income\LedgerWriter;
use App\Services\Income\ReferralTree;
use App\Support\RewardPlan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repair path for SQL-activated / phantom Active Package rows: create Laravel investment
 * so income:pay-roi + ROI sharing work, and pay one-time L1–L10 community referral
 * (same formulas as InvestmentRecorder → IncomeDispatcher).
 */
class IncomeBootstrapOffchainStakeCommand extends Command
{
    protected $signature = 'income:bootstrap-offchain-stake
        {--member= : member_number (e.g. 1197)}
        {--user= : user id}
        {--catch-up : Schedule next_roi_at from stake/activation time for missed days}
        {--skip-referral : Do not pay community referral}
        {--dry-run : Show plan only}';

    protected $description = 'Create off-chain investment (+ optional community referral) for SQL/phantom Active Package members';

    public function handle(LedgerWriter $ledger, ReferralTree $tree): int
    {
        $user = $this->resolveUser();
        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $eng = BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->where('withdrawn', false)->orWhereNull('withdrawn');
            })
            ->orderByDesc('id')
            ->first();

        $existing = Investment::query()
            ->where('user_id', $user->id)
            ->where('status', Investment::STATUS_ACTIVE)
            ->first();

        if ($existing) {
            $this->warn("Active investment already exists id={$existing->id} amt={$existing->amount_usd}");
        }

        $amount = $eng
            ? number_format((float) $eng->principal_usdt, 2, '.', '')
            : '500.00';
        $bps = (int) ($eng->daily_rate_bps ?? 100);
        $lock = (int) ($eng->lock_seconds ?? (1095 * 86400));
        $durationDays = $lock > 0 ? (int) round($lock / 86400) : 0;
        if (! in_array($durationDays, [0, 180, 365, 730, 1095], true)) {
            $durationDays = match (true) {
                $bps >= 100 => 1095,
                $bps >= 90 => 730,
                $bps >= 70 => 365,
                $bps >= 50 => 180,
                default => 0,
            };
        }
        $dailyPct = number_format($bps / 100, 4, '.', '');
        $monthlyPct = number_format(((float) $dailyPct) * 30, 2, '.', '');

        $nextAt = now();
        if ($this->option('catch-up')) {
            $nextAt = $eng?->created_at
                ?? $user->participation_activated_at
                ?? $user->id_activated_at
                ?? now();
            if ($nextAt->isFuture()) {
                $nextAt = now();
            }
        }

        $this->line("member={$user->member_number} user={$user->id}");
        $this->line("amount={$amount} duration_days={$durationDays} daily%={$dailyPct} next_roi_at={$nextAt}");
        $this->line('referral_skip='.($this->option('skip-referral') ? '1' : '0'));

        if ($this->option('dry-run')) {
            $this->comment('Dry-run — no writes.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($user, $existing, $amount, $durationDays, $dailyPct, $monthlyPct, $nextAt, $ledger, $tree) {
            if ($user->participation_activated_at === null || $user->id_activated_at === null) {
                $user->activateIdWithoutLock();
                $user->refresh();
            }

            $investment = $existing;
            if (! $investment) {
                $investment = Investment::query()->create([
                    'user_id' => $user->id,
                    'amount_usd' => $amount,
                    'duration_days' => $durationDays,
                    'roi_percent_monthly' => $monthlyPct,
                    'roi_percent_daily' => $dailyPct,
                    'total_roi_paid_usd' => '0.00',
                    'accrued_reward_usd' => '0.0000',
                    'roi_payouts_done' => 0,
                    'cap_multiplier' => '1.00',
                    'status' => Investment::STATUS_ACTIVE,
                    'next_roi_at' => $nextAt,
                    'rollover_count' => 0,
                ]);
                $this->info("Created investment id={$investment->id}");
            } elseif ($investment->next_roi_at === null) {
                $investment->forceFill(['next_roi_at' => $nextAt])->save();
                $this->info("Healed next_roi_at on investment id={$investment->id}");
            }

            if ($this->option('skip-referral')) {
                return;
            }

            if (! RewardPlan::isQualifyingParticipationAmount($amount)) {
                $this->warn('Amount below qualifying threshold — no community referral.');

                return;
            }

            $already = LedgerEntry::query()
                ->where('entry_type', LedgerEntry::TYPE_COMMUNITY_REFERRAL)
                ->where('reference_type', 'investment')
                ->where('reference_id', $investment->id)
                ->exists();
            if ($already) {
                $this->warn('Community referral already paid for this investment — skip.');

                return;
            }

            $ancestor = $user->referred_by ? User::query()->find($user->referred_by) : null;
            $depth = 1;
            $paid = 0;
            while ($ancestor && $depth <= 10) {
                $pct = RewardPlan::communityReferralPercentForLevel($depth);
                if (
                    $pct !== null
                    && $pct > 0
                    && $tree->qualifiesForParticipationLevelPayout($ancestor, $depth)
                ) {
                    $pay = bcmul($amount, bcdiv((string) $pct, '100', 6), 2);
                    if (bccomp($pay, '0', 2) > 0) {
                        $ledger->record(
                            $ancestor,
                            LedgerEntry::TYPE_COMMUNITY_REFERRAL,
                            $pay,
                            'investment',
                            $investment->id,
                            [
                                'level' => $depth,
                                'percent' => $pct,
                                'from_user_id' => $user->id,
                                'offchain_stake_bootstrap' => true,
                                'note' => 'Bootstrap off-chain stake community referral',
                            ],
                        );
                        $paid++;
                        $this->line("  L{$depth} → member {$ancestor->member_number} \${$pay}");
                    }
                }
                $ancestor = $ancestor->referred_by ? User::query()->find($ancestor->referred_by) : null;
                $depth++;
            }
            $this->info("Community referral rows paid={$paid}");
        });

        $this->comment('Next: php artisan income:pay-roi && php artisan income:pay-roi-sharing');

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        if ($this->option('user')) {
            return User::query()->find((int) $this->option('user'));
        }
        if ($this->option('member')) {
            $m = (string) $this->option('member');

            return User::query()->where('member_number', $m)->orWhere('member_number', (int) $m)->first();
        }

        return null;
    }
}
