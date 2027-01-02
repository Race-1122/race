<?php

namespace Tests\Feature;

use App\Models\BlockchainEngineStake;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Admin\MonthlyFinanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Orchid\Support\Testing\ScreenTesting;
use Tests\TestCase;

class AdminMonthlyReportTest extends TestCase
{
    use RefreshDatabase;
    use ScreenTesting;

    public function test_report_service_aggregates_withdrawals_in_ist_range(): void
    {
        $user = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-10 12:00:00', $ist)->utc();

        $row = Withdrawal::query()->create([
            'user_id' => $user->id,
            'amount_usd' => 100,
            'fee_usd' => 10,
            'team_reward_usd' => 10,
            'admin_fee_usd' => 1,
            'net_usd' => 90,
            'destination_address' => '0x1234567890123456789012345678901234567890',
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);
        Withdrawal::query()->whereKey($row->id)->update([
            'created_at' => $day,
            'updated_at' => $day,
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);

        $report = app(MonthlyFinanceReportService::class)->build('2026-12-10', '2026-12-10');

        $this->assertSame('1', (string) $report['withdrawal']['request_count']);
        $this->assertSame('100.00', $report['withdrawal']['gross_usd']);
        $this->assertSame('89.00', $report['withdrawal']['paid_net_usd']);
        $this->assertTrue($report['withdrawal']['list_reconciled']);
        $this->assertSame('89.00', $report['withdrawal']['list_paid_net_usd']);
    }

    public function test_withdrawal_summary_skips_legacy_zero_gross_rows(): void
    {
        $user = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-11 12:00:00', $ist)->utc();

        $legacy = Withdrawal::query()->create([
            'user_id' => $user->id,
            'amount_usd' => 0,
            'fee_usd' => 0,
            'net_usd' => 500,
            'destination_address' => '0x1234567890123456789012345678901234567890',
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);
        $ok = Withdrawal::query()->create([
            'user_id' => $user->id,
            'amount_usd' => 50,
            'fee_usd' => 5,
            'team_reward_usd' => 5,
            'admin_fee_usd' => 0,
            'net_usd' => 45,
            'destination_address' => '0x1234567890123456789012345678901234567890',
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);
        Withdrawal::query()->whereIn('id', [$legacy->id, $ok->id])->update([
            'created_at' => $day,
            'updated_at' => $day,
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);

        $report = app(MonthlyFinanceReportService::class)->build('2026-12-11', '2026-12-11');

        $this->assertSame('50.00', $report['withdrawal']['gross_usd']);
        $this->assertSame('45.00', $report['withdrawal']['paid_net_usd']);
    }

    public function test_admin_monthly_report_screen_loads(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.data.monthly-report'))
            ->assertOk()
            ->assertSee(__('This month (automatic)'), false);
    }

    public function test_custom_period_summary_only_after_apply(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.data.monthly-report', [
                'run' => 1,
                'filter' => [
                    'start_date' => '2026-10-01',
                    'end_date' => '2026-12-31',
                ],
            ]))
            ->assertOk()
            ->assertSee(__('Company fund report'), false);
    }

    public function test_company_fund_matches_participation_principal_sum(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('blockchain_participations')) {
            $this->markTestSkipped('participations table missing');
        }

        $user = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-22 09:00:00', $ist)->utc();

        $pid = \Illuminate\Support\Facades\DB::table('blockchain_participations')->insertGetId([
            'user_id' => $user->id,
            'wallet_address' => '0xdddddddddddddddddddddddddddddddddddddddd',
            'tx_hash' => '0x'.str_repeat('e', 64),
            'stake_index' => 9,
            'principal_usdt' => 250,
            'lock_seconds' => 0,
            'daily_rate_bps' => 0,
            'contract_address' => '0xcccccccccccccccccccccccccccccccccccccccc',
            'created_at' => $day,
            'updated_at' => $day,
            'synced_at' => $day,
        ]);

        $report = app(MonthlyFinanceReportService::class)->build('2026-12-22', '2026-12-22');

        $this->assertSame('250.00', $report['company_fund']['stake_fund_usd']);
        $this->assertSame(1, $report['company_fund']['stake_fund_rows']);
    }

    public function test_wallet_race_channel_totals_respect_source_and_search(): void
    {
        $user = User::factory()->create(['member_number' => 'RC9999']);
        $other = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-20 10:00:00', $ist)->utc();

        foreach ([[$user, BlockchainEngineStake::SOURCE_WALLET_RACE, 40], [$other, BlockchainEngineStake::SOURCE_ICO, 99]] as [$u, $src, $usd]) {
            $stake = BlockchainEngineStake::query()->create([
                'user_id' => $u->id,
                'wallet_address' => '0x'.substr(md5((string) $u->id), 0, 40),
                'stake_index' => (int) $u->id,
                'principal_usdt' => $usd,
                'staked_race' => 1000,
                'stake_price_usdt' => 0.04,
                'lock_seconds' => 0,
                'daily_rate_bps' => 0,
                'source_type' => $src,
                'status' => BlockchainEngineStake::STATUS_ACTIVE,
                'withdrawn' => false,
                'tx_hash' => '0x'.str_repeat((string) $u->id, 64 - strlen((string) $u->id)),
                'contract_address' => '0xcccccccccccccccccccccccccccccccccccccccc',
            ]);
            BlockchainEngineStake::query()->whereKey($stake->id)->update([
                'created_at' => $day,
                'updated_at' => $day,
            ]);
        }

        $service = app(MonthlyFinanceReportService::class);
        $all = $service->stakeChannelTotals('2026-12-20', '2026-12-20', BlockchainEngineStake::SOURCE_WALLET_RACE, '');
        $found = $service->stakeChannelTotals('2026-12-20', '2026-12-20', BlockchainEngineStake::SOURCE_WALLET_RACE, 'RC9999');

        $this->assertSame(1, $all['count']);
        $this->assertSame('40.00', $all['usdt']);
        $this->assertSame(1, $found['count']);
        $this->assertSame('40.00', $found['usdt']);
    }

    public function test_withdrawal_fund_out_uses_completed_updated_at_not_request_created_at(): void
    {
        $user = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $requested = Carbon::parse('2026-12-01 10:00:00', $ist)->utc();
        $paid = Carbon::parse('2026-12-20 14:00:00', $ist)->utc();

        $row = Withdrawal::query()->create([
            'user_id' => $user->id,
            'amount_usd' => 80,
            'fee_usd' => 8,
            'team_reward_usd' => 8,
            'admin_fee_usd' => 1,
            'net_usd' => 71,
            'destination_address' => '0x1234567890123456789012345678901234567890',
            'status' => Withdrawal::STATUS_PENDING,
        ]);
        Withdrawal::query()->whereKey($row->id)->update([
            'created_at' => $requested,
            'updated_at' => $paid,
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);

        $service = app(MonthlyFinanceReportService::class);
        $early = $service->build('2026-12-01', '2026-12-05');
        $late = $service->build('2026-12-20', '2026-12-20');

        $this->assertSame('0.00', $early['withdrawal']['paid_net_usd']);
        $this->assertSame('71.00', $late['withdrawal']['paid_net_usd']);
    }

    public function test_compounds_listed_in_period(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('virtual_stake_compounds')) {
            $this->markTestSkipped('virtual_stake_compounds missing');
        }

        $user = User::factory()->create(['member_number' => 'RC7001']);
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-18 11:00:00', $ist)->utc();

        $row = \App\Models\VirtualStakeCompound::query()->create([
            'user_id' => $user->id,
            'stake_index' => 2,
            'usdt_amount' => '25.5000',
            'race_amount' => '100.00000000',
            'race_price_usdt' => '0.25500000',
            'status' => \App\Models\VirtualStakeCompound::STATUS_PENDING,
        ]);
        \App\Models\VirtualStakeCompound::query()->whereKey($row->id)->update([
            'created_at' => $day,
            'updated_at' => $day,
        ]);

        $service = app(MonthlyFinanceReportService::class);
        $report = $service->build('2026-12-18', '2026-12-18');
        $list = $service->compoundsInPeriod('2026-12-18', '2026-12-18', 'RC7001')->get();

        $this->assertSame('25.50', $report['compound']['usdt_usd']);
        $this->assertSame(1, $list->count());
    }

    public function test_stakes_in_period_respects_ist_created_at(): void
    {
        $user = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-15 10:00:00', $ist)->utc();

        $stake = BlockchainEngineStake::query()->create([
            'user_id' => $user->id,
            'wallet_address' => '0xaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
            'stake_index' => 1,
            'principal_usdt' => 50,
            'staked_race' => 1000,
            'stake_price_usdt' => 0.05,
            'lock_seconds' => 0,
            'daily_rate_bps' => 0,
            'source_type' => BlockchainEngineStake::SOURCE_WALLET_RACE,
            'status' => BlockchainEngineStake::STATUS_ACTIVE,
            'withdrawn' => false,
            'tx_hash' => '0x'.str_repeat('b', 64),
            'contract_address' => '0xcccccccccccccccccccccccccccccccccccccccc',
        ]);
        BlockchainEngineStake::query()->whereKey($stake->id)->update([
            'created_at' => $day,
            'updated_at' => $day,
        ]);
        $id = $stake->id;

        $service = app(MonthlyFinanceReportService::class);
        $stakes = $service->stakesInPeriod('2026-12-15', '2026-12-15')->get();

        $this->assertCount(1, $stakes);
        $this->assertSame($id, (int) $stakes->first()->id);
        $this->assertSame('0.050000', number_format((float) $stakes->first()->stake_price_usdt, 6));
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'permissions' => [
                'platform.index' => true,
                'platform.data' => true,
            ],
        ]);
    }
}