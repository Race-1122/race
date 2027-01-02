@php use App\Filament\Pages\Data\DataUserFullDataShowPage; use App\Support\MemberCode; @endphp
<div class="mb-4 flex flex-wrap gap-2">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <form wire:submit.prevent="searchMembers" class="flex gap-2 flex-wrap">
        <input type="text" name="search" wire:model="search" class="fi-input grow min-w-[220px]" placeholder="{{ __('RC / ID / wallet 0x…') }}">
        <x-filament::button type="submit">{{ __('Search / open janamkundli') }}</x-filament::button>
    </form>
</x-filament::section>
<div class="overflow-x-auto rounded-xl border">
    <table class="min-w-full text-sm">
        <thead><tr><th class="p-2">ID</th><th class="p-2">{{ __('Member') }}</th><th class="p-2">{{ __('Team') }}</th><th></th></tr></thead>
        <tbody>
        @foreach ($users as $u)
            <tr class="border-t">
                <td class="p-2">{{ $u->id }}</td>
                <td class="p-2">{{ MemberCode::format($u->member_number) }} · {{ $u->email }}</td>
                <td class="p-2">{{ $u->direct_team_count ?? 0 }}</td>
                <td class="p-2 flex gap-1 flex-wrap">
                    <x-filament::button tag="a" size="xs" :href="DataUserFullDataShowPage::getUrl(['user' => $u->id])">{{ __('Janamkundli') }}</x-filament::button>
                    <x-filament::button size="xs" color="gray" wire:click="loginAsViewOnly({{ $u->id }})" wire:target="loginAsViewOnly">{{ __('View as') }}</x-filament::button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-3">{{ $users->links() }}</div>