<x-filament-panels::page>
    @if ($warning = $this->missingFeeStructureWarning())
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl bg-warning-50 px-4 py-2.5 ring-1 ring-warning-600/20 dark:bg-warning-950 dark:ring-warning-400/20">
            <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0 text-warning-600 dark:text-warning-400" />
            <p class="text-sm text-warning-700 dark:text-warning-400">{{ $warning }}</p>
            @if ($feeStructuresUrl = $this->feeStructuresUrl())
                <a href="{{ $feeStructuresUrl }}" class="text-sm font-semibold text-warning-700 underline dark:text-warning-400">Fee Structures খুলুন</a>
            @endif
        </div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
