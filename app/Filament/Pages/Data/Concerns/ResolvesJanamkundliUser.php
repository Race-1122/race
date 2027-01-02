<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data\Concerns;

use App\Models\User;

trait ResolvesJanamkundliUser
{
    protected function resolveQuickUser(string $raw): ?User
    {
        $search = trim($raw);
        if ($search === '') {
            return null;
        }

        if (preg_match('/^0x[a-fA-F0-9]{40}$/', $search) === 1) {
            $wallet = strtolower($search);

            return User::query()->whereRaw('LOWER(wallet_address) = ?', [$wallet])->first();
        }

        if (ctype_digit($search)) {
            $byId = User::query()->find((int) $search);
            if ($byId) {
                return $byId;
            }
        }

        $digits = preg_replace('/\D+/', '', $search);
        if ($digits !== null && $digits !== '') {
            $memberNo = (int) ltrim($digits, '0');
            if ($memberNo > 0) {
                $byMember = User::query()->where('member_number', $memberNo)->first();
                if ($byMember) {
                    return $byMember;
                }
            }
        }

        return User::query()
            ->where(function ($q) use ($search): void {
                $q->where('email', $search)->orWhere('referral_code', $search);
            })
            ->first();
    }
}