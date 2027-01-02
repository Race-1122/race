<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\PlatformRole;
use Illuminate\Support\Arr;

trait HasPlatformPermissions
{
    public function hasAccess(string $permit, bool $cache = true): bool
    {
        if ($this->permissions === null && ! $this->relationLoaded('roles')) {
            $this->load('roles');
        }

        if (is_array($this->permissions) && Arr::get($this->permissions, $permit, false) === true) {
            return true;
        }

        foreach ($this->roles as $role) {
            if (is_array($role->permissions) && Arr::get($role->permissions, $permit, false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return iterable<int, string>
     */
    public function getRoles(string $cacheKey = 'roles'): iterable
    {
        return $this->roles->pluck('slug');
    }
}