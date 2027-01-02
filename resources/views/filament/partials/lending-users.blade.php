<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<div class="overflow-x-auto rounded-xl border mb-6">
    <table class="min-w-full text-sm">
        <thead><tr><th class="p-2">ID</th><th class="p-2">{{ __('Wallet') }}</th><th class="p-2">{{ __('Active loans') }}</th><th class="p-2">{{ __('Total') }}</th><th></th></tr></thead>
        <tbody>
        @foreach ($lending_users as $u)
            <tr class="border-t">
                <td class="p-2">{{ $u->id }}</td>
                <td class="p-2 font-mono text-xs">{{ $u->wallet_address }}</td>
                <td class="p-2">{{ $u->active_lending_positions ?? 0 }}</td>
                <td class="p-2">{{ $u->total_loan_amount ?? 0 }}</td>
                <td class="p-2 space-x-1">
                    <x-filament::button size="xs" color="danger" wire:click="$set('block_user_id', {{ $u->id }})">{{ __('Block') }}</x-filament::button>
                    <x-filament::button size="xs" color="success" wire:click="$set('unblock_user_id', {{ $u->id }})">{{ __('Unblock') }}</x-filament::button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
{{ $lending_users->links() }}
@if ($block_user_id)
<x-filament::section class="mb-4">
    <form wire:submit.prevent="blockLendingUser" class="grid gap-2 max-w-md">
        <input type="hidden" name="block_user_id" value="{{ $block_user_id }}">
        <p class="text-sm">{{ __('Block user #:id', ['id' => $block_user_id]) }}</p>
        <textarea wire:model="block_reason" name="block_reason" class="fi-input w-full" rows="3" required placeholder="{{ __('Reason') }}"></textarea>
        <x-filament::button type="submit" color="danger">{{ __('Confirm block') }}</x-filament::button>
    </form>
</x-filament::section>
@endif
@if ($unblock_user_id)
<x-filament::section>
    <form wire:submit.prevent="unblockLendingUser" class="grid gap-2 max-w-md">
        <input type="hidden" name="unblock_user_id" value="{{ $unblock_user_id }}">
        <p class="text-sm">{{ __('Unblock user #:id', ['id' => $unblock_user_id]) }}</p>
        <textarea wire:model="unblock_note" name="unblock_note" class="fi-input w-full" rows="2"></textarea>
        <x-filament::button type="submit" color="success">{{ __('Confirm unblock') }}</x-filament::button>
    </form>
</x-filament::section>
@endif