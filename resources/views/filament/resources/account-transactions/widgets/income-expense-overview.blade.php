<x-filament-widgets::widget>
    @if ($isVisible)
        <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:p-4">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <p class="text-xs font-bold tracking-tight text-gray-900 dark:text-white sm:text-lg">
                    Income &amp; Expense Overview
                </p>

                <p class="text-xs text-gray-500 dark:text-gray-400 sm:text-sm">
                    {{ $rangeLabel }}@if ($accountName) &middot; {{ $accountName }}@endif
                </p>
            </div>

            <div class="mt-3 flex flex-wrap gap-1.5 sm:gap-2">
                @foreach ($periods as $period)
                    <button
                        type="button"
                        wire:click="selectPeriod('{{ $period->value }}')"
                        @class([
                            'rounded-lg px-2.5 py-1 text-xs font-medium ring-1 transition sm:text-sm',
                            'bg-primary-600 text-white ring-primary-600 dark:bg-primary-500 dark:ring-primary-500' => $activePeriod === $period,
                            'bg-white text-gray-700 ring-gray-950/10 hover:bg-gray-50 dark:bg-white/5 dark:text-gray-200 dark:ring-white/20 dark:hover:bg-white/10' => $activePeriod !== $period,
                        ])
                    >
                        {{ $period->getLabel() }}
                    </button>
                @endforeach
            </div>

            <div class="mt-3 grid grid-cols-2 gap-3 sm:mt-4">
                <button
                    type="button"
                    wire:click="selectType('income')"
                    class="block rounded-xl bg-white p-3 text-start shadow-sm ring-1 ring-gray-950/5 transition-shadow duration-150 hover:shadow-md dark:bg-gray-900 dark:ring-white/10 sm:p-4"
                >
                    <div class="flex items-center gap-x-2 sm:gap-x-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-success-50 dark:bg-success-950 sm:h-10 sm:w-10">
                            <x-heroicon-o-arrow-trending-up class="h-4 w-4 text-success-600 dark:text-success-400 sm:h-5 sm:w-5" />
                        </div>
                        <p class="truncate text-xs font-medium text-gray-500 dark:text-gray-400 sm:text-sm">
                            Income
                        </p>
                    </div>

                    <p class="mt-2 text-xs font-bold text-success-600 dark:text-success-400 sm:mt-3 sm:text-2xl">
                        ৳ {{ number_format($income, 2) }}
                    </p>
                </button>

                <button
                    type="button"
                    wire:click="selectType('expense')"
                    class="block rounded-xl bg-white p-3 text-start shadow-sm ring-1 ring-gray-950/5 transition-shadow duration-150 hover:shadow-md dark:bg-gray-900 dark:ring-white/10 sm:p-4"
                >
                    <div class="flex items-center gap-x-2 sm:gap-x-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-danger-50 dark:bg-danger-950 sm:h-10 sm:w-10">
                            <x-heroicon-o-arrow-trending-down class="h-4 w-4 text-danger-600 dark:text-danger-400 sm:h-5 sm:w-5" />
                        </div>
                        <p class="truncate text-xs font-medium text-gray-500 dark:text-gray-400 sm:text-sm">
                            Expense
                        </p>
                    </div>

                    <p class="mt-2 text-xs font-bold text-danger-600 dark:text-danger-400 sm:mt-3 sm:text-2xl">
                        ৳ {{ number_format($expense, 2) }}
                    </p>
                </button>
            </div>

            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                Opening Balance ও Transfer আয়-ব্যয়ে গোনা হয় না।
            </p>
        </div>
    @endif
</x-filament-widgets::widget>
