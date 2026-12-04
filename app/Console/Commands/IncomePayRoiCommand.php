<?php

namespace App\Console\Commands;

use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Services\Income\IncomeAccrualService;
use App\Services\Income\LedgerWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class IncomePayRoiCommand extends Command
{
    protected $signature = 'income:pay-roi {--force-due : TESTING — mark all active stakes due now, then pay (allows multiple runs in one day)}';

    protected $description = 'Accrue participation reward rates. Level-1 ROI sharing is paid at 05:00 IST (income:pay-roi-sharing), and also on claim.';

    public function handle(LedgerWriter $ledger): int
    {
        \App\Support\IncomeVaultFinancialAuthority::assertVirtualWalletMutationAllowed();

        if (config('income_vault.settlement_required')) {
            $this->error('STOP: INCOME_VAULT_SETTLEMENT_REQUIRED — ROI must settle via RaceIncomeVault pipeline.');

            return self::FAILURE;
        }

        if (config('participation_contract.on_chain.enabled')) {
            $this->info('Skipped: participation rewards are distributed on-chain by RaceParticipation.sol.');

            return self::SUCCESS;
        }

        if ($this->option('force-due')) {
            $n = Investment::query()
                ->where('status', Investment::STATUS_ACTIVE)
                ->whereNotNull('next_roi_at')
                ->update(['next_roi_at' => now()]);
            $this->warn("TESTING force-due: marked {$n} active stake(s) due now.");
        }

        // Active stakes with a daily rate but null next_roi_at never enter pay-roi (empty ROI ledger + no L1 sharing).
        $healed = Investment::query()
            ->where('status', Investment::STATUS_ACTIVE)
            ->whereNull('next_roi_at')
            ->whereNotNull('roi_percent_daily')
            ->where('roi_percent_daily', '>', 0)
            ->update(['next_roi_at' => now()]);
        if ($healed > 0) {
            $this->warn("Healed {$healed} active stake(s) missing next_roi_at (scheduled due now).");
        }

        Investment::query()
            ->where('status', Investment::STATUS_ACTIVE)
            ->whereNotNull('next_roi_at')
            ->where('next_roi_at', '<=', now())
            ->orderBy('id')
            ->each(function (Investment $investment) use ($ledger) {
                DB::transaction(function () use ($investment, $ledger) {
                    $inv = Investment::query()->whereKey($investment->id)->lockForUpdate()->first();
                    if (! $inv || $inv->status !== Investment::STATUS_ACTIVE || ! $inv->next_roi_at || $inv->next_roi_at->isFuture()) {
                        return;
                    }

                    if ($inv->roi_percent_daily !== null && $inv->duration_days !== null) {
                        if (bccomp((string) $inv->roi_percent_daily, '0', 4) <= 0) {
                            return;
                        }
                        $this->accrueParticipationDailyReward($inv, $ledger);
                    } else {
                        $this->accrueLegacyMonthlyRoi($inv, $ledger);
                    }
                });
            });

        $this->info('Participation reward accrual complete.');

        return self::SUCCESS;
    }

    private function accrueParticipationDailyReward(
        Investment $inv,
        LedgerWriter $ledger,
    ): void {
        while ($inv->next_roi_at
            && ! $inv->next_roi_at->isFuture()
            && $inv->status === Investment::STATUS_ACTIVE) {
            $need = (int) $inv->duration_days;
            $done = (int) $inv->roi_payouts_done;
            $flexible = $need === 0;

            if (! $flexible && ($need <= 0 || $done >= $need)) {
                $inv->forceFill([
                    'status' => Investment::STATUS_COMPLETED,
                    'next_roi_at' => null,
                    'holding_completed_at' => $inv->holding_completed_at ?? now(),
                ])->save();

                return;
            }

            $user = $inv->user()->lockForUpdate()->first();
            if (! $user || $user->is_blocked) {
                return;
            }
            if (! app(\App\Services\Member\MemberActivationService::class)->canReceiveIncome($user)) {
                return;
            }

            $principal = (string) $inv->amount_usd;
            $dailyPct = (string) $inv->roi_percent_daily;
            $rate = bcdiv($dailyPct, '100', 8);
            $pay = bcmul($principal, $rate, 4);
            if (bccomp($pay, '0', 4) <= 0) {
                return;
            }

            $ledger->recordAccrual(
                $user,
                LedgerEntry::TYPE_ROI_ACCRUAL,
                $pay,
                'investment',
                $inv->id,
                [
                    'roi_percent_daily' => $dailyPct,
                    'duration_days' => $need,
                    'flexible' => $flexible,
                    'payout_index' => $done + 1,
                    // Level-1 ROI sharing is paid when the user claims (IncomeClaimService), not now.
                    'roi_share_on_claim' => true,
                ],
            );

            app(IncomeAccrualService::class)->addAccrued($inv, $pay);

            $done++;
            $completed = ! $flexible && $done >= $need;
            $newTotal = bcadd((string) $inv->total_roi_paid_usd, $pay, 2);

            $inv->forceFill([
                'roi_payouts_done' => $done,
                'total_roi_paid_usd' => $newTotal,
                'status' => $completed ? Investment::STATUS_COMPLETED : Investment::STATUS_ACTIVE,
                'next_roi_at' => $completed ? null : $inv->next_roi_at->copy()->addDay(),
                'holding_completed_at' => $completed ? ($inv->holding_completed_at ?? now()) : $inv->holding_completed_at,
            ])->save();

            if ($completed) {
                return;
            }
        }
    }

    private function accrueLegacyMonthlyRoi(
        Investment $inv,
        LedgerWriter $ledger,
    ): void {
        $user = $inv->user()->lockForUpdate()->first();
        if (! $user || $user->is_blocked || $user->participation_activated_at === null) {
            return;
        }
        if (! app(\App\Services\Member\MemberActivationService::class)->canReceiveIncome($user)) {
            return;
        }

        $principal = (string) $inv->amount_usd;
        $cap = bcmul($principal, (string) $inv->cap_multiplier, 2);
        $remaining = bcsub($cap, (string) $inv->total_roi_paid_usd, 2);
        if (bccomp($remaining, '0', 2) <= 0) {
            $inv->forceFill([
                'status' => Investment::STATUS_COMPLETED,
                'next_roi_at' => null,
                'holding_completed_at' => $inv->holding_completed_at ?? now(),
            ])->save();

            return;
        }

        $monthlyRate = bcdiv((string) $inv->roi_percent_monthly, '100', 6);
        $monthlyPay = bcmul($principal, $monthlyRate, 2);
        $pay = bccomp($monthlyPay, $remaining, 2) <= 0 ? $monthlyPay : $remaining;

        if (bccomp($pay, '0', 2) <= 0) {
            return;
        }

        $ledger->recordAccrual(
            $user,
            LedgerEntry::TYPE_ROI_ACCRUAL,
            $pay,
            'investment',
            $inv->id,
            [
                'roi_percent_monthly' => (string) $inv->roi_percent_monthly,
                'roi_share_on_claim' => true,
            ],
        );

        app(IncomeAccrualService::class)->addAccrued($inv, $pay);

        $newTotal = bcadd((string) $inv->total_roi_paid_usd, $pay, 2);
        $completed = bccomp($newTotal, $cap, 2) >= 0;

        $inv->forceFill([
            'total_roi_paid_usd' => $newTotal,
            'status' => $completed ? Investment::STATUS_COMPLETED : Investment::STATUS_ACTIVE,
            'next_roi_at' => $completed ? null : $inv->next_roi_at->copy()->addMonth(),
            'holding_completed_at' => $completed
                ? ($inv->holding_completed_at ?? now())
                : $inv->holding_completed_at,
        ])->save();
    }
}
