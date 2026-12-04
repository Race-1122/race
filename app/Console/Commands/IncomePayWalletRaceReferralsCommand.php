<?php

namespace App\Console\Commands;

use App\Models\BlockchainEngineStake;
use App\Services\Income\WalletRaceCommunityReferralService;
use Illuminate\Console\Command;

class IncomePayWalletRaceReferralsCommand extends Command
{
    protected $signature = 'income:pay-wallet-race-referrals
        {--stake= : Pay only this blockchain_engine_stakes.id}
        {--limit=500 : Max stakes to scan when backfilling}
        {--dry-run : Report only}';

    protected $description = 'Pay missed L1–L10 community referral for qualifying Wallet-RACE stakes ($50+)';

    public function handle(WalletRaceCommunityReferralService $service): int
    {
        if ($this->option('stake')) {
            $stake = BlockchainEngineStake::query()->find((int) $this->option('stake'));
            if (! $stake) {
                $this->error('Stake not found.');

                return self::FAILURE;
            }
            if ($this->option('dry-run')) {
                $this->info("dry-run stake_id={$stake->id} principal={$stake->principal_usdt} user_id={$stake->user_id}");

                return self::SUCCESS;
            }
            $n = $service->payForStake($stake);
            $this->info("Paid ledger rows={$n} for stake_id={$stake->id}");

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $min = \App\Support\RewardPlan::participationQualifyingMinUsd();
            $count = BlockchainEngineStake::query()
                ->where('source_type', BlockchainEngineStake::SOURCE_WALLET_RACE)
                ->whereNotNull('user_id')
                ->where('principal_usdt', '>=', $min)
                ->count();
            $this->info("dry-run qualifying wallet_race stakes={$count}");

            return self::SUCCESS;
        }

        $result = $service->backfill((int) $this->option('limit'));
        $this->info('scanned='.$result['scanned'].' paid_stakes='.$result['paid_stakes'].' rows='.$result['rows']);

        return self::SUCCESS;
    }
}
