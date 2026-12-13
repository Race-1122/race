<?php

namespace App\Services\Income;

use App\Models\BlockchainEngineStake;
use App\Models\BlockchainParticipation;
use App\Models\Investment;
use App\Models\User;
use App\Support\MemberCode;
use Illuminate\Support\Facades\Schema;

class ReferralTree
{
    /**
     * Community referral / team UI network depth (L1–L10).
     * Leadership / generation team volume uses unlimited depth (see allReferralDescendantIds).
     */
    public const NETWORK_MAX_LEVEL = 10;

    /** Safety cap for unlimited tree walks (prevents runaway loops). */
    public const UNLIMITED_DEPTH_SAFETY_CAP = 10_000;

    /**
     * Direct referrals who completed Participation ($50+).
     */
    public function participationDirectCount(int $leaderId): int
    {
        return (int) User::query()
            ->where('referred_by', $leaderId)
            ->whereNotNull('participation_activated_at')
            ->count();
    }

    /**
     * @deprecated Use participationDirectCount() for participation incomes.
     */
    public function activatedDirectCount(int $leaderId): int
    {
        return $this->participationDirectCount($leaderId);
    }

    /**
     * Participation program L1–L10: earn when self is $50+ active (not blocked).
     * No N-activated-directs gate — depth alone is enough.
     */
    public function qualifiesForParticipationLevelPayout(User $recipient, int $networkLevel): bool
    {
        if ($recipient->is_blocked || $networkLevel < 1 || $recipient->participation_activated_at === null) {
            return false;
        }

        if (! app(\App\Services\Member\MemberActivationService::class)->canReceiveIncome($recipient)) {
            return false;
        }

        return true;
    }

    /**
     * Community Team Rewards (withdrawal 10%): Level N requires N $50+ activated directs.
     * L1 = 1 direct, L2 = 2, … L10 = 10. Otherwise that level is unpaid (share → admin).
     */
    public function qualifiesForTeamRewardLevelPayout(User $recipient, int $networkLevel): bool
    {
        if (! $this->qualifiesForParticipationLevelPayout($recipient, $networkLevel)) {
            return false;
        }

        return $this->participationDirectCount($recipient->id) >= $networkLevel;
    }

    /**
     * @deprecated Use qualifiesForParticipationLevelPayout().
     */
    public function qualifiesForNetworkLevelPayout(User $recipient, int $networkLevel): bool
    {
        return $this->qualifiesForParticipationLevelPayout($recipient, $networkLevel);
    }

    /**
     * Referral downline user IDs up to network level N (default L1–L10 for community referral UI).
     * Pass null for unlimited depth (generation / leadership volume).
     *
     * @return list<int>
     */
    public function referralDescendantIds(int $leaderId, ?int $maxLevel = self::NETWORK_MAX_LEVEL): array
    {
        if ($maxLevel === null) {
            return $this->allReferralDescendantIds($leaderId);
        }

        $maxLevel = $this->normalizeNetworkMaxLevel($maxLevel);

        return $this->walkDescendantIds($leaderId, $maxLevel);
    }

    /**
     * Full referral downline — unlimited depth (generation / leadership team volume).
     *
     * @return list<int>
     */
    public function allReferralDescendantIds(int $leaderId): array
    {
        return $this->walkDescendantIds($leaderId, self::UNLIMITED_DEPTH_SAFETY_CAP);
    }

    public function referralDescendantCount(int $leaderId, ?int $maxLevel = self::NETWORK_MAX_LEVEL): int
    {
        return count($this->referralDescendantIds($leaderId, $maxLevel));
    }

    private function normalizeNetworkMaxLevel(int $maxLevel): int
    {
        return max(1, min(self::NETWORK_MAX_LEVEL, $maxLevel));
    }

    /**
     * @return list<int>
     */
    private function walkDescendantIds(int $leaderId, int $maxDepth): array
    {
        $out = [];
        $frontier = [$leaderId];
        $seen = [$leaderId => true];

        for ($depth = 1; $depth <= $maxDepth; $depth++) {
            if ($frontier === []) {
                break;
            }

            $children = User::query()
                ->whereIn('referred_by', $frontier)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            $next = [];
            foreach ($children as $cid) {
                if (isset($seen[$cid])) {
                    continue;
                }
                $seen[$cid] = true;
                $out[] = $cid;
                $next[] = $cid;
            }

            $frontier = $next;
        }

        return $out;
    }

