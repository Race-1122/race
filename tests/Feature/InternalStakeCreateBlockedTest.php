<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Income\InvestmentRecorder;
use App\Support\BlockchainMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalStakeCreateBlockedTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_investments_rejected_when_internal_stake_disabled(): void
    {
        config(['income.allow_internal_stake' => false]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('investment'))
            ->post(route('investments.store'), [
                'amount_usd' => '50',
                'duration_days' => 0,
                'payment_method' => 'usdt_wallet',
            ])
            ->assertForbidden();
    }

    public function test_investment_recorder_throws_when_internal_stake_disabled(): void
    {
        config(['income.allow_internal_stake' => false]);

        $user = User::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Internal stake create is disabled');

        app(InvestmentRecorder::class)->record($user, '50.00', 0);
    }

    public function test_allow_flag_helper(): void
    {
        config(['income.allow_internal_stake' => false]);
        $this->assertFalse(BlockchainMode::allowInternalStakeCreate());

        config(['income.allow_internal_stake' => true]);
        $this->assertTrue(BlockchainMode::allowInternalStakeCreate());
    }
}
