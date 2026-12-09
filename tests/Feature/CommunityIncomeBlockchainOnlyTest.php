<?php

namespace Tests\Feature;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Income\AffiliateTeamRewardsService;
use App\Services\Income\LedgerWriter;
use App\Support\BlockchainMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityIncomeBlockchainOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'blockchain.rewards_engine' => 'blockchain_only',
            'income.auto_claim.enabled' => true,
            'income.community_payouts_in_blockchain_only' => true,
            'income_vault.enabled' => false,
            'income_vault.authoritative_balance' => false,
        ]);
    }

    public function test_assert_read_only_allows_community_payouts(): void
    {
        BlockchainMode::assertReadOnlyRewards();
        $this->assertTrue(BlockchainMode::blockchainOnly());
    }

    public function test_ledger_writer_allows_catalog_incomes(): void
    {
        $user = User::factory()->create(['balance_usd' => 0]);

        $types = [
            LedgerEntry::TYPE_COMMUNITY_REFERRAL,
            LedgerEntry::TYPE_COMMUNITY_LEADERSHIP,
            LedgerEntry::TYPE_COMMUNITY_TEAM_REWARD,
            LedgerEntry::TYPE_AFFILIATE_NETWORK_ROI,
            LedgerEntry::TYPE_ROI_ACCRUAL,
        ];

        $writer = app(LedgerWriter::class);

        foreach ($types as $type) {
            if ($type === LedgerEntry::TYPE_ROI_ACCRUAL) {
                $writer->recordAccrual($user, $type, '1.00', 'test', 1, ['level' => 1]);
            } else {
                $writer->record($user, $type, '1.00', 'test', 1, ['level' => 1]);
            }
        }

        $this->assertSame(count($types), LedgerEntry::query()->count());
    }

    public function test_team_reward_pays_on_withdrawal_in_blockchain_only(): void
    {
        $sponsor = User::factory()->create([
            'balance_usd' => 0,
            'participation_activated_at' => now(),
        ]);
        $member = User::factory()->create([
            'balance_usd' => 100,
            'referred_by' => $sponsor->id,
            'participation_activated_at' => now(),
        ]);

        $withdrawal = Withdrawal::query()->create([
            'user_id' => $member->id,
            'amount_usd' => '100.00',
            'fee_usd' => '10.00',
            'team_reward_usd' => '10.00',
            'admin_fee_usd' => '1.00',
            'net_usd' => '90.00',
            'destination_address' => '0x'.str_repeat('ab', 20),
            'status' => 'completed',
        ]);

        $paid = app(AffiliateTeamRewardsService::class)->onWithdrawal($member, $withdrawal);

        $this->assertTrue(bccomp($paid, '0', 2) > 0, 'paid='.$paid);
        $this->assertDatabaseHas('ledger_entries', [
            'entry_type' => LedgerEntry::TYPE_COMMUNITY_TEAM_REWARD,
            'reference_type' => 'withdrawal',
            'reference_id' => $withdrawal->id,
        ]);
    }
}
