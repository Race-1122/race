<?php

declare(strict_types=1);

namespace App\Orchid\Concerns;

trait RequiresPlatformDataPermission
{
    /**
     * Admin (platform.data) OR Watch panel (platform.watch).
     * Mutations / money screens stay blocked for watchers via EnsureWatchPanelReadOnly.
     */
    public function permission(): ?iterable
    {
        return ['platform.data', 'platform.watch'];
    }
}
