<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Member\MemberActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberActivationStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_registered_user_is_not_shown_as_active_or_full_program(): void
    {
        $user = User::factory()->create([
            'is_blocked' => false,
            'id_activated_at' => null,
            'participation_activated_at' => null,
        ]);

        $status = app(MemberActivationService::class)->statusFor($user);

        $this->assertSame('inactive', $status['member_status']);
        $this->assertSame('pending', $status['id_status']);
        $this->assertSame('inactive', $status['participation_status']);
        $this->assertSame('inactive_id', $status['income_eligibility']);
        $this->assertTrue($status['pages_locked']);
        $this->assertFalse($status['can_withdraw']);
        $this->assertSame('participation', $status['next_step']);
        $this->assertStringNotContainsString('Full program', (string) $status['income_eligibility_label']);
    }

    public function test_inactive_id_cannot_open_member_pages_or_withdraw(): void
    {
        $user = User::factory()->create([
            'is_blocked' => false,
            'id_activated_at' => null,
            'participation_activated_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('withdrawal'))
            ->assertRedirect(route('investment'));

        $this->actingAs($user)
            ->get(route('team'))
            ->assertRedirect(route('investment'));

        $this->actingAs($user)
            ->get(route('investment'))
            ->assertOk();

        $this->assertFalse($user->canRequestWithdrawal());
    }

    public function test_fifty_dollar_participation_activates_member_id_and_staking_together(): void
    {
        $user = User::factory()->create([
            'is_blocked' => false,
            'id_activated_at' => null,
            'participation_activated_at' => now(),
        ]);

        $status = app(MemberActivationService::class)->statusFor($user);

        $this->assertSame('active', $status['member_status']);
        $this->assertSame('active', $status['id_status']);
        $this->assertSame('Activated', $status['id_status_label']);
        $this->assertSame('active', $status['participation_status']);
        $this->assertSame('full', $status['income_eligibility']);
        $this->assertFalse($status['pages_locked']);
        $this->assertTrue($status['can_withdraw']);
        $this->assertSame('none', $status['next_step']);
    }

    public function test_blocked_user_is_disabled(): void
    {
        $user = User::factory()->create([
            'is_blocked' => true,
            'participation_activated_at' => now(),
        ]);

        $status = app(MemberActivationService::class)->statusFor($user);

        $this->assertSame('inactive', $status['member_status']);
        $this->assertSame('pending', $status['id_status']);
        $this->assertSame('disabled', $status['income_eligibility']);
    }
}
