<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Orchid\Platform\Models\Role;
use Tests\TestCase;

class WatchPanelTest extends TestCase
{
    use RefreshDatabase;

    private function makeWatcher(): User
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => 'watcher'],
            ['name' => 'Watcher'],
        );
        $role->permissions = [
            'platform.index' => true,
            'platform.watch' => true,
        ];
        $role->save();

        $user = User::factory()->create([
            'email' => 'watcher@example.test',
            'password' => Hash::make('secret'),
            'permissions' => [],
        ]);

        if (method_exists($user, 'replaceRoles')) {
            $user->replaceRoles([$role]);
        } else {
            $user->roles()->sync([$role->id]);
        }

        return $user->fresh();
    }

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'permissions' => [
                'platform.index' => true,
                'platform.data' => true,
                'platform.systems.roles' => true,
                'platform.systems.users' => true,
            ],
        ]);
    }

    public function test_watch_entry_redirects_to_admin_login(): void
    {
        $this->get('/watch')->assertRedirect('/admin/login');
        $this->get('/watch/login')->assertRedirect('/admin/login');
    }

    public function test_watcher_can_open_watch_home(): void
    {
        $watcher = $this->makeWatcher();

        $this->assertTrue($watcher->hasAccess('platform.watch'));
        $this->assertFalse($watcher->hasAccess('platform.data'));

        $this->actingAs($watcher)
            ->get(route('platform.data.watch-home'))
            ->assertOk();
    }

    public function test_watcher_cannot_open_multisig_hub(): void
    {
        $watcher = $this->makeWatcher();

        $this->actingAs($watcher)
            ->get(route('platform.data.multisig-hub'))
            ->assertForbidden();
    }

    public function test_watcher_cannot_post_mutations(): void
    {
        $watcher = $this->makeWatcher();

        $this->actingAs($watcher)
            ->post(route('platform.data.watch-home'), ['_token' => csrf_token()])
            ->assertForbidden();
    }

    public function test_admin_can_still_open_watch_home_and_multisig(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('platform.data.watch-home'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('platform.data.multisig-hub'))
            ->assertOk();
    }

    public function test_watcher_can_open_read_screens_janamkundli_list(): void
    {
        $watcher = $this->makeWatcher();

        $this->actingAs($watcher)
            ->get(route('platform.data.user-full-data'))
            ->assertOk();
    }
}
