<?php

namespace Tests\Feature;

use App\Models\BlockchainEngineStake;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Services\Income\WalletRaceCommunityReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WalletRaceCommunityReferralTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['blockchain.rewards_engine' => 'blockchain_only']);
    }

    public function test_qualifying_wallet_race_stake_pays_l1_three_percent(): void
    {
        if (! Schema::hasTable('blockchain_engine_stakes') || ! Schema::hasTable('ledger_entries')) {
            $this->markTestSkipped('Required tables missing');
        }

        $sponsor = User::factory()->create([
            'participation_activated_at' => now(),
            'id_activated_at' => now(),
        ]);
        $member = User::factory()->create([
            'referred_by' => $sponsor->id,
            'participation_activated_at' => now(),
            'id_activated_at' => now(),
        ]);

        $stake = BlockchainEngineStake::query()->create([
            'user_id' => $member->id,
            'wallet_address' => strtolower((string) $member->wallet_address),
            'stake_index' => 0,
            'principal_usdt' => '100.00',
            'staked_race' => '500.000000000000000000',
            'lock_seconds' => 0,
            'daily_rate_bps' => 35,
            'started_at' => time(),
            'unlock_at' => 0,
            'source_type' => BlockchainEngineStake::SOURCE_WALLET_RACE,
            'withdrawn' => false,
            'status' => BlockchainEngineStake::STATUS_ACTIVE,
            'tx_hash' => '0x'.str_repeat('ab', 32),
            'block_number' => 1,
            'contract_address' => '0x'.str_repeat('11', 20),
        ]);

        $paid = app(WalletRaceCommunityReferralService::class)->payForStake($stake);
        $this->assertGreaterThanOrEqual(1, $paid);

        $entry = LedgerEntry::query()
            ->where('user_id', $sponsor->id)
            ->where('entry_type', LedgerEntry::TYPE_COMMUNITY_REFERRAL)
            ->where('reference_type', WalletRaceCommunityReferralService::REFERENCE_TYPE)
            ->where('reference_id', $stake->id)
            ->where('meta->level', 1)
            ->first();

        $this->assertNotNull($entry);
        $this->assertEqualsWithDelta(3.0, (float) $entry->amount_usd, 0.001);
        $this->assertTrue((bool) ($entry->meta['wallet_race_community_referral'] ?? false));
    }

    public function test_sub_fifty_wallet_race_stake_pays_nothing(): void
    {
        if (! Schema::hasTable('blockchain_engine_stakes') || ! Schema::hasTable('ledger_entries')) {
            $this->markTestSkipped('Required tables missing');
        }

        $sponsor = User::factory()->create([
            'participation_activated_at' => now(),
            'id_activated_at' => now(),
        ]);
        $member = User::factory()->create([
            'referred_by' => $sponsor->id,
            'participation_activated_at' => now(),
            'id_activated_at' => now(),
        ]);

        $stake = BlockchainEngineStake::query()->create([
            'user_id' => $member->id,
            'wallet_address' => strtolower((string) ($member->wallet_address ?: '0x'.str_repeat('22', 20))),
            'stake_index' => 1,
            'principal_usdt' => '40.00',
            'staked_race' => '200.0',
            'lock_seconds' => 0,
            'daily_rate_bps' => 35,
            'started_at' => time(),
            'unlock_at' => 0,
            'source_type' => BlockchainEngineStake::SOURCE_WALLET_RACE,
            'withdrawn' => false,
            'status' => BlockchainEngineStake::STATUS_ACTIVE,
            'tx_hash' => '0x'.str_repeat('cd', 32),
            'block_number' => 2,
            'contract_address' => '0x'.str_repeat('33', 20),
        ]);

        $this->assertSame(0, app(WalletRaceCommunityReferralService::class)->payForStake($stake));
        $this->assertSame(
            0,
            LedgerEntry::query()
                ->where('reference_type', WalletRaceCommunityReferralService::REFERENCE_TYPE)
                ->where('reference_id', $stake->id)
                ->count(),
        );
    }

    public function test_pay_is_idempotent(): void
    {
        if (! Schema::hasTable('blockchain_engine_stakes') || ! Schema::hasTable('ledger_entries')) {
            $this->markTestSkipped('Required tables missing');
        }

        $sponsor = User::factory()->create([
            'participation_activated_at' => now(),
            'id_activated_at' => now(),
        ]);
        $member = User::factory()->create([
            'referred_by' => $sponsor->id,
            'participation_activated_at' => now(),
            'id_activated_at' => now(),
        ]);

        $stake = BlockchainEngineStake::query()->create([
            'user_id' => $member->id,
            'wallet_address' => strtolower((string) ($member->wallet_address ?: '0x'.str_repeat('44', 20))),
            'stake_index' => 2,
            'principal_usdt' => '100.00',
            'staked_race' => '500.0',
            'lock_seconds' => 0,
            'daily_rate_bps' => 35,
            'started_at' => time(),
            'unlock_at' => 0,
            'source_type' => BlockchainEngineStake::SOURCE_WALLET_RACE,
            'withdrawn' => false,
            'status' => BlockchainEngineStake::STATUS_ACTIVE,
            'tx_hash' => '0x'.str_repeat('ef', 32),
            'block_number' => 3,
            'contract_address' => '0x'.str_repeat('55', 20),
        ]);

        $svc = app(WalletRaceCommunityReferralService::class);
        $first = $svc->payForStake($stake);
        $second = $svc->payForStake($stake);

        $this->assertGreaterThanOrEqual(1, $first);
        $this->assertSame(0, $second);
        $this->assertSame(
            $first,
            LedgerEntry::query()
                ->where('reference_type', WalletRaceCommunityReferralService::REFERENCE_TYPE)
                ->where('reference_id', $stake->id)
                ->count(),
        );
    }
}
