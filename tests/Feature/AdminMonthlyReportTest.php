<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Admin\MonthlyFinanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
            'net_usd' => 90,
            'destination_address' => '0x1234567890123456789012345678901234567890',
            'status' => Withdrawal::STATUS_COMPLETED,
        ]);
        Withdrawal::query()->whereKey($row->id)->update([
            'created_at' => $day,
            'updated_at' => $day,
        ]);

        $report = app(MonthlyFinanceReportService::class)->build('2026-12-10', '2026-12-10');

        $this->assertSame('1', (string) $report['withdrawal']['request_count']);
        $this->assertSame('100.00', $report['withdrawal']['gross_usd']);
    }

    public function test_admin_monthly_report_screen_loads(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.data.monthly-report'))
            ->assertOk();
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