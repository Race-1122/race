<?php

namespace App\Services\Income;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\MemberCode;
use App\Support\RewardPlan;

class AffiliateNetworkRoiPageService
{
    /**
     * @return array<string, mixed>
     */
    public function pagePropsFor(User $user): array
    {
        $uid = $user->id;
        $pct = RewardPlan::roiSharingDirectPercent();

        $directCount = (int) User::query()
            ->where('referred_by', $uid)
            ->whereNotNull('participation_activated_at')
            ->count();

        $entries = LedgerEntry::query()
            ->production()
            ->where('user_id', $uid)
            ->where('entry_type', LedgerEntry::TYPE_AFFILIATE_NETWORK_ROI)
            ->where('amount_usd', '>', 0)
            ->latest('id')
            ->get(['amount_usd', 'meta', 'created_at', 'reference_id']);

        $lifetime = 0.0;
        $paymentCount = 0;
        /** @var array<int, array{from_user_id: int, payment_count: int, earned_usd: float}> $bySource */
        $bySource = [];

        foreach ($entries as $row) {
            $amount = (float) $row->amount_usd;
            $lifetime += $amount;
            $paymentCount++;

            $meta = is_array($row->meta) ? $row->meta : [];
            $fromId = (int) ($meta['from_user_id'] ?? 0);
            if ($fromId <= 0) {
                continue;
            }
            if (! isset($bySource[$fromId])) {
                $bySource[$fromId] = [
                    'from_user_id' => $fromId,
                    'payment_count' => 0,
                    'earned_usd' => 0.0,
                ];
            }
            $bySource[$fromId]['payment_count']++;
            $bySource[$fromId]['earned_usd'] += $amount;
        }

        $fromUserIds = array_keys($bySource);
        $memberCodes = $fromUserIds === []
            ? []
            : User::query()
                ->whereIn('id', $fromUserIds)
                ->get(['id', 'member_number'])
                ->mapWithKeys(static fn (User $u) => [
                    $u->id => MemberCode::format($u->member_number),
                ])
                ->all();

        $sources = collect($bySource)
            ->sortByDesc(static fn (array $s) => $s['earned_usd'])
            ->values()
            ->map(static function (array $s) use ($memberCodes) {
                $fromId = (int) $s['from_user_id'];

                return [
                    'from_user_id' => $fromId,
                    'from_member_code' => $memberCodes[$fromId] ?? null,
                    'payment_count' => (int) $s['payment_count'],
                    'earned_usd' => number_format((float) $s['earned_usd'], 4, '.', ''),
                ];
            })
            ->all();

        $levels = [
            [
                'level' => 1,
                'roi_of_roi_percent' => number_format($pct, 2, '.', ''),
                'referral_required' => 0,
                'referral_label' => 'Unlimited directs',
                'direct_active_met' => true,
                'your_direct_actives' => $directCount,
                'earned_usd' => number_format($lifetime, 4, '.', ''),
                'payment_count' => $paymentCount,
                'has_earned' => $lifetime > 0,
            ],
        ];

        // Show enough recent rows that credits from every source stay visible
        // (one busy direct can otherwise fill a tiny window alone).
        $recentLimit = max(40, count($bySource) * 8);

        $recent = $entries->take($recentLimit)->map(static function (LedgerEntry $row) use ($memberCodes) {
            $meta = is_array($row->meta) ? $row->meta : [];
            $fromId = (int) ($meta['from_user_id'] ?? 0);
            $level = isset($meta['network_level'])
                ? (int) $meta['network_level']
                : (isset($meta['level']) ? (int) $meta['level'] : 1);

            return [
                'level' => $level > 0 ? $level : 1,
                'percent' => $meta['percent'] ?? null,
                'amount_usd' => $row->amount_usd,
                'from_member_code' => $fromId > 0 ? ($memberCodes[$fromId] ?? null) : null,
                'at' => $row->created_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'program_name' => 'ROI Sharing Framework',
            'direct_active_count' => $directCount,
            'lifetime_earned_usd' => number_format($lifetime, 4, '.', ''),
            'source_count' => count($sources),
            'trigger_note' => 'Level 1 (direct) only: up to '.$pct.'% of each direct’s daily staking ROI. Unlimited directs. Credited when your direct claims their staking ROI. Every source member’s credits are listed below.',
            'levels' => $levels,
            'sources' => $sources,
            'recent_payouts' => $recent,
        ];
    }
}
