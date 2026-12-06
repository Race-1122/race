<?php

namespace App\Services\Income;

use App\Models\CommunityLeadershipDailyHold;
use App\Models\Investment;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\RewardPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class CommunityLeadershipService
{
    public function __construct(
        protected ReferralTree $tree,
    ) {}

    public function selfActiveHoldUsd(int $userId): string
    {
        $qualifyingMin = number_format(RewardPlan::participationQualifyingMinUsd(), 2, '.', '');

        $sum = Investment::query()
            ->where('user_id', $userId)
            ->where('status', Investment::STATUS_ACTIVE)
            ->where('amount_usd', '>=', $qualifyingMin)
            ->sum('amount_usd');

        return number_format((float) $sum, 2, '.', '');
    }

    public function downlineTeamVolumeUsd(int $userId): string
    {
        // Generation / leadership: full referral tree, no fixed level cap.
        return $this->tree->downlineInvestmentVolumeUsd($userId, true);
    }

    /**
     * Sum of daily ROI (USD) from all active downline participation stakes (unlimited depth).
     */
    public function downlineTeamDailyRoiUsd(int $userId): string
    {
        $ids = $this->tree->allReferralDescendantIds($userId);
        if ($ids === []) {
            return '0.00';
        }

        return $this->sumDailyRoiForUserIds($ids);
    }

    public function qualifiedDirectCount(int $userId): int
    {
        return $this->tree->participationDirectCount($userId);
    }

    public function leadershipActivated(int $userId): bool
    {
        return $this->qualifiedDirectCount($userId) >= RewardPlan::communityLeadershipMinDirects();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function qualifyingRankRow(int $userId, ?string $selfHoldUsd = null): ?array
    {
        if (! $this->leadershipActivated($userId)) {
            return null;
        }

        $selfHoldUsd ??= $this->selfActiveHoldUsd($userId);
        $team = $this->downlineTeamVolumeUsd($userId);
        $directs = $this->qualifiedDirectCount($userId);
        $current = null;

        foreach (RewardPlan::communityLeadershipRanks() as $row) {
            $needSelf = number_format((float) ($row['self_hold_usd'] ?? 0), 2, '.', '');
            $needTeam = number_format((float) ($row['team_volume_usd'] ?? 0), 2, '.', '');
            $needDirect = (int) ($row['direct_required'] ?? 0);

            if (
                bccomp($selfHoldUsd, $needSelf, 2) >= 0
                && bccomp($team, $needTeam, 2) >= 0
                && $directs >= $needDirect
            ) {
                $current = $row;
            }
        }

        return $current;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function qualifyingRankRows(int $userId, string $selfHoldUsd): array
    {
        if (! $this->leadershipActivated($userId)) {
            return [];
        }

        $team = $this->downlineTeamVolumeUsd($userId);
        $directs = $this->qualifiedDirectCount($userId);
        $out = [];

        foreach (RewardPlan::communityLeadershipRanks() as $row) {
            $needSelf = number_format((float) ($row['self_hold_usd'] ?? 0), 2, '.', '');
            $needTeam = number_format((float) ($row['team_volume_usd'] ?? 0), 2, '.', '');
            $needDirect = (int) ($row['direct_required'] ?? 0);

            if (
                bccomp($selfHoldUsd, $needSelf, 2) >= 0
                && bccomp($team, $needTeam, 2) >= 0
                && $directs >= $needDirect
            ) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Share of downline daily ROI that falls inside this rank's fixed team-business limit.
     * L1 cap $2,000 with $2,500 team volume counts 2,000/2,500 of the staking ROI.
     *
     * @param  array<string, mixed>  $rank
     */
    private function fixedTeamVolumeRatio(int $leaderId, array $rank): string
    {
        $cap = number_format((float) ($rank['team_volume_usd'] ?? 0), 2, '.', '');
        $actual = $this->downlineTeamVolumeUsd($leaderId);
        if (bccomp($cap, '0', 2) <= 0 || bccomp($actual, '0', 2) <= 0) {
            return '0.00000000';
        }
        if (bccomp($actual, $cap, 2) <= 0) {
            return '1.00000000';
        }

        return bcdiv($cap, $actual, 8);
    }

    public function estimatedDailyPayUsd(string $teamDailyRoiUsd, ?array $rankRow): string
    {
        if ($rankRow === null) {
            return '0.00';
        }

        $pct = (float) ($rankRow['reward_percent'] ?? 0);
        if ($pct <= 0 || bccomp($teamDailyRoiUsd, '0', 2) <= 0) {
            return '0.00';
        }

        return $this->amountFromPercent($teamDailyRoiUsd, $pct);
    }

    /**
     * Daily leadership payout using per-leg generation gap, compression, and same-rank rules.
     *
     * @return array{
     *     total: string,
     *     generation_gap_usd: string,
     *     compression_usd: string,
     *     same_rank_usd: string,
     *     legs: list<array<string, mixed>>
     * }
     */
    public function calculateLeaderDailyPayout(int $leaderId, ?array $context = null): array
    {
        $context ??= $this->buildPayoutContext();
        $rank = $context['qual_rank'][$leaderId] ?? null;

        if ($rank === null) {
            return $this->emptyPayout();
        }

        $leaderPct = (float) ($rank['reward_percent'] ?? 0);
        if ($leaderPct <= 0) {
            return $this->emptyPayout();
        }

        $leaderLevel = (int) ($rank['level'] ?? 0);
        $volumeRatio = $this->fixedTeamVolumeRatio($leaderId, $rank);
        $rank11 = RewardPlan::communityLeadershipRank11RequiredRank();

        // Rank 11 + direct Rank 11 → daily Rank 11 income stops; Royalty Achievement path.
        if (
            $leaderLevel >= $rank11
            && RewardPlan::communityLeadershipRank11StopDailyWhenTeamHasRank11()
            && $this->hasQualifiedRank11Partner($leaderId, $context)
        ) {
            return array_merge($this->emptyPayout(), [
                'blocked_reason' => 'rank_11_direct_royalty',
            ]);
        }

        $total = '0.00';
        $generationGapUsd = '0.00';
        $compressionUsd = '0.00';
        $sameRankUsd = '0.00';
        $skipLevelUsd = '0.00';
        $legs = [];

        foreach ($context['children'][$leaderId] ?? [] as $legRootId) {
            $legRoi = bcmul((string) ($context['subtree_daily_roi'][$legRootId] ?? '0.00'), $volumeRatio, 2);
            if (bccomp($legRoi, '0', 2) <= 0) {
                continue;
            }

            $highest = $context['highest_qualified_in_subtree'][$legRootId] ?? null;
            $legAmount = '0.00';
            $allocation = 'none';

            if ($highest === null) {
                $legAmount = $this->amountFromPercent($legRoi, $leaderPct);
                $allocation = 'compression';
                $compressionUsd = bcadd($compressionUsd, $legAmount, 2);
            } else {
                $highestPct = (float) ($highest['reward_percent'] ?? 0);
                $gap = $leaderPct - $highestPct;

                if ($gap > 0) {
                    $legAmount = $this->amountFromPercent($legRoi, $gap);
                    $allocation = 'generation_gap';
                    $generationGapUsd = bcadd($generationGapUsd, $legAmount, 2);
                } elseif ($gap === 0.0) {
                    $blockFrom = RewardPlan::communityLeadershipSameRankBlockFromRank();
                    $allowUpTo = RewardPlan::communityLeadershipSameRankAllowPercentUpToRank();

                    // Rank 2–11: same-rank in team → $0 on this leg until you qualify next rank.
                    if ($leaderLevel >= $blockFrom) {
                        $allocation = 'same_rank_blocked';
                        $legs[] = [
                            'leg_root_user_id' => $legRootId,
                            'leg_daily_roi_usd' => $legRoi,
                            'allocation' => $allocation,
                            'amount_usd' => '0.00',
                            'highest_qualified_user_id' => $highest['user_id'] ?? null,
                            'highest_qualified_level' => $highest['level'] ?? null,
                            'highest_qualified_percent' => isset($highest['reward_percent']) ? (float) $highest['reward_percent'] : null,
                        ];
                        continue;
                    }

                    // Rank 1: 1 same-rank → 5% same_rank; 2+ same-rank → skip-level %.
                    if ($leaderLevel >= 1 && $leaderLevel <= $allowUpTo) {
                        $sameRankCount = $this->countSameRankQualifiedInLegSubtree(
                            $legRootId,
                            $leaderPct,
                            $context,
                        );
                        $maxSameRank = RewardPlan::communityLeadershipSameRankMaxPerLineage();

                        if ($sameRankCount >= 1 && $sameRankCount <= $maxSameRank) {
                            $sameRankPct = RewardPlan::communityLeadershipSameRankPercent();
                            $legAmount = $this->amountFromPercent($legRoi, $sameRankPct);
                            $allocation = 'same_rank';
                            $sameRankUsd = bcadd($sameRankUsd, $legAmount, 2);
                        } elseif ($sameRankCount > $maxSameRank) {
                            $skipPct = RewardPlan::communityLeadershipSkipLevelPercent();
                            $legAmount = $this->amountFromPercent($legRoi, $skipPct);
                            $allocation = 'skip_level';
                            $skipLevelUsd = bcadd($skipLevelUsd, $legAmount, 2);
                        }
                    }
                }
            }

            if (bccomp($legAmount, '0', 2) > 0) {
                $total = bcadd($total, $legAmount, 2);
                $legs[] = [
                    'leg_root_user_id' => $legRootId,
                    'leg_daily_roi_usd' => $legRoi,
                    'allocation' => $allocation,
                    'amount_usd' => $legAmount,
                    'highest_qualified_user_id' => $highest['user_id'] ?? null,
                    'highest_qualified_level' => $highest['level'] ?? null,
                    'highest_qualified_percent' => isset($highest['reward_percent']) ? (float) $highest['reward_percent'] : null,
                ];
            }
        }

        return [
            'total' => $total,
            'generation_gap_usd' => $generationGapUsd,
            'compression_usd' => $compressionUsd,
            'same_rank_usd' => $sameRankUsd,
            'skip_level_usd' => $skipLevelUsd,
            'legs' => $legs,
        ];
    }

    /**
     * @return array{
     *     qual_rank: array<int, array<string, mixed>|null>,
     *     children: array<int, list<int>>,
     *     subtree_daily_roi: array<int, string>,
     *     highest_qualified_in_subtree: array<int, array<string, mixed>|null>
     * }
     */
    public function buildPayoutContext(): array
    {
        $users = User::query()
            ->where('is_blocked', false)
            ->get(['id', 'referred_by']);

        $children = [];
        $qualRank = [];
        $ownDailyRoi = [];

        foreach ($users as $user) {
            $userId = (int) $user->id;
            $qualRank[$userId] = $this->qualifyingRankRow($userId);
            $ownDailyRoi[$userId] = $this->dailyRoiUsdForUser($userId);

            if ($user->referred_by) {
                $children[(int) $user->referred_by][] = $userId;
            }
        }

        $subtreeDailyRoi = [];
        $highestQualifiedInSubtree = [];
        $visited = [];

        $computeSubtree = function (int $userId) use (
            &$computeSubtree,
            &$visited,
            $children,
            $ownDailyRoi,
            $qualRank,
            &$subtreeDailyRoi,
            &$highestQualifiedInSubtree,
        ): void {
            if (isset($visited[$userId])) {
                return;
            }

            $visited[$userId] = true;
            $subtreeTotal = $ownDailyRoi[$userId] ?? '0.00';
            $best = $this->rankWithUserId($userId, $qualRank[$userId] ?? null);

            foreach ($children[$userId] ?? [] as $childId) {
                $computeSubtree($childId);
                $subtreeTotal = bcadd($subtreeTotal, $subtreeDailyRoi[$childId] ?? '0.00', 8);
                $childBest = $highestQualifiedInSubtree[$childId] ?? null;

                if ($childBest !== null && ($best === null || (float) $childBest['reward_percent'] > (float) $best['reward_percent'])) {
                    $best = $childBest;
                }
            }

            $subtreeDailyRoi[$userId] = number_format((float) $subtreeTotal, 2, '.', '');
            $highestQualifiedInSubtree[$userId] = $best;
        };

        foreach (array_keys($qualRank) as $userId) {
            $computeSubtree((int) $userId);
        }

        return [
            'qual_rank' => $qualRank,
            'children' => $children,
            'subtree_daily_roi' => $subtreeDailyRoi,
            'highest_qualified_in_subtree' => $highestQualifiedInSubtree,
        ];
    }

    /**
     * @return array<int, array{
     *     user: User,
     *     rank: array<string, mixed>,
     *     payout: array<string, mixed>
     * }>
     */
    public function calculateAllDailyPayouts(?array $context = null): array
    {
        $context ??= $this->buildPayoutContext();
        $userIds = array_keys(array_filter(
            $context['qual_rank'],
            static fn (?array $rank): bool => $rank !== null,
        ));

        if ($userIds === []) {
            return [];
        }

        $users = User::query()->whereIn('id', $userIds)->get()->keyBy('id');
        $payouts = [];

        foreach ($userIds as $userId) {
            $payout = $this->calculateLeaderDailyPayout((int) $userId, $context);
            if (bccomp($payout['total'], '0', 2) <= 0) {
                continue;
            }

            $user = $users->get($userId);
            if (! $user) {
                continue;
            }

            $payouts[(int) $userId] = [
                'user' => $user,
                'rank' => $context['qual_rank'][$userId],
                'payout' => $payout,
            ];
        }

        return $payouts;
    }

    /**
     * @return array<string, mixed>
     */
    public function pagePropsFor(User $user): array
    {
        $self = $this->selfActiveHoldUsd($user->id);
        $team = $this->downlineTeamVolumeUsd($user->id);
        $teamDailyRoi = $this->downlineTeamDailyRoiUsd($user->id);
        $directs = $this->qualifiedDirectCount($user->id);
        $current = $this->qualifyingRankRow($user->id, $self);
        $ranks = RewardPlan::communityLeadershipRanks();
        // Do NOT call buildPayoutContext() here — full-network walk times out on live UI.
        // Cron payout still uses the full context; member pages use a simple ROI × % estimate.
        $rank11 = RewardPlan::communityLeadershipRank11RequiredRank();
        $isRank11 = $current !== null && (int) ($current['level'] ?? 0) >= $rank11;
        // Full network Rank-11 partner scan needs buildPayoutContext — skip on member UI.
        $hasTeamRank11 = false;
        $dailyBlockedByTeamRank11 = false;

        $simpleEstimate = $current !== null
            ? $this->dailyPayoutUsdForLeader((int) $user->id)
            : '0.00';

        $ladder = [];
        foreach ($ranks as $row) {
            $needSelf = (float) ($row['self_hold_usd'] ?? 0);
            $needTeam = (float) ($row['team_volume_usd'] ?? 0);
            $needDirect = (int) ($row['direct_required'] ?? 0);
            $selfMet = bccomp($self, number_format($needSelf, 2, '.', ''), 2) >= 0;
            $teamMet = bccomp($team, number_format($needTeam, 2, '.', ''), 2) >= 0;
            $directMet = $directs >= $needDirect;
            $qualified = $selfMet && $teamMet && $directMet && $this->leadershipActivated($user->id);
            $isCurrent = $current && (int) ($row['level'] ?? 0) === (int) ($current['level'] ?? 0);

            $ladder[] = [
                'level' => (int) ($row['level'] ?? 0),
                'required_self_hold_usd' => $needSelf,
                'required_team_volume_usd' => $needTeam,
                'required_directs' => $needDirect,
                'reward_percent' => (float) ($row['reward_percent'] ?? 0),
                'live_self_hold_usd' => (float) $self,
                'live_team_volume_usd' => (float) $team,
                'live_team_daily_roi_usd' => (float) $teamDailyRoi,
                'live_directs' => $directs,
                'qualified' => $qualified,
                'estimated_daily_pay_usd' => (float) ($qualified && $isCurrent ? $simpleEstimate : '0.00'),
                'is_current' => $isCurrent,
            ];
        }

        $last = LedgerEntry::query()
            ->production()
            ->where('user_id', $user->id)
            ->whereIn('entry_type', [
                LedgerEntry::TYPE_COMMUNITY_LEADERSHIP,
                LedgerEntry::TYPE_COMMUNITY_LEADERSHIP_SKIP,
            ])
            ->latest('id')
            ->first(['amount_usd', 'created_at', 'meta']);

        return [
            'program_name' => 'Community Leadership',
            'self_hold_usd' => $self,
            'team_volume_usd' => $team,
            'team_daily_roi_usd' => $teamDailyRoi,
            'qualified_directs' => $directs,
            'leadership_activated' => $this->leadershipActivated($user->id),
            'min_directs_required' => RewardPlan::communityLeadershipMinDirects(),
            'distribution_cycle_hours' => RewardPlan::communityLeadershipCycleHours(),
            'current_rank' => $current,
            'estimated_daily_pay_usd' => (float) $simpleEstimate,
            'estimated_generation_gap_usd' => 0.0,
            'estimated_compression_usd' => 0.0,
            'estimated_same_rank_usd' => 0.0,
            'estimated_skip_level_usd' => 0.0,
            'ladder' => $ladder,
            'rank_11_monthly_bonus' => [
                'enabled' => RewardPlan::communityLeadershipRank11MonthlyBonusEnabled(),
                'required_rank' => RewardPlan::communityLeadershipRank11RequiredRank(),
                'required_team_volume_usd' => RewardPlan::communityLeadershipRank11RequiredTeamVolumeUsd(),
                'reward_usd' => RewardPlan::communityLeadershipRank11MonthlyRewardUsd(),
                'require_team_member_rank_11' => RewardPlan::communityLeadershipRank11RequiresTeamMember(),
                'require_direct_team_member_rank_11' => RewardPlan::communityLeadershipRank11RequiresDirectTeamMember(),
                'stop_daily_when_team_has_rank_11' => RewardPlan::communityLeadershipRank11StopDailyWhenTeamHasRank11(),
                'is_rank_11' => $isRank11,
                'has_team_rank_11' => $hasTeamRank11,
                'daily_blocked_by_team_rank_11' => $dailyBlockedByTeamRank11,
            ],
            'last_payout' => $last ? [
                'amount_usd' => number_format((float) $last->amount_usd, 2, '.', ''),
                'at' => $last->created_at?->toIso8601String(),
                'period' => is_array($last->meta) ? ($last->meta['period'] ?? null) : null,
            ] : null,
            'payout_note' => 'Leadership = staking ROI inside the rank’s fixed team business × rank %. '
                .'Min '.RewardPlan::communityLeadershipMinDirects().' qualified directs. '
                .'24-hour distribution cycle (income:pay-community-leadership). '
                .'Generation gap when downline ranks are lower. '
                .'Same-rank (1 in lineage): '.RewardPlan::communityLeadershipSameRankPercent().'%. '
                .'Skip-level (2+ same rank in lineage): '.RewardPlan::communityLeadershipSkipLevelPercent().'%. '
                .'Rank 2–11 same-rank leg: $0 until you upgrade. '
                .'Solo Rank 11: keep daily 110%. '
                .'Royalty Achievement: you Rank 11 + one DIRECT Rank 11 → daily Rank 11 stops; '
                .'both maintain $10,000,000 full month → up to $'
                .number_format(RewardPlan::communityLeadershipRank11MonthlyRewardUsd(), 0)
                .'/month.',
        ];
    }

    /**
     * Flattened live ledger for /leadership/live-data (not nested under `live`).
     *
     * Intentionally does NOT call buildPayoutContext() — that walks every user and
     * times out on live (blank/black page). Estimates use simple team ROI × rank %.
     *
     * @return array<string, mixed>
     */
    public function liveDataPagePropsFor(User $user): array
    {
        $self = $this->selfActiveHoldUsd($user->id);
        $team = $this->downlineTeamVolumeUsd($user->id);
        $teamDailyRoi = $this->downlineTeamDailyRoiUsd($user->id);
        $directs = $this->qualifiedDirectCount($user->id);
        $current = $this->qualifyingRankRow($user->id, $self);
        $activated = $this->leadershipActivated($user->id);
        $ranks = RewardPlan::communityLeadershipRanks();

        $last = LedgerEntry::query()
            ->production()
            ->where('user_id', $user->id)
            ->whereIn('entry_type', [
                LedgerEntry::TYPE_COMMUNITY_LEADERSHIP,
                LedgerEntry::TYPE_COMMUNITY_LEADERSHIP_SKIP,
            ])
            ->latest('id')
            ->first(['amount_usd', 'created_at', 'meta']);

        $rows = [];
        foreach ($ranks as $row) {
            $needSelf = (float) ($row['self_hold_usd'] ?? 0);
            $needTeam = (float) ($row['team_volume_usd'] ?? 0);
            $needDirects = (int) ($row['direct_required'] ?? 0);
            $rewardPct = (float) ($row['reward_percent'] ?? 0);
            $level = (int) ($row['level'] ?? 0);
            $liveSelf = (float) $self;
            $liveTeam = (float) $team;
            $selfMet = bccomp($self, number_format($needSelf, 2, '.', ''), 2) >= 0;
            $teamMet = bccomp($team, number_format($needTeam, 2, '.', ''), 2) >= 0;
            $directsMet = $directs >= $needDirects;
            $qualified = $selfMet && $teamMet && $directsMet && $activated;
            $isCurrent = $current !== null && (int) ($current['level'] ?? 0) === $level;

            $estimated = '0.00';
            if ($qualified && $isCurrent && $rewardPct > 0) {
                $estimated = $this->dailyPayoutUsdForLeader((int) $user->id);
            }

            $rows[] = [
                'rank_code' => 'L'.$level,
                'network_level' => $level,
                'required_self_hold_usd' => $needSelf,
                'live_self_hold_usd' => $liveSelf,
                'required_team_volume_usd' => $needTeam,
                'live_team_volume_usd' => $liveTeam,
                'required_directs' => $needDirects,
                'live_directs' => $directs,
                'team_volume_percent' => $rewardPct,
                'estimated_earned_usd' => (float) $estimated,
                'self_hold_met' => $selfMet,
                'team_volume_met' => $teamMet,
                'directs_met' => $directsMet,
                'qualified' => $qualified,
                'is_current' => $isCurrent,
            ];
        }

        return [
            'program_name' => 'Community Leadership',
            'team_ranked_members' => $this->teamRankLevelsFor((int) $user->id),
            'live_self_hold_usd' => $self,
            'team_volume_usd' => $team,
            'team_daily_roi_usd' => $teamDailyRoi,
            'qualified_directs' => $directs,
            'rows' => $rows,
            'closing' => [
                'current_period' => $this->currentPeriodKey(),
                'payout_period' => is_array($last?->meta) ? ($last->meta['period'] ?? null) : null,
                'closing_note' => 'Live ledger: self hold, team volume and directs per rank. '
                    .'Estimated daily ≈ team daily ROI × rank % (simplified; full generation-gap runs on payout cron).',
                'self_hold_lapsed' => false,
                'lapse_message' => null,
            ],
        ];
    }

    /**
     * Downline members who hold a leadership rank, once each at their highest rank.
     *
     * @return list<array{member_number: string, level: int, rank: int}>
     */
    public function teamRankLevelsFor(int $userId): array
    {
        $byLevel = [];
        $depthOf = [];
        $activated = [];
        $memberNumber = [];
        $childrenOf = [];
        $parentIds = [$userId];

        for ($depth = 1; $depth <= 100 && count($depthOf) < ReferralTree::UNLIMITED_DEPTH_SAFETY_CAP; $depth++) {
            if ($parentIds === []) {
                break;
            }

            $children = User::query()
                ->whereIn('referred_by', $parentIds)
                ->get(['id', 'member_number', 'referred_by', 'participation_activated_at']);

            if ($children->isEmpty()) {
                break;
            }

            $next = [];
            foreach ($children as $child) {
                $id = (int) $child->id;
                if ($id === $userId || isset($depthOf[$id])) {
                    continue;
                }
                $depthOf[$id] = $depth;
                $memberNumber[$id] = (string) ($child->member_number ?: $id);
                $activated[$id] = $child->participation_activated_at !== null;
                $parent = (int) $child->referred_by;
                $childrenOf[$parent][] = $id;
                $byLevel[$depth][] = $id;
                $next[] = $id;
            }
            $parentIds = $next;
        }

        $ids = array_keys($depthOf);
        if ($ids === []) {
            return [];
        }

        $min = number_format(RewardPlan::participationQualifyingMinUsd(), 2, '.', '');
        $selfHold = Investment::query()
            ->whereIn('user_id', $ids)
            ->where('status', Investment::STATUS_ACTIVE)
            ->where('amount_usd', '>=', $min)
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(amount_usd) as total')
            ->pluck('total', 'user_id');

        $ownVolume = [];
        foreach ($ids as $id) {
            $ownVolume[$id] = 0.0;
        }
        foreach (Investment::query()->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id, SUM(amount_usd) as total')->pluck('total', 'user_id') as $id => $total) {
            $ownVolume[(int) $id] += (float) $total;
        }
        if (Schema::hasTable('blockchain_participations')) {
            foreach (\App\Models\BlockchainParticipation::query()
                ->whereIn('user_id', $ids)
                ->whereNull('investment_id')
                ->groupBy('user_id')
                ->selectRaw('user_id, SUM(principal_usdt) as total')
                ->pluck('total', 'user_id') as $id => $total) {
                $ownVolume[(int) $id] += (float) $total;
            }
        }
        if (Schema::hasTable('blockchain_engine_stakes')) {
            foreach (\App\Models\BlockchainEngineStake::query()
                ->whereIn('user_id', $ids)
                ->where('source_type', \App\Models\BlockchainEngineStake::SOURCE_WALLET_RACE)
                ->where(function ($q) {
                    $q->where('withdrawn', false)->orWhereNull('withdrawn');
                })
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhere('status', '!=', \App\Models\BlockchainEngineStake::STATUS_WITHDRAWN);
                })
                ->groupBy('user_id')
                ->selectRaw('user_id, SUM(principal_usdt) as total')
                ->pluck('total', 'user_id') as $id => $total) {
                $ownVolume[(int) $id] += (float) $total;
            }
        }

        $teamVolume = [];
        $sumTeam = function (int $id) use (&$sumTeam, &$teamVolume, $childrenOf, $ownVolume): float {
            if (isset($teamVolume[$id])) {
                return $teamVolume[$id];
            }
            $sum = 0.0;
            foreach ($childrenOf[$id] ?? [] as $childId) {
                $sum += ($ownVolume[$childId] ?? 0) + $sumTeam($childId);
            }

            return $teamVolume[$id] = $sum;
        };

        $directs = [];
        foreach ($childrenOf as $parent => $childIds) {
            $n = 0;
            foreach ($childIds as $childId) {
                if (! empty($activated[$childId])) {
                    $n++;
                }
            }
            $directs[(int) $parent] = $n;
        }

        $rankRules = RewardPlan::communityLeadershipRanks();
        $rows = [];
        ksort($byLevel);
        foreach ($byLevel as $level => $memberIds) {
            foreach ($memberIds as $id) {
                $self = number_format((float) ($selfHold[$id] ?? 0), 2, '.', '');
                $team = number_format($sumTeam($id), 2, '.', '');
                $direct = (int) ($directs[$id] ?? 0);
                $achieved = 0;
                if ($direct >= RewardPlan::communityLeadershipMinDirects()) {
                    foreach ($rankRules as $rule) {
                        $needSelf = number_format((float) ($rule['self_hold_usd'] ?? 0), 2, '.', '');
                        $needTeam = number_format((float) ($rule['team_volume_usd'] ?? 0), 2, '.', '');
                        $needDirect = (int) ($rule['direct_required'] ?? 0);
                        if (bccomp($self, $needSelf, 2) >= 0 && bccomp($team, $needTeam, 2) >= 0 && $direct >= $needDirect) {
                            $achieved = (int) ($rule['level'] ?? 0);
                        }
                    }
                }
                if ($achieved >= 1 && $achieved <= 11) {
                    $rows[] = [
                        'member_number' => $memberNumber[$id] ?? (string) $id,
                        'level' => (int) $level,
                        'rank' => $achieved,
                    ];
                }
            }
        }

        usort($rows, function (array $a, array $b): int {
            return [$b['rank'], $a['level'], $a['member_number']] <=> [$a['rank'], $b['level'], $b['member_number']];
        });

        return $rows;
    }

    /**
     * Same amount income:pay-community-leadership credits for this leader.
     * Walks only this leader's downline, so the member page does not scan the whole network.
     */
    public function dailyPayoutUsdForLeader(int $leaderId): string
    {
        if (! $this->leadershipActivated($leaderId)) {
            return '0.00';
        }

        return $this->calculateLeaderDailyPayout($leaderId, $this->scopedPayoutContext($leaderId))['total'];
    }

    /**
     * @return array{
     *     qual_rank: array<int, array<string, mixed>|null>,
     *     children: array<int, list<int>>,
     *     subtree_daily_roi: array<int, string>,
     *     highest_qualified_in_subtree: array<int, array<string, mixed>|null>
     * }
     */
    private function scopedPayoutContext(int $leaderId): array
    {
        $volumeChildren = [];
        $payoutChildren = [];
        $activatedDirects = [];
        $ids = [];
        $onPayout = [$leaderId => true];
        $parentIds = [$leaderId];
        $seen = [$leaderId => true];

        for ($depth = 1; $depth <= 100 && count($seen) < ReferralTree::UNLIMITED_DEPTH_SAFETY_CAP; $depth++) {
            if ($parentIds === []) {
                break;
            }

            $batch = User::query()
                ->whereIn('referred_by', $parentIds)
                ->get(['id', 'referred_by', 'is_blocked', 'participation_activated_at']);

            $parentIds = [];
            foreach ($batch as $child) {
                $id = (int) $child->id;
                if ($id === $leaderId || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $parent = (int) $child->referred_by;
                if ($child->participation_activated_at !== null) {
                    $activatedDirects[$parent] = ($activatedDirects[$parent] ?? 0) + 1;
                }
                $volumeChildren[$parent][] = $id;
                $ids[] = $id;
                $parentIds[] = $id;
                if (! $child->is_blocked && ! empty($onPayout[$parent])) {
                    $onPayout[$id] = true;
                    $payoutChildren[$parent][] = $id;
                }
            }
        }

        $min = number_format(RewardPlan::participationQualifyingMinUsd(), 2, '.', '');
        $selfHold = [];
        $ownVolume = [];
        $ownRoi = [];
        foreach ($ids as $id) {
            $selfHold[$id] = '0.00';
            $ownVolume[$id] = '0.00';
            $ownRoi[$id] = '0.00000000';
        }

        if ($ids !== []) {
            foreach (Investment::query()
                ->whereIn('user_id', $ids)
                ->where('status', Investment::STATUS_ACTIVE)
                ->where('amount_usd', '>=', $min)
                ->groupBy('user_id')
                ->selectRaw('user_id, SUM(amount_usd) as total')
                ->pluck('total', 'user_id') as $id => $total) {
                $selfHold[(int) $id] = number_format((float) $total, 2, '.', '');
            }

            foreach (Investment::query()
                ->whereIn('user_id', $ids)
                ->groupBy('user_id')
                ->selectRaw('user_id, SUM(amount_usd) as total')
                ->pluck('total', 'user_id') as $id => $total) {
                $ownVolume[(int) $id] = bcadd($ownVolume[(int) $id] ?? '0.00', number_format((float) $total, 2, '.', ''), 2);
            }

            if (Schema::hasTable('blockchain_participations')) {
                foreach (\App\Models\BlockchainParticipation::query()
                    ->whereIn('user_id', $ids)
                    ->whereNull('investment_id')
                    ->groupBy('user_id')
                    ->selectRaw('user_id, SUM(principal_usdt) as total')
                    ->pluck('total', 'user_id') as $id => $total) {
                    $ownVolume[(int) $id] = bcadd($ownVolume[(int) $id] ?? '0.00', number_format((float) $total, 2, '.', ''), 2);
                }
            }

            if (Schema::hasTable('blockchain_engine_stakes')) {
                foreach (\App\Models\BlockchainEngineStake::query()
                    ->whereIn('user_id', $ids)
                    ->where('source_type', \App\Models\BlockchainEngineStake::SOURCE_WALLET_RACE)
                    ->where(function ($q) {
                        $q->where('withdrawn', false)->orWhereNull('withdrawn');
                    })
                    ->where(function ($q) {
                        $q->whereNull('status')
                            ->orWhere('status', '!=', \App\Models\BlockchainEngineStake::STATUS_WITHDRAWN);
                    })
                    ->groupBy('user_id')
                    ->selectRaw('user_id, SUM(principal_usdt) as total')
                    ->pluck('total', 'user_id') as $id => $total) {
                    $ownVolume[(int) $id] = bcadd($ownVolume[(int) $id] ?? '0.00', number_format((float) $total, 2, '.', ''), 2);
                }
            }

            foreach (Investment::query()
                ->whereIn('user_id', $ids)
                ->where('status', Investment::STATUS_ACTIVE)
                ->get(['user_id', 'amount_usd', 'roi_percent_daily']) as $investment) {
                $dailyPct = (string) ($investment->roi_percent_daily ?? '0');
                if (bccomp($dailyPct, '0', 4) <= 0) {
                    continue;
                }
                $uid = (int) $investment->user_id;
                $ownRoi[$uid] = bcadd(
                    $ownRoi[$uid] ?? '0.00000000',
                    bcmul((string) $investment->amount_usd, bcdiv($dailyPct, '100', 8), 8),
                    8,
                );
            }
        }

        $teamVolume = [];
        $sumTeam = function (int $id) use (&$sumTeam, &$teamVolume, $volumeChildren, $ownVolume): string {
            if (isset($teamVolume[$id])) {
                return $teamVolume[$id];
            }
            $sum = '0.00';
            foreach ($volumeChildren[$id] ?? [] as $childId) {
                $sum = bcadd($sum, $ownVolume[$childId] ?? '0.00', 2);
                $sum = bcadd($sum, $sumTeam($childId), 2);
            }

            return $teamVolume[$id] = $sum;
        };

        $rankRules = RewardPlan::communityLeadershipRanks();
        $minDirects = RewardPlan::communityLeadershipMinDirects();
        $qualRank = [];
        $assign = function (int $id) use ($selfHold, $sumTeam, $activatedDirects, $rankRules, $minDirects): ?array {
            $directs = (int) ($activatedDirects[$id] ?? 0);
            if ($directs < $minDirects) {
                return null;
            }
            $self = $id === 0 ? '0.00' : ($selfHold[$id] ?? $this->selfActiveHoldUsd($id));
            $team = $sumTeam($id);
            $current = null;
            foreach ($rankRules as $row) {
                $needSelf = number_format((float) ($row['self_hold_usd'] ?? 0), 2, '.', '');
                $needTeam = number_format((float) ($row['team_volume_usd'] ?? 0), 2, '.', '');
                $needDirect = (int) ($row['direct_required'] ?? 0);
                if (bccomp($self, $needSelf, 2) >= 0 && bccomp($team, $needTeam, 2) >= 0 && $directs >= $needDirect) {
                    $current = $row;
                }
            }

            return $current;
        };

        $leaderSelf = $this->selfActiveHoldUsd($leaderId);
        $leaderTeam = $sumTeam($leaderId);
        $leaderDirects = (int) ($activatedDirects[$leaderId] ?? 0);
        $leaderRank = null;
        if ($leaderDirects >= $minDirects) {
            foreach ($rankRules as $row) {
                $needSelf = number_format((float) ($row['self_hold_usd'] ?? 0), 2, '.', '');
                $needTeam = number_format((float) ($row['team_volume_usd'] ?? 0), 2, '.', '');
                $needDirect = (int) ($row['direct_required'] ?? 0);
                if (bccomp($leaderSelf, $needSelf, 2) >= 0 && bccomp($leaderTeam, $needTeam, 2) >= 0 && $leaderDirects >= $needDirect) {
                    $leaderRank = $row;
                }
            }
        }
        $qualRank[$leaderId] = $leaderRank;

        foreach ($ids as $id) {
            $qualRank[$id] = ! empty($onPayout[$id]) ? $assign($id) : null;
        }

        $subtreeDailyRoi = [];
        $highestQualified = [];
        $compute = function (int $id) use (&$compute, &$subtreeDailyRoi, &$highestQualified, $payoutChildren, $ownRoi, $qualRank): void {
            if (isset($subtreeDailyRoi[$id])) {
                return;
            }
            $sum = $ownRoi[$id] ?? '0.00000000';
            $best = $this->rankWithUserId($id, $qualRank[$id] ?? null);
            foreach ($payoutChildren[$id] ?? [] as $childId) {
                $compute($childId);
                $sum = bcadd($sum, $subtreeDailyRoi[$childId] ?? '0.00', 8);
                $childBest = $highestQualified[$childId] ?? null;
                if ($childBest !== null && ($best === null || (float) $childBest['reward_percent'] > (float) $best['reward_percent'])) {
                    $best = $childBest;
                }
            }
            $subtreeDailyRoi[$id] = number_format((float) $sum, 2, '.', '');
            $highestQualified[$id] = $best;
        };
        $compute($leaderId);

        return [
            'qual_rank' => $qualRank,
            'children' => $payoutChildren,
            'subtree_daily_roi' => $subtreeDailyRoi,
            'highest_qualified_in_subtree' => $highestQualified,
        ];
    }

    public function currentPeriodKey(): string
    {
        return Carbon::now()->format('Y-m-d');
    }

    /**
     * Snapshot today's rank hold for Rank 11 monthly bonus eligibility.
     */
    public function recordDailyHold(User $user, string $holdDate): void
    {
        $date = Carbon::parse($holdDate)->toDateString();
        $self = $this->selfActiveHoldUsd($user->id);
        $rank = $this->qualifyingRankRow($user->id, $self);
        $level = (int) ($rank['level'] ?? 0);
        if ($level < 1) {
            return;
        }

        $payload = [
            'rank_level' => $level,
            'team_volume_usd' => $this->downlineTeamVolumeUsd($user->id),
            'self_hold_usd' => $self,
            'qualified_directs' => $this->qualifiedDirectCount($user->id),
        ];

        $existing = CommunityLeadershipDailyHold::query()
            ->where('user_id', $user->id)
            ->whereDate('hold_date', $date)
            ->first();

        if ($existing) {
            $existing->forceFill($payload)->save();

            return;
        }

        CommunityLeadershipDailyHold::query()->create(array_merge($payload, [
            'user_id' => $user->id,
            'hold_date' => $date,
        ]));
    }

    /**
     * True when user held Rank 11 with >= $10,000,000 team volume on every day of the calendar month.
     */
    public function heldRank11FullMonth(int $userId, string $periodYm): bool
    {
        $requiredRank = RewardPlan::communityLeadershipRank11RequiredRank();
        $requiredVolume = number_format(RewardPlan::communityLeadershipRank11RequiredTeamVolumeUsd(), 2, '.', '');

        $start = Carbon::createFromFormat('!Y-m', $periodYm)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        $holds = CommunityLeadershipDailyHold::query()
            ->where('user_id', $userId)
            ->whereDate('hold_date', '>=', $start->toDateString())
            ->whereDate('hold_date', '<=', $end->toDateString())
            ->where('rank_level', '>=', $requiredRank)
            ->where('team_volume_usd', '>=', $requiredVolume)
            ->count();

        return $holds >= $daysInMonth;
    }

    /**
     * True when at least one DIRECT (or any downline if config allows) held Rank 11 / $10M full month.
     */
    public function hasTeamMemberHeldRank11FullMonth(int $leaderId, string $periodYm): bool
    {
        $memberIds = RewardPlan::communityLeadershipRank11RequiresDirectTeamMember()
            ? $this->directReferralIds($leaderId)
            : $this->tree->allReferralDescendantIds($leaderId);

        if ($memberIds === []) {
            return false;
        }

        foreach ($memberIds as $memberId) {
            if ($this->heldRank11FullMonth((int) $memberId, $periodYm)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Royalty Achievement monthly $5,000: you + at least one DIRECT Rank 11 both maintained $10M full month.
     * (Daily Rank 11 income already stopped once a qualifying Rank 11 direct exists.)
     */
    public function qualifiesRank11MonthlyBonus(int $userId, string $periodYm): bool
    {
        if (! $this->heldRank11FullMonth($userId, $periodYm)) {
            return false;
        }

        if (! RewardPlan::communityLeadershipRank11RequiresTeamMember()) {
            return true;
        }

        return $this->hasTeamMemberHeldRank11FullMonth($userId, $periodYm);
    }

    /**
     * Currently has a qualifying Rank 11 partner (direct by default).
     *
     * @param  array{
     *     qual_rank?: array<int, array<string, mixed>|null>,
     *     children?: array<int, list<int>>,
     *     highest_qualified_in_subtree?: array<int, array<string, mixed>|null>
     * }|null  $context
     */
    public function hasQualifiedRank11Partner(int $leaderId, ?array $context = null): bool
    {
        $rank11 = RewardPlan::communityLeadershipRank11RequiredRank();
        $context ??= $this->buildPayoutContext();

        if (RewardPlan::communityLeadershipRank11RequiresDirectTeamMember()) {
            foreach ($context['children'][$leaderId] ?? [] as $directId) {
                $rank = $context['qual_rank'][$directId] ?? null;
                if ($rank !== null && (int) ($rank['level'] ?? 0) >= $rank11) {
                    return true;
                }
            }

            return false;
        }

        return $this->hasDownlineQualifiedRank($leaderId, $rank11, $context);
    }

    /**
     * @return list<int>
     */
    public function directReferralIds(int $leaderId): array
    {
        return User::query()
            ->where('referred_by', $leaderId)
            ->where('is_blocked', false)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * True when any downline currently qualifies at/above the given rank level.
     *
     * @param  array{
     *     children: array<int, list<int>>,
     *     highest_qualified_in_subtree: array<int, array<string, mixed>|null>
     * }  $context
     */
    public function hasDownlineQualifiedRank(int $leaderId, int $minLevel, ?array $context = null): bool
    {
        $context ??= $this->buildPayoutContext();

        foreach ($context['children'][$leaderId] ?? [] as $legRootId) {
            $highest = $context['highest_qualified_in_subtree'][$legRootId] ?? null;
            if ($highest !== null && (int) ($highest['level'] ?? 0) >= $minLevel) {
                return true;
            }
        }

        return false;
    }

    public function dailyRoiUsdForUser(int $userId): string
    {
        $investments = Investment::query()
            ->where('user_id', $userId)
            ->where('status', Investment::STATUS_ACTIVE)
            ->get(['amount_usd', 'roi_percent_daily']);

        $total = '0.00';
        foreach ($investments as $investment) {
            $dailyPct = (string) ($investment->roi_percent_daily ?? '0');
            if (bccomp($dailyPct, '0', 4) <= 0) {
                continue;
            }

            $total = bcadd(
                $total,
                bcmul(
                    (string) $investment->amount_usd,
                    bcdiv($dailyPct, '100', 8),
                    8,
                ),
                8,
            );
        }

        return number_format((float) $total, 2, '.', '');
    }

    /**
     * @param  list<int>  $userIds
     */
    protected function sumDailyRoiForUserIds(array $userIds): string
    {
        if ($userIds === []) {
            return '0.00';
        }

        $investments = Investment::query()
            ->whereIn('user_id', $userIds)
            ->where('status', Investment::STATUS_ACTIVE)
            ->get(['amount_usd', 'roi_percent_daily']);

        $total = '0.00';
        foreach ($investments as $investment) {
            $dailyPct = (string) ($investment->roi_percent_daily ?? '0');
            if (bccomp($dailyPct, '0', 4) <= 0) {
                continue;
            }

            $total = bcadd(
                $total,
                bcmul(
                    (string) $investment->amount_usd,
                    bcdiv($dailyPct, '100', 8),
                    8,
                ),
                8,
            );
        }

        return number_format((float) $total, 2, '.', '');
    }

    /**
     * @param  array{
     *     qual_rank: array<int, array<string, mixed>|null>,
     *     children: array<int, list<int>>
     * }  $context
     */
    protected function countSameRankQualifiedInLegSubtree(int $legRootId, float $targetPercent, array $context): int
    {
        $count = 0;
        $stack = [$legRootId];

        while ($stack !== []) {
            $userId = array_pop($stack);
            $rank = $context['qual_rank'][$userId] ?? null;

            if ($rank !== null && (float) ($rank['reward_percent'] ?? 0) === $targetPercent) {
                $count++;
            }

            foreach ($context['children'][$userId] ?? [] as $childId) {
                $stack[] = $childId;
            }
        }

        return $count;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function rankWithUserId(int $userId, ?array $rank): ?array
    {
        if ($rank === null) {
            return null;
        }

        return array_merge($rank, ['user_id' => $userId]);
    }

    protected function amountFromPercent(string $baseUsd, float $percent): string
    {
        if ($percent <= 0 || bccomp($baseUsd, '0', 2) <= 0) {
            return '0.00';
        }

        return bcmul(
            $baseUsd,
            bcdiv(number_format($percent, 4, '.', ''), '100', 8),
            2,
        );
    }

    /**
     * @return array{
     *     total: string,
     *     generation_gap_usd: string,
     *     compression_usd: string,
     *     same_rank_usd: string,
     *     legs: list<array<string, mixed>>
     * }
     */
    protected function emptyPayout(): array
    {
        return [
            'total' => '0.00',
            'generation_gap_usd' => '0.00',
            'compression_usd' => '0.00',
            'same_rank_usd' => '0.00',
            'skip_level_usd' => '0.00',
            'legs' => [],
        ];
    }
}
