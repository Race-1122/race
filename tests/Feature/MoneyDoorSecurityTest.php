<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Income\InvestmentRecorder;
use App\Support\BlockchainMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Production-like doors: ALLOW_INTERNAL_STAKE=false, on-chain stake only, off-chain compound OK.
 */
class MoneyDoorSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'income.allow_internal_stake' => false,
            'blockchain.rewards_engine' => 'blockchain_only',
            'blockchain.contracts.community_engine' => '0x93e75234026aa3942624dd61dc4ef2acf958e1de',
            'participation_contract.on_chain.enabled' => false,
        ]);
    }

    public function test_internal_stake_create_flag_off(): void
    {
        $this->assertFalse(BlockchainMode::allowInternalStakeCreate());
        $this->assertTrue(BlockchainMode::blockchainOnly());
        $this->assertTrue(BlockchainMode::onChainEnabled());
    }

    public function test_post_investments_closed(): void
    {
        $user = User::factory()->create(['wallet_address' => '0x'.str_repeat('ab', 20)]);

        $this->actingAs($user)
            ->from('/investment')
            ->post(route('investments.store'), [
                'amount_usd' => '5000000',
                'duration_days' => 0,
                'payment_method' => 'usdt_wallet',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('investments', 0);
    }

    public function test_investment_recorder_closed(): void
    {
        $user = User::factory()->create();

        $this->expectException(\RuntimeException::class);
        app(InvestmentRecorder::class)->record($user, '5000000.00', 0);
    }

    public function test_platform_unlock_and_claim_closed_in_blockchain_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('income.claim'))->assertForbidden();
        $this->actingAs($user)->post('/investments/1/unlock')->assertNotFound();
    }

    public function test_participation_verify_rejects_bad_tx_but_route_open(): void
    {
        $user = User::factory()->create([
            'wallet_address' => '0x'.str_repeat('11', 20),
        ]);

        // Door open for real chain index; fake tx must not credit.
        $this->actingAs($user)
            ->postJson(route('participation.verify_onchain'), [
                'tx_hash' => '0x'.str_repeat('0', 64),
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('blockchain_participations', 0);
        $this->assertDatabaseCount('investments', 0);
    }

    public function test_deposit_verify_rejects_bad_tx_but_route_open(): void
    {
        $user = User::factory()->create([
            'wallet_address' => '0x'.str_repeat('22', 20),
        ]);

        $this->actingAs($user)
            ->postJson(route('deposits.verify_onchain'), [
                'tx_hash' => '0x'.str_repeat('1', 64),
                'amount_usd' => 100,
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('ledger_entries', [
            'user_id' => $user->id,
            'entry_type' => 'wallet_deposit',
        ]);
    }

    public function test_withdrawal_blocked_when_user_withdrawals_disabled(): void
    {
        $user = User::factory()->create([
            'wallet_address' => '0x'.str_repeat('33', 20),
            'withdrawals_disabled' => true,
            'balance_usd' => 1000,
        ]);

        // With mint-on-withdraw off, blockchain_only rejects Laravel withdraw writes;
        // with mint on, withdrawals_disabled still blocks. Either way: no row.
        $this->actingAs($user)
            ->from('/withdrawal')
            ->post(route('withdrawals.store'), [
                'amount_usd' => '50',
                'destination_address' => '0x'.str_repeat('44', 20),
                'income_bucket' => 'other',
                'admin_fee_tx_hash' => '0x'.str_repeat('2', 64),
            ]);

        $this->assertDatabaseCount('withdrawals', 0);
    }

    public function test_virtual_income_compound_to_stake_route_exists_for_offchain_compound(): void
    {
        $user = User::factory()->create([
            'wallet_address' => '0x'.str_repeat('44', 20),
            'id_activated_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->postJson('/virtual-income/compound-to-stake', [
                'amount_usd' => '1.00',
            ]);

        $this->assertTrue(in_array($response->status(), [422, 200, 302], true), 'status='.$response->status());
    }
}
