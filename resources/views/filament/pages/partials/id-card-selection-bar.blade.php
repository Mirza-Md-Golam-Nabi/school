{{-- Shown once someone is picked; the links wait for a running update so they never open an older selection. --}}
@if ($selectedCount > 0)
    <div class="sticky bottom-4 z-10 flex flex-col gap-3 rounded-xl bg-white p-3 shadow-lg ring-1 ring-gray-950/10 sm:flex-row sm:items-center dark:bg-gray-900 dark:ring-white/20">
        <div class="min-w-0 flex-1 text-sm">
            <p class="font-bold text-gray-900 dark:text-white">{{ $selectedCount }} জন সিলেক্ট করা হয়েছে</p>

            @if ($selectedCount > $selectionLimit)
                <p class="text-xs text-danger-600 dark:text-danger-400">একবারে সর্বোচ্চ {{ $selectionLimit }} জনের কার্ড নামানো যায় - কয়েকজন বাদ দিন।</p>
            @endif
        </div>

        <div class="flex flex-wrap gap-2" wire:loading.class="pointer-events-none opacity-50">
            <x-filament::button wire:click="clearIdCardSelection" icon="heroicon-o-x-mark" size="sm" color="gray">
                Clear
            </x-filament::button>

            @if ($selectedCount <= $selectionLimit)
                <x-filament::button tag="a" :href="$selectedViewUrl" target="_blank" icon="heroicon-o-eye" size="sm" color="gray">
                    View Selected
                </x-filament::button>

                <x-filament::button tag="a" :href="$selectedDownloadUrl" icon="heroicon-o-arrow-down-tray" size="sm">
                    Download Selected
                </x-filament::button>
            @endif
        </div>
    </div>
@endif
