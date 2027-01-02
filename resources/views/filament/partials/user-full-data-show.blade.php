@php
    $d = $dossier ?? [];
@endphp
<div class="rx-janamkundli">
    <div class="rx-janamkundli__hero rx-janamkundli__hero--member">
        <span>
            <p class="rx-janamkundli__eyebrow">{{ __('Member janamkundli') }}</p>
            <h2 class="rx-janamkundli__title">{{ $member_label ?? '' }} · User #{{ $show_user_id ?? $user->id }}</h2>
            <p class="rx-janamkundli__desc">{{ $user->name ?? '' }} · {{ $user->email ?? '' }}</p>
        </span>
        <div class="flex flex-wrap gap-2 justify-end">
            <x-filament::button tag="a" :href="$back_url" color="gray" size="sm" icon="heroicon-o-arrow-left">
                {{ __('Back to search') }}
            </x-filament::button>
            @if ($can_login_as ?? false)
                <x-filament::button
                    wire:click="loginAsViewOnly"
                    size="sm"
                    icon="heroicon-o-arrow-right-end-on-rectangle"
                    wire:confirm="{{ __('Open this member in view-only mode. You can look, not stake, withdraw, or change anything.') }}"
                >
                    {{ __('Login') }}
                </x-filament::button>
            @endif
        </div>
    </div>

    @if ($can_manage_withdraw ?? false)
        <div class="rx-janamkundli__toolbar">
            <span class="text-sm text-gray-600 dark:text-gray-400">{{ __('Withdrawal control') }}:</span>
            @if (! empty($withdrawal_disabled_flag))
                <span class="rx-admin-badge rx-admin-badge--danger">{{ __('Temporary OFF') }}</span>
                <x-filament::button wire:click="enableWithdrawals" color="success" size="sm">{{ __('Withdraw ON') }}</x-filament::button>
            @else
                <span class="rx-admin-badge rx-admin-badge--success">{{ __('ON') }}</span>
                <x-filament::button wire:click="disableWithdrawals" color="warning" size="sm">{{ __('Temporary withdraw OFF') }}</x-filament::button>
            @endif
        </div>
    @else
        <div class="rx-janamkundli__toolbar">
            <span class="text-sm">{{ __('Withdrawal') }}:</span>
            @if (! empty($withdrawal_disabled_flag))
                <span class="rx-admin-badge rx-admin-badge--danger">{{ __('Temporary OFF') }}</span>
            @else
                <span class="rx-admin-badge rx-admin-badge--success">{{ __('ON') }}</span>
            @endif
        </div>
    @endif

    @include('filament.partials.user-dossier-filament', ['d' => $d, 'withdrawal_disabled_flag' => $withdrawal_disabled_flag ?? false])
</div>