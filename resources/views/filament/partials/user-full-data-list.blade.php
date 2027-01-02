@php use App\Filament\Pages\Data\DataUserFullDataShowPage; use App\Support\MemberCode; @endphp
<div class="rx-janamkundli">
    <div class="rx-janamkundli__hero">
        <div>
            <p class="rx-janamkundli__eyebrow">{{ __('Members') }}</p>
            <h2 class="rx-janamkundli__title">{{ __('User janamkundli') }}</h2>
            <p class="rx-janamkundli__desc">{{ __('Search RC, User ID, email, wallet — puri member file open karo ya login as member.') }}</p>
        </div>
        <x-filament::button tag="a" :href="$back_url" color="gray" size="sm" icon="heroicon-o-squares-2x2">
            {{ __('All admin tools') }}
        </x-filament::button>
    </div>

    <div class="rx-janamkundli__grid-2">
        <x-filament::section class="rx-janamkundli__card">
            <x-slot name="heading">{{ __('Search janamkundli') }}</x-slot>
            <x-slot name="description">{{ __('Wallet 0x…, RC number, Laravel user ID, email') }}</x-slot>
            <form wire:submit.prevent="searchMembers" class="flex flex-col sm:flex-row gap-2">
                <input
                    type="text"
                    name="search"
                    wire:model="search"
                    class="fi-input grow min-w-[200px]"
                    placeholder="{{ __('RC / User ID / wallet / email') }}"
                >
                <x-filament::button type="submit" icon="heroicon-o-magnifying-glass">
                    {{ __('Search / open') }}
                </x-filament::button>
            </form>
        </x-filament::section>

        <x-filament::section class="rx-janamkundli__card rx-janamkundli__card--accent">
            <x-slot name="heading">{{ __('Member login (User ID)') }}</x-slot>
            <x-slot name="description">
                @if ($can_login_as ?? false)
                    {{ __('Purane admin jaisa: User ID / RC daalo → Login → member dashboard khulega (view-only).') }}
                @else
                    {{ __('User ID ya RC se sirf janamkundli open (watcher — login disabled).') }}
                @endif
            </x-slot>
            <form wire:submit.prevent="loginAsByLoginId" class="flex flex-col sm:flex-row gap-2">
                <input
                    type="text"
                    wire:model="loginUserId"
                    class="fi-input grow min-w-[200px]"
                    placeholder="{{ __('User ID e.g. 42 or RC0042') }}"
                    @disabled(! ($can_login_as ?? false))
                >
                <div class="flex flex-wrap gap-2">
                    @if ($can_login_as ?? false)
                        <x-filament::button
                            type="submit"
                            icon="heroicon-o-arrow-right-end-on-rectangle"
                            wire:confirm="{{ __('Open this member in view-only mode. You can look, not stake, withdraw, or change anything.') }}"
                        >
                            {{ __('Login') }}
                        </x-filament::button>
                    @endif
                    <x-filament::button type="button" wire:click="openJanamkundliByLoginId" color="gray" icon="heroicon-o-document-text">
                        {{ __('Open janamkundli') }}
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>
    </div>

    <x-filament::section class="rx-janamkundli__card mt-4">
        <x-slot name="heading">{{ __('Members list') }}</x-slot>
        <div class="rx-admin-table-panel">
            <div class="rx-admin-table-wrap">
                <table class="table rx-admin-table table-striped table-hover mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('User ID') }}</th>
                            @if ($can_login_as ?? false)
                                <th class="text-center">{{ __('Login') }}</th>
                            @endif
                            <th>{{ __('Member') }}</th>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Direct team') }}</th>
                            <th class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $u)
                            <tr wire:key="janam-user-{{ $u->id }}">
                                <td><code class="rx-janamkundli__code">{{ $u->id }}</code></td>
                                @if ($can_login_as ?? false)
                                    <td class="text-center">
                                        @if ($this->canLoginAsMember($u))
                                            <x-filament::button
                                                size="xs"
                                                wire:click="loginAsViewOnly({{ $u->id }})"
                                                wire:confirm="{{ __('Open this member in view-only mode. You can look, not stake, withdraw, or change anything.') }}"
                                                icon="heroicon-o-arrow-right-end-on-rectangle"
                                            >
                                                {{ __('Login') }}
                                            </x-filament::button>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                @endif
                                <td>{{ MemberCode::format($u->member_number) }}</td>
                                <td class="max-w-[14rem] truncate" title="{{ $u->email }}">{{ $u->name ?? '—' }}</td>
                                <td>{{ $u->direct_team_count ?? 0 }}</td>
                                <td class="text-end">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <x-filament::button tag="a" size="xs" :href="DataUserFullDataShowPage::getUrl(['user' => $u->id])" icon="heroicon-o-identification">
                                            {{ __('Janamkundli') }}
                                        </x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ ($can_login_as ?? false) ? 6 : 5 }}" class="text-center py-8 text-gray-500">{{ __('No members match this search.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $users->links() }}</div>
    </x-filament::section>
</div>