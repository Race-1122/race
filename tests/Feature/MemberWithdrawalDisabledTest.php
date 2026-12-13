<?php

namespace Tests\Feature;

use App\Models\IncomeWalletTransaction;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\UserWallet;
use App\Services\Income\VirtualIncomeWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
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
                ->where('withdrawals_disabled', true)
                ->where(
                    'withdrawal_lock_message',
                    'Withdrawals are temporarily disabled for your account. Please contact support / admin will check.',
                ));
    }

    public function test_member_can_submit_withdrawal_when_enabled(): void
    {
        $member = User::factory()->create([
            'withdrawals_disabled' => false,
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

    public function test_virtual_wallet_credit_blocked_while_withdrawal_disabled(): void
    {
        $member = User::factory()->create([
            'withdrawals_disabled' => true,
        ]);

        $this->expectException(ValidationException::class);
        app(VirtualIncomeWalletService::class)->credit(
            $member,
            IncomeWalletTransaction::TYPE_OTHER_INCOME,
            '10.0000',
        );
    }

    public function test_ledger_mirror_skips_virtual_wallet_while_withdrawal_disabled(): void
    {
        $member = User::factory()->create([
            'withdrawals_disabled' => true,
        ]);
        $entry = LedgerEntry::query()->create([
            'user_id' => $member->id,
            'entry_type' => LedgerEntry::TYPE_COMMUNITY_REFERRAL,
            'amount_usd' => '3.0000',
            'balance_after_usd' => '3.00',
            'reference_type' => 'investment',
            'reference_id' => 1,
        ]);

        $mirrored = app(VirtualIncomeWalletService::class)->mirrorLedgerEntry($entry->fresh('user'));

        $this->assertNull($mirrored);
        $this->assertDatabaseCount('income_wallet_transactions', 0);
    }
}
