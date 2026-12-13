<?php

namespace App\Console\Commands;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remove the 4 Dec 2026 22:45 UTC accrued-ROI auto-claim batch from every member.
 */
class RemoveDec4AccruedClaimCommand extends Command
{
    protected $signature = 'income:remove-dec4-accrued-claim';

    protected $description = 'Remove the 4 Dec 10:45 pm accrued staking claim from all member wallets.';

    public function handle(): int
    {
        $rows = LedgerEntry::query()
            ->where('entry_type', LedgerEntry::TYPE_INCOME_CLAIM)
            ->where('reference_type', 'investment')
            ->whereRaw('UNIX_TIMESTAMP(created_at) BETWEEN 1796404500 AND 1796404510')
            ->where('meta->source', 'cron_income_auto_claim')
            ->get();

        if ($rows->isEmpty()) {
            $this->info('nothing_to_remove');

            return self::SUCCESS;
        }

        $this->info('rows '.$rows->count().' users '.$rows->pluck('user_id')->unique()->count().' usd '.number_format((float) $rows->sum('amount_usd'), 4, '.', ''));

        DB::transaction(function () use ($rows) {
            $cut = [];
            foreach ($rows as $entry) {
                $uid = (int) $entry->user_id;
                $cut[$uid] = bcadd($cut[$uid] ?? '0', (string) $entry->amount_usd, 4);
            }

            foreach ($cut as $uid => $amount) {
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

            $keys = $rows->map(fn (LedgerEntry $entry) => 'ledger_entry:'.$entry->id)->all();
            $deleted = DB::table('income_wallet_transactions')->whereIn('idempotency_key', $keys)->delete();
            $this->info('wallet_rows_deleted '.$deleted);

            LedgerEntry::query()->whereIn('id', $rows->pluck('id'))->delete();
        });

        $userIds = $rows->pluck('user_id')->unique()->values();
        foreach ($userIds as $uid) {
            $sum = DB::table('income_wallet_transactions')
                ->where('user_id', $uid)
                ->where('status', 'posted')
                ->selectRaw("IFNULL(SUM(CASE WHEN direction='credit' THEN amount WHEN direction='debit' THEN -amount ELSE 0 END),0) AS bal")
                ->value('bal');
            UserWallet::query()->where('user_id', $uid)->update([
                'virtual_balance_usd' => number_format((float) $sum, 4, '.', ''),
            ]);
        }

        $left = LedgerEntry::query()
            ->where('entry_type', LedgerEntry::TYPE_INCOME_CLAIM)
            ->where('reference_type', 'investment')
            ->whereRaw('UNIX_TIMESTAMP(created_at) BETWEEN 1796404500 AND 1796404510')
            ->count();
        $this->info('remaining '.$left);

        return self::SUCCESS;
    }
}
