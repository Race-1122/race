<?php

namespace App\Console\Commands;

use App\Models\PlatformRole;
use App\Models\User;
use App\Support\PlatformPermissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class GrantPlatformAdminCommand extends Command
{
    protected $signature = 'platform:grant-admin
                            {email? : User email to promote}
                            {--id= : User id instead of email}
                            {--password= : Optional password to set for panel login}';

    protected $description = 'Grant full Filament admin permissions (and Admin role) to an existing user';

    public function handle(): int
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return self::FAILURE;
        }

        $perms = PlatformPermissions::allGranted();
        $user->forceFill(['permissions' => $perms])->save();

        if ($this->option('password')) {
            $user->forceFill([
                'password' => Hash::make((string) $this->option('password')),
            ])->save();
            $this->info('Password updated for admin login.');
        }

        $this->ensureAdminRole($user);

        $this->info("Admin access granted to {$user->email} (id {$user->id}).");
        $this->line('Login at: '.PlatformPermissions::panelUrl().'/login');

        return self::SUCCESS;
    }

    private function ensureAdminRole(User $user): void
    {
        $role = PlatformRole::query()->firstOrCreate(
            ['slug' => 'admin'],
            [
                'name' => 'Admin',
                'permissions' => PlatformPermissions::allGranted(),
            ],
        );

        $role->forceFill(['permissions' => PlatformPermissions::allGranted()])->save();
        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    private function resolveUser(): ?User
    {
        $id = $this->option('id');

        if ($id !== null) {
            $user = User::query()->find($id);

            if ($user === null) {
                $this->error("No user with id {$id}.");

                return null;
            }

            return $user;
        }

        $email = $this->argument('email') ?? $this->ask('Email of the user to promote');

        if (! is_string($email) || $email === '') {
            $this->error('Email is required.');

            return null;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No user found for {$email}.");

            return null;
        }

        return $user;
    }
}