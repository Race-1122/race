<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Cron schedules') }}</x-slot>
    <ul class="text-sm space-y-1 list-disc ps-5">
        <li>{{ $engine_mode ?? '' }}</li>
        <li>{{ $once_per_day_note ?? '' }}</li>
        <li>{{ $roi_schedule ?? '' }}</li>
        <li>{{ $emi_schedule ?? '' }}</li>
        <li>{{ $leadership_schedule ?? '' }}</li>
        <li>{{ $rank11_schedule ?? '' }}</li>
        <li>{{ $rollover_schedule ?? '' }}</li>
    </ul>
</x-filament::section>
<x-filament::section>
    <x-slot name="heading">{{ __('Run jobs') }} · {{ $today_label ?? '' }}</x-slot>
    <p class="text-sm text-gray-600 mb-3">{{ $testing_note ?? '' }}</p>
    <div class="flex flex-wrap gap-2">
        <x-filament::button wire:click="runRoi" size="sm">{{ __('Run daily ROI') }}</x-filament::button>
        <x-filament::button wire:click="runStakeEmis" size="sm">{{ __('Release stake EMIs') }}</x-filament::button>
        <x-filament::button wire:click="runCommunityLeadership" size="sm">{{ __('Community Leadership') }}</x-filament::button>
        <x-filament::button wire:click="runRank11Monthly" size="sm">{{ __('Rank 11 monthly') }}</x-filament::button>
        <x-filament::button wire:click="runRollover" size="sm">{{ __('Holding rollover') }}</x-filament::button>
        <x-filament::button wire:click="forceRoi" color="warning" size="sm">{{ __('Force ROI (test)') }}</x-filament::button>
        <x-filament::button wire:click="forceCommunityLeadership" color="warning" size="sm">{{ __('Force Leadership (test)') }}</x-filament::button>
        <x-filament::button wire:click="purgeTodayLeadership" color="danger" size="sm">{{ __('Delete today Leadership') }}</x-filament::button>
        <x-filament::button wire:click="purgeTodayRoi" color="danger" size="sm">{{ __('Delete today ROI') }}</x-filament::button>
    </div>
</x-filament::section>