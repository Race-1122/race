@php use App\Support\MemberCode; @endphp
<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <form wire:submit.prevent="searchEntries" class="flex gap-2 flex-wrap items-end">
        <div class="grow min-w-[200px]">
            <label class="text-sm font-medium">{{ __('Search') }}</label>
            <input type="text" wire:model="search" class="fi-input w-full mt-1" placeholder="{{ __('ID, RC, email, wallet') }}">
        </div>
        <x-filament::button type="submit">{{ __('Search') }}</x-filament::button>
        <x-filament::button tag="a" :href="\App\Filament\Pages\Data\DataTeamStructurePage::getUrl()" color="gray">{{ __('Clear') }}</x-filament::button>
    </form>
</x-filament::section>
<div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 dark:bg-gray-800">
        <tr>
            <th class="p-2 text-start">ID</th>
            <th class="p-2 text-start">{{ __('Member') }}</th>
            <th class="p-2 text-start">{{ __('Sponsor') }}</th>
            <th class="p-2 text-start">{{ __('Team') }}</th>
            <th class="p-2">{{ __('Withdraw') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($members as $m)
            <tr class="border-t border-gray-100 dark:border-gray-800">
                <td class="p-2">{{ $m->id }}</td>
                <td class="p-2">{{ MemberCode::format($m->member_number) }} · {{ $m->email }}</td>
                <td class="p-2">{{ $m->referrer ? MemberCode::format($m->referrer->member_number).' · '.$m->referrer->email : '—' }}</td>
                <td class="p-2">{{ $m->direct_team_count ?? 0 }}</td>
                <td class="p-2 text-center">
                    @if ($m->withdrawals_disabled)
                        <x-filament::button size="xs" wire:click="enableWithdrawals({{ $m->id }})">{{ __('ON') }}</x-filament::button>
                    @else
                        <x-filament::button size="xs" color="warning" wire:click="disableWithdrawals({{ $m->id }})">{{ __('OFF') }}</x-filament::button>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-3">{{ $members->links() }}</div>