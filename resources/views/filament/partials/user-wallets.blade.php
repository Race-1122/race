<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <form wire:submit.prevent="searchEntries" class="flex gap-2">
        <input type="text" wire:model="search" class="fi-input grow" placeholder="{{ __('Search user') }}">
        <x-filament::button type="submit">{{ __('Search') }}</x-filament::button>
    </form>
</x-filament::section>
<div class="overflow-x-auto rounded-xl border">
    <table class="min-w-full text-sm">
        <thead><tr><th class="p-2">ID</th><th class="p-2">{{ __('User') }}</th><th class="p-2">{{ __('Wallet') }}</th><th></th></tr></thead>
        <tbody>
        @foreach ($user_wallets as $row)
            <tr class="border-t">
                <td class="p-2">{{ $row->id }}</td>
                <td class="p-2">{{ $row->user?->email }}</td>
                <td class="p-2 font-mono text-xs">{{ $row->wallet_address ?? $row->account_number }}</td>
                <td class="p-2"><x-filament::button size="xs" color="danger" wire:click="remove({{ $row->id }})">{{ __('Remove') }}</x-filament::button></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-3">{{ $user_wallets->links() }}</div>