<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Support\BlockchainMode;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Filament\Notifications\Notification;
class DataIncomeJobsPage extends DataBridgePage
{
    protected static ?string $slug = 'income-jobs';

    protected function orchidView(): string
    {
        return 'filament.partials.income-jobs';
    }

protected function pageData(): array
    {
        $blockchainOnly = BlockchainMode::blockchainOnly();
        $today = Carbon::now()->format('Y-m-d');

        return [
            'engine_mode' => $blockchainOnly
                ? __('Blockchain-only — Laravel income jobs are skipped by scheduler. Manual runs still execute if you confirm.')
                : __('Hybrid / Laravel rewards engine — scheduler is active.'),
            'once_per_day_note' => __('Normal cron / normal buttons pay once per calendar day (date + time). Same-day duplicates are skipped.'),
            'roi_schedule' => __('Daily at :time IST (accrual only — user claims manually 07:00–12:00 IST)', [
                'time' => (string) config('income.auto_claim.pay_roi_at', '00:15'),
            ]),
            'emi_schedule' => __('Daily at 02:30'),
            'leadership_schedule' => __('Daily at :time IST (community income release)', [
                'time' => (string) config('income.claim.community_release_at', '12:00'),
            ]),
            'rank11_schedule' => __('Monthly on day 1 at 04:00'),
            'rollover_schedule' => __('Hourly'),
            'testing_note' => __('TESTING ONLY: Force buttons can release income again today. Delete buttons remove today’s cron income so you can re-run. Do not use on live member balances without a backup.'),
            'today_label' => $today,
        ];
    }

    public function runRoi(): RedirectResponse
    {
        return $this->runCommand('income:pay-roi', __('Daily ROI job completed.'));
    }

    public function forceRoi(): RedirectResponse
    {
        return $this->runCommand('income:pay-roi', __('Force ROI (testing) completed.'), ['--force-due' => true]);
    }

    public function runStakeEmis(): RedirectResponse
    {
        return $this->runCommand('income:release-stake-emis', __('Stake EMI release completed.'));
    }

    public function runCommunityLeadership(): RedirectResponse
    {
        return $this->runCommand('income:pay-community-leadership', __('Community Leadership job completed.'));
    }

    public function forceCommunityLeadership(): RedirectResponse
    {
        return $this->runCommand(
            'income:pay-community-leadership',
            __('Force Community Leadership (testing) completed.'),
            ['--force' => true],
        );
    }

    public function runRank11Monthly(): RedirectResponse
    {
        return $this->runCommand(
            'income:pay-community-leadership-rank11-monthly',
            __('Rank 11 monthly royalty job completed.'),
        );
    }

    public function runRollover(): RedirectResponse
    {
        return $this->runCommand('income:rollover-holdings', __('Holding rollover job completed.'));
    }

    public function purgeTodayLeadership(): RedirectResponse
    {
        $today = Carbon::now()->format('Y-m-d');

        return $this->runCommand(
            'income:purge-cron-day',
            __('Deleted today’s Community Leadership income.'),
            [
                '--date' => $today,
                '--types' => 'leadership',
                '--yes' => true,
            ],
        );
    }

    public function purgeTodayRoi(): RedirectResponse
    {
        $today = Carbon::now()->format('Y-m-d');

        return $this->runCommand(
            'income:purge-cron-day',
            __('Deleted today’s ROI income.'),
            [
                '--date' => $today,
                '--types' => 'roi',
                '--yes' => true,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function runCommand(string $command, string $successPrefix, array $parameters = []): RedirectResponse
    {
        try {
            Artisan::call($command, $parameters);
            $output = trim((string) Artisan::output());
            Notification::make()->title($successPrefix.($output !== '' ? ' '.$output : ''))->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title(__('Job failed: :message', ['message' => $e->getMessage()]))->send();
        }

        return redirect(static::getUrl());
    }
}