    /**
     * Downline investment volume only. The leader's own stake is not included.
     */
    public function teamInvestmentVolumeUsd(int $leaderId, bool $unlimitedDepth = false): string
    {
        return $this->downlineInvestmentVolumeUsd($leaderId, $unlimitedDepth);
    }

    /**
     * Referral downline only (excludes the leader).
     * L1–L10 by default; set $unlimitedDepth for generation / leadership volume.
     *
     * Includes Laravel investments + on-chain Wallet USDT participations + wallet-RACE stakes
     * (Engine.participate does not create investments rows).
     */
    public function downlineInvestmentVolumeUsd(int $leaderId, bool $unlimitedDepth = false): string
    {
        $ids = $unlimitedDepth
            ? $this->allReferralDescendantIds($leaderId)
            : $this->referralDescendantIds($leaderId);
        if ($ids === []) {
            return '0.00';
        }

        return $this->sumStakeVolumeUsdForUserIds($ids);
    }

    /**
     * Investment volume from members at exactly one network depth (level 1 = directs, … level 10).
     */
    public function downlineInvestmentVolumeUsdAtLevel(int $leaderId, int $level): string
    {
        $level = max(1, min(self::NETWORK_MAX_LEVEL, $level));
        $parentIds = [$leaderId];

        for ($depth = 1; $depth <= $level; $depth++) {
            if ($parentIds === []) {
                return '0.00';
            }

            $memberIds = User::query()
                ->whereIn('referred_by', $parentIds)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            if ($depth === $level) {
                if ($memberIds === []) {
                    return '0.00';
                }

                return $this->sumStakeVolumeUsdForUserIds($memberIds);
            }

            $parentIds = $memberIds;
        }

        return '0.00';
    }

    /**
     * Team volume = legacy investments + indexed on-chain stakes (no double-count).
     *
     * @param  list<int>  $userIds
     */
    public function sumStakeVolumeUsdForUserIds(array $userIds): string
    {
        if ($userIds === []) {
            return '0.00';
        }

        $total = '0.00';
        foreach ($this->stakeVolumeByUserId($userIds) as $amount) {
            $total = bcadd($total, $amount, 2);
        }

        return number_format((float) $total, 2, '.', '');
    }

    /**
     * One open-stake total per user. The same stake index is counted once.
     * A second investment/participation row for that index is skipped.
     * A Wallet RACE row is skipped when that index already has the same principal.
     * Completed stakes are not included.
     *
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    public function stakeVolumeByUserId(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map(static fn ($id) => (int) $id, $userIds)));
        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = '0.00';
        }
        if ($userIds === []) {
            return [];
        }

        $open = Investment::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('status', [Investment::STATUS_ACTIVE, Investment::STATUS_UNLOCKING])
            ->get(['id', 'user_id', 'amount_usd']);
        $openById = [];
        foreach ($open as $inv) {
            $openById[(int) $inv->id] = $inv;
        }

        $matched = [];
        $linkedIds = [];
        $indexAmount = [];
        $parts = collect();
        if (Schema::hasTable('blockchain_participations')) {
            $parts = BlockchainParticipation::query()
                ->whereIn('user_id', $userIds)
                ->get(['user_id', 'stake_index', 'principal_usdt', 'investment_id']);
            foreach ($parts as $part) {
                $principal = number_format((float) $part->principal_usdt, 2, '.', '');
                $matched[(int) $part->user_id.':'.(int) $part->stake_index.':'.$principal] = true;
                if ($part->investment_id === null || ! isset($openById[(int) $part->investment_id])) {
                    continue;
                }
                $linkedIds[(int) $part->investment_id] = true;
                $key = (int) $part->user_id.':'.(int) $part->stake_index;
                if (! isset($indexAmount[$key]) || bccomp($principal, $indexAmount[$key], 2) > 0) {
                    $indexAmount[$key] = $principal;
                }
            }
        }

        foreach ($indexAmount as $key => $principal) {
            $uid = (int) explode(':', (string) $key, 2)[0];
            $out[$uid] = bcadd($out[$uid] ?? '0.00', $principal, 2);
        }

        $loose = [];
        foreach ($open as $inv) {
            if (isset($linkedIds[(int) $inv->id])) {
                continue;
            }
            $uid = (int) $inv->user_id;
            $principal = number_format((float) $inv->amount_usd, 2, '.', '');
            $loose[$uid][] = $principal;
            $out[$uid] = bcadd($out[$uid] ?? '0.00', $principal, 2);
        }

        foreach ($parts as $part) {
            if ($part->investment_id !== null && isset($openById[(int) $part->investment_id])) {
                continue;
            }
            $uid = (int) $part->user_id;
            $principal = number_format((float) $part->principal_usdt, 2, '.', '');
            $bag = $loose[$uid] ?? [];
            $at = array_search($principal, $bag, true);
            if ($at !== false) {
                unset($bag[$at]);
                $loose[$uid] = array_values($bag);
                continue;
            }
            $out[$uid] = bcadd($out[$uid] ?? '0.00', $principal, 2);
        }

        if (Schema::hasTable('blockchain_engine_stakes')) {
            $stakes = BlockchainEngineStake::query()
                ->whereIn('user_id', $userIds)
                ->where('source_type', BlockchainEngineStake::SOURCE_WALLET_RACE)
                ->where(function ($q) {
                    $q->where('withdrawn', false)->orWhereNull('withdrawn');
                })
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
                })
                ->get(['user_id', 'stake_index', 'principal_usdt']);
            foreach ($stakes as $stake) {
                $principal = number_format((float) $stake->principal_usdt, 2, '.', '');
                $key = (int) $stake->user_id.':'.(int) $stake->stake_index.':'.$principal;
                if (isset($matched[$key])) {
                    continue;
                }
                $uid = (int) $stake->user_id;
                $out[$uid] = bcadd($out[$uid] ?? '0.00', $principal, 2);
            }
        }

        return $out;
    }

    /**
     * @return list<User>
     */
    public function uplinesByReferral(User $from, int $maxDepth = 100): array
    {
        $out = [];
        $current = $from;
        $depth = 0;

        while ($current->referred_by && $depth < $maxDepth) {
            $parent = User::query()->find($current->referred_by);
            if (! $parent) {
                break;
            }
            $out[] = $parent;
            $current = $parent;
            $depth++;
        }

        return $out;
    }

