<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Support\RewardPlan;
class DataIncomeSettingsPage extends DataBridgePage
{
    protected static ?string $slug = 'income-plan';

    protected function orchidView(): string
    {
        return 'orchid.income-settings-explain';
    }

protected function pageData(): array
    {
        return [
            'participation_tiers' => RewardPlan::builtForGrowthDurationTiersForUi(),
            'community_referral_levels' => config('reward_plan.community_referral_percent', []),
            'leadership_ranks' => RewardPlan::communityLeadershipRanks(),
            'roi_sharing_percent' => (float) config('reward_plan.roi_sharing.direct_roi_of_roi_percent', 10),
            'team_rewards_fee_percent' => (float) (config('reward_plan.community_team_rewards.withdrawal_fee_percent', 10)),
            'team_reward_levels' => config('reward_plan.community_team_rewards.level_percent', []),
            'withdrawal_rate_limit' => config('reward_plan.community_team_rewards.rate_limit', []),
            'stake_unlock' => config('reward_plan.participation_tiers.stake_unlock', []),
            'holding_rollover' => config('reward_plan.holding_rollover', []),
        ];
    }
}
