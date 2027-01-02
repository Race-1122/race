@php use App\Support\MemberCode; @endphp
<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Admin deposit') }}</x-slot>
    <form wire:submit.prevent="deposit" class="grid gap-3 max-w-md">
        <div>
            <label class="text-sm font-medium">{{ __('Member number') }}</label>
            <input type="text" name="member" class="fi-input w-full mt-1" required placeholder="1019">
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Amount USD') }}</label>
            <input type="text" name="amount_usd" class="fi-input w-full mt-1" required>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Note') }}</label>
            <input type="text" name="note" class="fi-input w-full mt-1">
        </div>
        <x-filament::button type="submit">{{ __('Credit wallet') }}</x-filament::button>
    </form>
</x-filament::section>
<h3 class="text-sm font-semibold mb-2">{{ __('Recent admin deposits') }}</h3>
<ul class="text-sm space-y-1">
    @foreach ($recent_deposits as $e)
        <li>{{ MemberCode::format($e->user?->member_number) }} · ${{ $e->amount_usd }} · #{{ $e->id }}</li>
    @endforeach
</ul>