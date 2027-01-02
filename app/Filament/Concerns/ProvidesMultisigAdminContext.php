<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\MultisigAdminContext;

trait ProvidesMultisigAdminContext
{
    /**
     * @return array<string, mixed>
     */
    protected function multisigContext(): array
    {
        return MultisigAdminContext::base();
    }
}