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
            <form wire:submit="searchMembers" class="flex flex-col sm:flex-row gap-2">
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
                    {{ __('User ID ya RC daalo — janamkundli kholo ya member account mein login (view-only).') }}
                @else
                    {{ __('User ID ya RC se sirf janamkundli open (watcher — login disabled).') }}
                @endif
            </x-slot>
            <div class="flex flex-col sm:flex-row gap-2">
                <input
                    type="text"
                    wire:model="loginUserId"
                    class="fi-input grow min-w-[200px]"
                    placeholder="{{ __('User ID e.g. 42 or RC0042') }}"
                >
                <div class="flex flex-wrap gap-2">
                    <x-filament::button wire:click="openJanamkundliByLoginId" color="gray" icon="heroicon-o-document-text">
                        {{ __('Open janamkundli') }}
                    </x-filament::button>
                    @if ($can_login_as ?? false)
                        <x-filament::button wire:click="loginAsByLoginId" icon="heroicon-o-arrow-right-end-on-rectangle">
                            {{ __('Login as member') }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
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
                                <td>{{ MemberCode::format($u->member_number) }}</td>
                                <td class="max-w-[14rem] truncate" title="{{ $u->email }}">{{ $u->name ?? '—' }}</td>
                                <td>{{ $u->direct_team_count ?? 0 }}</td>
                                <td class="text-end">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <x-filament::button tag="a" size="xs" :href="DataUserFullDataShowPage::getUrl(['user' => $u->id])" icon="heroicon-o-identification">
                                            {{ __('Janamkundli') }}
                                        </x-filament::button>
                                        @if ($can_login_as ?? false)
                                            <x-filament::button size="xs" color="gray" wire:click="loginAsViewOnly({{ $u->id }})" wire:target="loginAsViewOnly" icon="heroicon-o-arrow-right-end-on-rectangle">
                                                {{ __('Login') }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-8 text-gray-500">{{ __('No members match this search.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $users->links() }}</div>
    </x-filament::section>
</div>