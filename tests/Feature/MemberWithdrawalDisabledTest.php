<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberWithdrawalDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_cannot_submit_withdrawal_when_admin_disabled(): void
    {
        $member = User::factory()->create([
            'withdrawals_disabled' => true,
            'id_activated_at' => now(),
        ]);
        UserWallet::query()->where('user_id', $member->id)->update(['balance_usd' => 100]);
        $member->forceFill(['balance_usd' => 100])->save();

        $this->actingAs($member)
            ->post(route('withdrawals.store'), [
                'amount_usd' => '50',
                'destination_address' => '0x1234567890123456789012345678901234567890',
                'income_bucket' => 'other',
            ])
            ->assertSessionHasErrors();

        $this->actingAs($member)
            ->get(route('withdrawal'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Withdrawal')
                ->where('member_withdrawal_suspended', true)
                ->where('withdrawals_disabled', true)
                ->where(
                    'withdrawal_lock_message',
                    'Your withdrawal is temporarily off. Please contact support — admin will review your account.',
                ));
    }

    public function test_admin_withdrawal_hold_not_bypassed_by_ignore_personal_locks_env(): void
    {
        config(['income.withdrawal_ignore_personal_locks' => true]);

        $member = User::factory()->create([
            'withdrawals_disabled' => true,
            'id_activated_at' => now(),
        ]);

        $this->assertFalse($member->canRequestWithdrawal());

        $this->actingAs($member)
            ->post(route('withdrawals.store'), [
                'amount_usd' => '50',
                'destination_address' => '0x1234567890123456789012345678901234567890',
                'income_bucket' => 'other',
            ])
            ->assertSessionHasErrors();
    }

    public function test_member_can_submit_withdrawal_when_enabled(): void
    {
        $member = User::factory()->create([
            'withdrawals_disabled' => false,
            'id_activated_at' => now(),
        ]);
        UserWallet::query()->where('user_id', $member->id)->update(['balance_usd' => 100]);
        $member->forceFill(['balance_usd' => 100])->save();

        $this->actingAs($member)
            ->post(route('withdrawals.store'), [
                'amount_usd' => '50',
                'destination_address' => '0x1234567890123456789012345678901234567890',
                'income_bucket' => 'other',
            ])
            ->assertRedirect();
    }
}