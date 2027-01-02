<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\User;
use App\Services\Income\ReferralTree;
use App\Support\MemberCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Filament\Notifications\Notification;
class DataChangeSponsorPage extends DataBridgePage
{
    public ?int $user_id = null;

    public ?int $new_sponsor_user_id = null;

    protected static ?string $slug = 'change-sponsor';

    public function mount(): void
    {
        $this->user_id = request()->integer('user_id') ?: null;
        $this->new_sponsor_user_id = request()->integer('new_sponsor_user_id') ?: null;
    }

    protected function orchidView(): string
    {
        return 'filament.partials.change-sponsor';
    }

protected function pageData(): array
    {
        $userId = (int) ($this->user_id ?? 0);
        $sponsorId = (int) ($this->new_sponsor_user_id ?? 0);
        $user = $userId > 0 ? User::query()->with('referrer:id,name,email,member_number')->find($userId) : null;
        $sponsor = $sponsorId > 0 ? User::query()->find($sponsorId) : null;

        $memberPreview = __('Enter member user ID and click Load.');
        if ($user) {
            $current = $user->referrer
                ? MemberCode::format($user->referrer->member_number).' · '.$user->referrer->email
                : __('none');
            $memberPreview = MemberCode::format($user->member_number).' · '.$user->email.' · '.__('current sponsor').': '.$current;
        }

        $sponsorPreview = __('Enter new sponsor user ID (optional until Save).');
        if ($sponsor) {
            $sponsorPreview = MemberCode::format($sponsor->member_number).' · '.$sponsor->email.($sponsor->is_blocked ? ' · '.__('BLOCKED') : '');
        }

        return [
            'user_id' => $user?->id,
            'new_sponsor_user_id' => $sponsor?->id,
            'member_preview' => $memberPreview,
            'sponsor_preview' => $sponsorPreview,
        ];
    }

    public function load(): RedirectResponse
    {
        $params = array_filter([
            'user_id' => $this->user_id,
            'new_sponsor_user_id' => $this->new_sponsor_user_id,
        ]);

        return redirect(static::getUrl($params));
    }

    public function save(ReferralTree $tree): RedirectResponse
    {
        $userId = (int) ($this->user_id ?? 0);
        $sponsorId = (int) ($this->new_sponsor_user_id ?? 0);
        if ($userId < 1 || $sponsorId < 1) {
            throw ValidationException::withMessages([
                'user_id' => __('Load member and new sponsor IDs first.'),
            ]);
        }

        if ($userId === $sponsorId) {
            throw ValidationException::withMessages([
                'new_sponsor_user_id' => __('Member cannot be their own sponsor.'),
            ]);
        }

        $user = User::query()->findOrFail($userId);
        $sponsor = User::query()->findOrFail($sponsorId);

        $downlineIds = $tree->allReferralDescendantIds($userId);
        if (in_array($sponsorId, $downlineIds, true)) {
            throw ValidationException::withMessages([
                'new_sponsor_user_id' => __('Cannot place member under their own downline (cycle).'),
            ]);
        }

        $oldSponsorId = $user->referred_by;
        $user->forceFill([
            'referred_by' => $sponsor->id,
            'joined_with_code' => $sponsor->referral_code ?: $user->joined_with_code,
        ])->save();

        Notification::make()->title(__('Moved :member under :sponsor (was sponsor id :old).', [
            'member' => MemberCode::format($user->member_number),
            'sponsor' => MemberCode::format($sponsor->member_number),
            'old' => $oldSponsorId !== null ? (string) $oldSponsorId : __('none'),
        ]))->send();

        return redirect(static::getUrl([
            'user_id' => $user->id,
            'new_sponsor_user_id' => $sponsor->id,
        ]));
    }
}
