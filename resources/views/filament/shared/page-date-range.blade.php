{{-- From / To inputs of a page using PicksPageDates, with Search and Last 30 Days --}}
<div class="flex flex-col gap-2 px-3 py-2 sm:flex-row sm:items-end">
    <div class="grid flex-1 grid-cols-2 gap-2">
        {{ $this->pageDatePicker('fromDate', 'From') }}
        {{ $this->pageDatePicker('toDate', 'To') }}
    </div>
    <div class="flex gap-2 sm:pb-0.5">
        <x-filament::button icon="heroicon-o-magnifying-glass" size="sm" wire:click="$refresh" class="flex-1 sm:flex-none">
            Search
        </x-filament::button>
        <x-filament::button color="gray" icon="heroicon-o-arrow-path" size="sm" wire:click="resetDateRange" class="flex-1 sm:flex-none">
            Last 30 Days
        </x-filament::button>
    </div>
</div>
