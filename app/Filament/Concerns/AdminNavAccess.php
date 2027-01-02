<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

trait AdminNavAccess
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasAccess('platform.data') === true;
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->hasAccess('platform.data') === true;
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->hasAccess('platform.data') === true;
    }
}