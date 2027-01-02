<?php

namespace App\Console\Commands;

use App\Models\Investment;
use Illuminate\Console\Command;

/**
 * Active stakes with a daily rate but null next_roi_at are invisible to income:pay-roi.
 * That leaves ROI ledger empty and blocks Level-1 ROI sharing for those directs.
 */
class IncomeRepairMissingRoiScheduleCommand extends Command
{
    protected $signature = 'income:repair-missing-roi-schedule
        {--catch-up : Schedule from created_at so the next pay-roi run backfills missed days}
        {--dry-run : Show counts without writing}';

    protected $description = 'Set next_roi_at on active investments that have ROI rates but no schedule (fixes empty ROI ledger).';

    public function handle(): int
    {
        $catchUp = (bool) $this->option('catch-up');
        $dry = (bool) $this->option('dry-run');

        $query = Investment::query()
            ->where('status', Investment::STATUS_ACTIVE)
            ->whereNull('next_roi_at')
            ->whereNotNull('roi_percent_daily')
            ->where('roi_percent_daily', '>', 0);

        $count = (clone $query)->count();
        if ($count === 0) {
            $this->info('No active investments need an ROI schedule.');

            return self::SUCCESS;
        }

        $this->warn("Found {$count} active investment(s) with null next_roi_at.");
        $this->line($catchUp
            ? 'Mode: catch-up from created_at (missed days will accrue on income:pay-roi).'
            : 'Mode: start from now (no retroactive days; next pay-roi pays one day).');

        if ($dry) {
            $this->comment('Dry-run — no rows updated.');

            return self::SUCCESS;
        }

        $updated = 0;
        $query->orderBy('id')->each(function (Investment $inv) use ($catchUp, &$updated): void {
            $at = $catchUp && $inv->created_at
                ? $inv->created_at->copy()
                : now();

            if ($at->isFuture()) {
                $at = now();
            }

            $inv->forceFill(['next_roi_at' => $at])->save();
            $updated++;
        });

        $this->info("Repaired {$updated} investment(s). Run: php artisan income:pay-roi");

        return self::SUCCESS;
    }
}
