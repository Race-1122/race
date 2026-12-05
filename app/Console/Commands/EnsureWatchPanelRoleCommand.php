<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Orchid\Platform\Models\Role;

class EnsureWatchPanelRoleCommand extends Command
{
    protected $signature = 'watch:ensure-role
                            {--email= : Optional watcher login email}
                            {--password= : Password for new/updated watcher user}
                            {--name=Watcher : Display name for watcher user}';

    protected $description = 'Create Orchid Watcher role (platform.watch only) and optional watch user';

    public function handle(): int
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => 'watcher'],
            ['name' => 'Watcher'],
        );

        $role->permissions = [
            'platform.index' => true,
            'platform.watch' => true,
            // Explicitly no platform.data / systems.roles edits.
        ];
        $role->save();

        $this->info('Role ready: watcher (platform.watch read-only).');

        $email = $this->option('email');
        if (! is_string($email) || trim($email) === '') {
            $this->line('Login: /admin (or /watch) with a user that has the Watcher role.');

            return self::SUCCESS;
        }

        $email = strtolower(trim($email));
        $password = (string) ($this->option('password') ?: 'WatchOnly!'.random_int(1000, 9999));
        $name = (string) ($this->option('name') ?: 'Watcher');

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ]);
            $this->info("Created user {$email}");
            $this->warn("Password: {$password}");
        } else {
            if ($this->option('password')) {
                $user->forceFill(['password' => Hash::make($password)])->save();
                $this->info("Updated password for {$email}");
            }
        }

        if (method_exists($user, 'replaceRoles')) {
            $user->replaceRoles([$role]);
        } else {
            $user->roles()->sync([$role->id]);
        }
        $this->info("Attached Watcher role to {$email}");
        $this->line('Open /watch or /admin and sign in — menu is view-only.');

        return self::SUCCESS;
    }
}
