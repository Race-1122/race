<?php

namespace App\Console\Commands;

use App\Models\BlockchainEngineStake;
use App\Models\StakeMintClaim;
use App\Models\User;
use App\Services\Income\StakeMintClaimService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Catch-up ONLY for members who missed 04:00 IST daily staking claim.
 * Does NOT run global income:pay-roi-sharing (would touch other users).
 * L1 share is paid inside stake-mint claim (idempotent per claim id).
 */
class IncomeCatchUpMissedDailyCommand extends Command
{
    protected $signature = 'income:catch-up-missed-daily
        {--period= : IST date YYYY-MM-DD (default: today IST)}
        {--from-audit : Prefer miss_claim_share JSON then missed_staking JSON for the period}
        {--user=* : Limit to these user ids (still must be missers if --from-audit)}
        {--force : Run even if Go-live is OFF}
        {--dry-run : List only}';

    protected $description = 'Pay missed daily staking ONLY for listed missers; no global ROI double.';

    public function handle(StakeMintClaimService $claims): int
    {
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $period = (string) ($this->option('period') ?: now($tz)->toDateString());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $period)) {
            $this->error('Invalid --period; use YYYY-MM-DD');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $userIds = collect($this->option('user'))->filter()->map(fn ($id) => (int) $id)->values();

        if ($this->option('from-audit')) {
            $fromAudit = $this->loadMissUserIdsFromAudit($period);
            if ($fromAudit === null) {
                return self::FAILURE;
            }
            $userIds = $userIds->isEmpty() ? $fromAudit : $userIds->intersect($fromAudit)->values();
        } elseif ($userIds->isEmpty()) {
            $userIds = $this->computeMissedUserIds($period, $tz);
        }

        $userIds = $userIds->unique()->sort()->values();
        $this->info("period_ist={$period} miss_users_only={$userIds->count()} dry=".($dry ? '1' : '0'));
        $this->comment('No global roi-sharing sweep — share pays only for new claims of these users.');

        if ($userIds->isEmpty()) {
            $this->warn('No missed users.');

            return self::SUCCESS;
        }

        $anchor = Carbon::parse($period.' 04:05:00', $tz);
        Carbon::setTestNow($anchor);

        $ok = 0;
        $claimCount = 0;
        $usdt = '0.0000';
        $skipped = 0;
        $fail = 0;

        try {
            foreach ($userIds as $uid) {
                $user = User::query()->find($uid);
                if (! $user || $user->is_blocked) {
                    $skipped++;
                    $this->line("skip blocked/missing user={$uid}");

                    continue;
                }

                if ($dry) {
                    $this->line("dry-run user={$uid} member=".($user->member_number ?? '-'));
                    $ok++;

                    continue;
                }

                try {
                    $out = $claims->autoClaimUser($user, ['force' => $force]);
                    $claimCount += $out['claims'];
                    $usdt = bcadd($usdt, $out['usdt'], 4);
                    if ($out['claims'] > 0) {
                        $ok++;
                        $this->info("user={$uid} claims={$out['claims']} usdt={$out['usdt']}");
                    } else {
                        $skipped++;
                        $this->line("user={$uid} already paid / nothing due skipped={$out['skipped']}");
                    }
                    foreach ($out['errors'] as $err) {
                        $fail++;
                        $this->warn("user={$uid} {$err}");
                    }
                } catch (\Throwable $e) {
                    $fail++;
                    $this->warn("user={$uid} ".$e->getMessage());
                }
            }
        } finally {
            Carbon::setTestNow();
        }

        $this->info("catch-up done ok={$ok} claims={$claimCount} usdt={$usdt} skipped={$skipped} fail={$fail}");
        $this->comment("Idempotency: meta.period={$period}; claim-id share refs; tomorrow cron = new period.");

        return self::SUCCESS;
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>|null
     */
    protected function loadMissUserIdsFromAudit(string $period)
    {
        $paths = [
            storage_path('app/income_audits/miss_claim_share_'.$period.'.json'),
            storage_path('app/income_audits/missed_staking_'.$period.'.json'),
        ];
        foreach ($paths as $path) {
            if (! is_file($path)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($path), true) ?: [];
            $ids = $data['daily_claim']['miss_user_ids']
                ?? collect($data['miss_by_member'] ?? [])->pluck('user_id')->all();

            return collect($ids)->map(fn ($id) => (int) $id)->unique()->values();
        }

        $this->error('Audit file missing. Run: php scripts/_audit_claim_and_share_miss.php');

        return null;
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    protected function computeMissedUserIds(string $period, string $tz)
    {
        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return collect();
        }

        $startUtc = Carbon::parse($period.' 00:00:00', $tz)->utc();
        $endUtc = Carbon::parse($period.' 23:59:59', $tz)->utc();

        $open = BlockchainEngineStake::query()
            ->where('withdrawn', false)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->where('principal_usdt', '>', 0)
            ->where('daily_rate_bps', '>', 0)
            ->get(['user_id', 'stake_index']);

        $paid = StakeMintClaim::query()
            ->where('status', StakeMintClaim::STATUS_COMPLETED)
            ->where(function ($q) use ($period, $startUtc, $endUtc) {
                $q->where('meta->period', $period)
                    ->orWhereBetween('created_at', [$startUtc, $endUtc]);
            })
            ->where(function ($q) {
                $q->whereNull('meta->overlay_compound_daily')
                    ->orWhere('meta->overlay_compound_daily', false)
                    ->orWhere('meta->overlay_compound_daily', 0);
            })
            ->get(['user_id', 'stake_index'])
            ->mapWithKeys(fn ($c) => [((int) $c->user_id).':'.((int) $c->stake_index) => true]);

        $miss = [];
        foreach ($open as $row) {
            $key = ((int) $row->user_id).':'.((int) $row->stake_index);
            if (! isset($paid[$key])) {
                $miss[(int) $row->user_id] = true;
            }
        }

        return collect(array_keys($miss));
    }
}
