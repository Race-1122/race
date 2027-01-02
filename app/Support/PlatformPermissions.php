<?php

declare(strict_types=1);

namespace App\Support;

final class PlatformPermissions
{
    /**
     * @return array<string, bool>
     */
    public static function allGranted(): array
    {
        return [
            'platform.index' => true,
            'platform.data' => true,
            'platform.watch' => true,
            'platform.systems.users' => true,
            'platform.systems.roles' => true,
            'lending.user.block' => true,
            'lending.user.unblock' => true,
        ];
    }

    public static function panelPath(): string
    {
        return trim((string) env('ADMIN_PANEL_PATH', 'xyz'), '/');
    }

    public static function panelUrl(): string
    {
        return url('/'.self::panelPath());
    }
}