    /**
     * Referral downline grouped by network depth (level 1 = directs …).
     * Pass null for unlimited depth (Total Team UI). Income payouts stay L1–L10 elsewhere.
     *
     * @return list<array{level: int, count: int, members: list<array<string, mixed>>}>
     */
    public function referralLevelsForLeader(int $leaderId, ?int $maxLevel = self::NETWORK_MAX_LEVEL): array
    {
        $unlimited = $maxLevel === null;
        $maxDepth = $unlimited
            ? self::UNLIMITED_DEPTH_SAFETY_CAP
            : $this->normalizeNetworkMaxLevel($maxLevel);

        $parentIds = [$leaderId];
        $out = [];

        for ($depth = 1; $depth <= $maxDepth; $depth++) {
            if ($parentIds === []) {
                if ($unlimited) {
                    break;
                }
                $out[] = [
                    'level' => $depth,
                    'count' => 0,
                    'members' => [],
                ];

                continue;
            }

            $rows = User::query()
                ->whereIn('referred_by', $parentIds)
                ->orderByDesc('id')
                ->get([
                    'id',
                    'member_number',
                    'name',
                    'referral_code',
                    'is_blocked',
                    'id_activated_at',
                    'created_at',
                ]);

            $volumes = $this->stakeVolumeByUserId($rows->pluck('id')->map(static fn ($id) => (int) $id)->all());
            $members = $rows->map(static function (User $member) use ($depth, $volumes) {
                return [
                    'id' => $member->id,
                    'network_level' => $depth,
                    'member_number' => $member->member_number,
                    'member_code' => MemberCode::format($member->member_number),
                    'name' => $member->name,
                    'referral_code' => $member->referral_code,
                    'is_blocked' => (bool) $member->is_blocked,
                    'id_active' => $member->id_activated_at !== null,
                    'joined_at' => $member->created_at?->toIso8601String(),
                    'invested_usd' => $volumes[(int) $member->id] ?? '0.00',
                ];
            })->values()->all();

            if ($unlimited && $members === []) {
                break;
            }

            $out[] = [
                'level' => $depth,
                'count' => count($members),
                'members' => $members,
            ];

            $parentIds = $rows->pluck('id')->map(static fn ($id) => (int) $id)->all();
        }

        return $out;
    }
}
