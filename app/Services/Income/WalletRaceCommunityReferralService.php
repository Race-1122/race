<?php

namespace App\Services\Income;

use App\Models\BlockchainEngineStake;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\RewardPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Wallet-RACE stakes (RaceWalletRaceStake) do not emit CommunityReferralPaid on-chain.
 * Pay L1–L10 community referral in Laravel when a qualifying ($50+) wallet_race stake is indexed.
 */
class WalletRaceCommunityReferralService
{
    public const REFERENCE_TYPE = 'blockchain_engine_stake';

    public function __construct(
        protected LedgerWriter $ledger,
        protected ReferralTree $tree,
    ) {}

    /**
     * @return int Number of ledger rows created
     */
    public function payForStake(BlockchainEngineStake $stake): int
    {
        if (! Schema::hasTable('ledger_entries')) {
            return 0;
        }

        if (strtolower((string) $stake->source_type) !== BlockchainEngineStake::SOURCE_WALLET_RACE
            && strtolower((string) $stake->source_type) !== 'wallet_race') {
            return 0;
        }

        if ($stake->user_id === null || (int) $stake->user_id <= 0) {
            return 0;
        }

        $principal = number_format((float) $stake->principal_usdt, 2, '.', '');
        if (! RewardPlan::isQualifyingParticipationAmount($principal)) {
            return 0;
        }

        if ($this->alreadyPaid((int) $stake->id)) {
            return 0;
        }

        $investor = User::query()->find((int) $stake->user_id);
        if (! $investor || $investor->referred_by === null) {
            return 0;
        }

        return (int) DB::transaction(function () use ($stake, $investor, $principal) {
            // Re-check under lock of first ancestor write path.
            if ($this->alreadyPaid((int) $stake->id)) {
                return 0;
            }

            $ancestor = User::query()->find($investor->referred_by);
            $depth = 1;
            $paid = 0;

            while ($ancestor && $depth <= 10) {
                $pct = RewardPlan::communityReferralPercentForLevel($depth);
                if (
                    $pct !== null
                    && $pct > 0
                    && $this->tree->qualifiesForParticipationLevelPayout($ancestor, $depth)
                ) {
                    $amount = bcmul($principal, bcdiv((string) $pct, '100', 6), 2);
                    if (bccomp($amount, '0', 2) > 0) {
                        $this->ledger->record(
                            $ancestor,
                            LedgerEntry::TYPE_COMMUNITY_REFERRAL,
                            $amount,
                            self::REFERENCE_TYPE,
                            (int) $stake->id,
                            [
                                'level' => $depth,
                                'percent' => $pct,
                                'from_user_id' => $investor->id,
                                'from_member_number' => $investor->member_number,
                                'tx_hash' => strtolower((string) $stake->tx_hash),
                                'principal_usdt' => $principal,
                                'wallet_race_community_referral' => true,
                                'note' => 'Wallet-RACE stake community referral',
                            ],
                        );
                        $paid++;
                    }
                }

                $ancestor = $ancestor->referred_by
                    ? User::query()->find($ancestor->referred_by)
                    : null;
                $depth++;
            }

            if ($paid > 0) {
                Log::info('WalletRaceCommunityReferral paid', [
                    'stake_id' => $stake->id,
                    'from_user_id' => $investor->id,
                    'rows' => $paid,
                    'principal' => $principal,
                ]);
            }

            return $paid;
        });
    }

    /**
     * Backfill missed wallet_race referrals (idempotent).
     *
     * @return array{scanned: int, paid_stakes: int, rows: int}
     */
    public function backfill(?int $limit = 200): array
    {
        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return ['scanned' => 0, 'paid_stakes' => 0, 'rows' => 0];
        }

        $q = BlockchainEngineStake::query()
            ->where('source_type', BlockchainEngineStake::SOURCE_WALLET_RACE)
            ->whereNotNull('user_id')
            ->where('principal_usdt', '>=', RewardPlan::participationQualifyingMinUsd())
            ->orderBy('id');

        if ($limit !== null && $limit > 0) {
            $q->limit($limit);
        }

        $scanned = 0;
        $paidStakes = 0;
        $rows = 0;

        foreach ($q->get() as $stake) {
            $scanned++;
            $n = $this->payForStake($stake);
            if ($n > 0) {
                $paidStakes++;
                $rows += $n;
            }
        }

        return ['scanned' => $scanned, 'paid_stakes' => $paidStakes, 'rows' => $rows];
    }

    private function alreadyPaid(int $stakeId): bool
    {
        return LedgerEntry::query()
            ->where('entry_type', LedgerEntry::TYPE_COMMUNITY_REFERRAL)
            ->where('reference_type', self::REFERENCE_TYPE)
            ->where('reference_id', $stakeId)
            ->exists();
    }
}
