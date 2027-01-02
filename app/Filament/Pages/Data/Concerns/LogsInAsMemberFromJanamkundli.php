<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data\Concerns;

use App\Models\User;
use App\Services\Admin\AdminViewAsUserService;
use Filament\Notifications\Notification;

trait LogsInAsMemberFromJanamkundli
{
    protected function loginAsMember(User $target, AdminViewAsUserService $viewAs): void
    {
        $admin = request()->user();
        if ($admin === null) {
            abort(403);
        }

        $result = $viewAs->tryEnter($admin, $target);
        if (! $result['ok']) {
            Notification::make()->title($result['message'] ?? __('Could not log in as member.'))->warning()->send();

            return;
        }

        $this->redirect($result['url'], navigate: false);
    }

    public function canLoginAsMember(User $target): bool
    {
        $admin = auth()->user();
        if ($admin === null || ! $admin->hasAccess('platform.data')) {
            return false;
        }

        if ((int) $admin->id === (int) $target->id) {
            return false;
        }

        return ! app(AdminViewAsUserService::class)->isStaff($target);
    }
}