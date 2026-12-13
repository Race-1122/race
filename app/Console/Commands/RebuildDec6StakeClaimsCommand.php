<?php

namespace App\Console\Commands;

use App\Models\IncomeWalletTransaction;
use App\Models\LedgerEntry;
use App\Models\StakeMintAdvance;
use App\Models\StakeMintClaim;
use App\Models\User;
use App\Models\UserWallet;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Remove 6 Dec 2026 daily staking claims and the ROI share they created,
 * then credit the same period again from the synced participation principal.
 */
class RebuildDec6StakeClaimsCommand extends Command
{
    protected $signature = 'stake-mint:rebuild-dec6';

    protected $description = 'Reverse 6 Dec 2026 daily staking income and regenerate it at 04:05 IST.';

    public function handle(): int
    {
        $period = '2026-12-06';

        $claims = StakeMintClaim::query()
            ->where('status', StakeMintClaim::STATUS_COMPLETED)
            ->where('meta->period', $period)
            ->get();

        $claimIds = $claims->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ledgers = LedgerEntry::query()
            ->where('entry_type', LedgerEntry::TYPE_AFFILIATE_NETWORK_ROI)
            ->where('reference_type', 'stake_mint_claim')
            ->whereIn('reference_id', $claimIds === [] ? [0] : $claimIds)
            ->get();

        $this->info('claims '.$claims->count().' usd '.number_format((float) $claims->sum('usdt_amount'), 4, '.', ''));
        $this->info('roi_rows '.$ledgers->count().' usd '.number_format((float) $ledgers->sum('amount_usd'), 4, '.', ''));

        DB::transaction(function () use ($claims, $ledgers, $claimIds, $period) {
            $balanceCut = [];
            foreach ($ledgers as $entry) {
                $uid = (int) $entry->user_id;
                $balanceCut[$uid] = bcadd($balanceCut[$uid] ?? '0', (string) $entry->amount_usd, 4);
            }
            foreach ($balanceCut as $uid => $amount) {
                $user = User::query()->whereKey($uid)->lockForUpdate()->first();
                if ($user) {
                    $next = bcsub((string) $user->balance_usd, $amount, 4);
                    if (bccomp($next, '0', 4) < 0) {
                        $next = '0';
                    }
                    $user->forceFill(['balance_usd' => number_format((float) $next, 2, '.', '')])->save();
                }
                $wallet = UserWallet::query()->where('user_id', $uid)->lockForUpdate()->first();
                if ($wallet) {
                    $next = bcsub((string) $wallet->balance_usd, $amount, 4);
                    if (bccomp($next, '0', 4) < 0) {
                        $next = '0';
                    }
                    $wallet->forceFill(['balance_usd' => number_format((float) $next, 2, '.', '')])->save();
                }
            }

            $sourceRefs = [];
            $idempotency = [];
            foreach ($claimIds as $id) {
                $sourceRefs[] = 'stake_mint_claim:'.$id;
                $sourceRefs[] = 'overlay_compound_daily:'.$id;
                $idempotency[] = 'stake_mint_claim:'.$id;
                $idempotency[] = 'overlay_compound_daily:'.$id;
            }
            foreach ($ledgers as $entry) {
                $idempotency[] = 'ledger_entry:'.$entry->id;
            }
            foreach ($claims as $claim) {
                $rowId = (int) (is_array($claim->meta) ? ($claim->meta['stake_row_id'] ?? 0) : 0);
                if ($rowId > 0) {
                    $idempotency[] = 'dust_daily_claim:'.$period.':'.$rowId;
                }
                $idempotency[] = 'overlay_compound_daily:'.$claim->user_id.':'.$claim->stake_index.':'.$period;
            }

            $deletedWallet = 0;
            if ($sourceRefs !== [] || $idempotency !== []) {
                $deletedWallet = IncomeWalletTransaction::query()
                    ->where(function ($q) use ($sourceRefs, $idempotency) {
                        $q->whereIn('source_reference', $sourceRefs)
                            ->orWhereIn('idempotency_key', $idempotency);
                    })
                    ->delete();
            }
            $this->info('wallet_rows_deleted '.$deletedWallet);

            foreach ($claims as $claim) {
                $overlay = (bool) (is_array($claim->meta) ? ($claim->meta['overlay_compound_daily'] ?? false) : false);
                if ($overlay) {
                    continue;
                }
                $adv = StakeMintAdvance::query()
                    ->where('user_id', $claim->user_id)
                    ->where('stake_index', $claim->stake_index)
                    ->lockForUpdate()
                    ->first();
                if ($adv === null) {
                    continue;
                }
                $days = max(0, (int) $adv->days_outstanding - (int) $claim->days);
                $usdt = bcsub((string) $adv->usdt_outstanding, (string) $claim->usdt_amount, 8);
                $race = bcsub((string) $adv->race_minted_total, (string) $claim->race_amount, 8);
                if (bccomp($usdt, '0', 8) < 0) {
                    $usdt = '0';
                }
                if (bccomp($race, '0', 8) < 0) {
                    $race = '0';
                }
                $adv->forceFill([
                    'days_outstanding' => $days,
                    'usdt_outstanding' => $usdt,
                    'race_minted_total' => $race,
                ])->save();
            }

            if ($ledgers->isNotEmpty()) {
                LedgerEntry::query()->whereIn('id', $ledgers->pluck('id'))->delete();
            }
            if ($claimIds !== []) {
                StakeMintClaim::query()->whereIn('id', $claimIds)->delete();
            }
        });

        $affected = $claims->pluck('user_id')->merge($ledgers->pluck('user_id'))->unique()->values();
        foreach ($affected as $uid) {
            $sum = DB::table('income_wallet_transactions')
                ->where('user_id', $uid)
                ->where('status', 'posted')
                ->selectRaw("IFNULL(SUM(CASE WHEN direction='credit' THEN amount WHEN direction='debit' THEN -amount ELSE 0 END),0) AS bal")
                ->value('bal');
            UserWallet::query()->where('user_id', $uid)->update([
                'virtual_balance_usd' => number_format((float) $sum, 4, '.', ''),
            ]);
        }

        $this->info('reversed');

        Carbon::setTestNow(Carbon::parse($period.' 04:05:00', 'Asia/Kolkata'));
        Artisan::call('stake-mint:auto-claim', ['--force' => true]);
        $this->line(Artisan::output());
        Carbon::setTestNow();

        $newUsd = StakeMintClaim::query()
            ->where('status', StakeMintClaim::STATUS_COMPLETED)
            ->where('meta->period', $period)
            ->sum('usdt_amount');
        $newCount = StakeMintClaim::query()
            ->where('status', StakeMintClaim::STATUS_COMPLETED)
            ->where('meta->period', $period)
            ->count();
        $this->info('new_claims '.$newCount.' usd '.number_format((float) $newUsd, 4, '.', ''));

        return self::SUCCESS;
    }
}
