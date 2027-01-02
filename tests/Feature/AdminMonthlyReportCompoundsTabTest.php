<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VirtualStakeCompound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminMonthlyReportCompoundsTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_compounds_tab_renders_for_admin(): void
    {
        $admin = User::factory()->create([
            'permissions' => [
                'platform.index' => true,
                'platform.data' => true,
            ],
        ]);

        $member = User::factory()->create();
        $ist = config('income.claim.timezone', 'Asia/Kolkata');
        $day = Carbon::parse('2026-12-20 10:00:00', $ist)->utc();

        $row = VirtualStakeCompound::query()->create([
            'user_id' => $member->id,
            'stake_index' => 1,
            'usdt_amount' => '10.0000',
            'race_amount' => '50.00000000',
            'race_price_usdt' => '0.20000000',
            'status' => VirtualStakeCompound::STATUS_PENDING,
        ]);
        VirtualStakeCompound::query()->whereKey($row->id)->update([
            'created_at' => $day,
            'updated_at' => $day,
        ]);

        $this->actingAs($admin)
            ->get(route('platform.data.monthly-report', [
                'run' => 1,
                'filter' => [
                    'start_date' => '2026-12-05',
                    'end_date' => '2027-01-01',
                ],
                'stake_channel' => 'all',
                'tab' => 'compounds',
            ]))
            ->assertOk()
            ->assertSee('Compounds in selected period', false);
    }
}