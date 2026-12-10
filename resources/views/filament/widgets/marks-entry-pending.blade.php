<x-filament-widgets::widget>
    <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:p-4">
        <h2 class="mb-3 flex items-center gap-x-1.5 text-sm font-semibold text-gray-900 dark:text-white sm:text-base">
            <x-heroicon-o-pencil-square class="h-4 w-4 text-warning-500 sm:h-5 sm:w-5" />
            {{ __('Marks Entry Pending') }}
        </h2>

        @if (count($items) === 0)
            <div class="flex items-center gap-x-2 rounded-lg bg-success-50 p-3 text-xs text-success-700 dark:bg-success-950 dark:text-success-300 sm:text-sm">
                <x-heroicon-o-check-circle class="h-5 w-5 shrink-0" />
                <span>{{ __('No marks are left in the running exams.') }}</span>
            </div>
        @else
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($items as $item)
                    <a
                        href="{{ $item['url'] }}"
                        class="flex items-center gap-x-3 rounded-lg border border-gray-200 p-2.5 transition-colors duration-150 hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5 sm:p-3"
                    >
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-warning-50 text-warning-600 dark:bg-warning-950 dark:text-warning-400 sm:h-10 sm:w-10">
                            <x-heroicon-o-pencil-square class="h-5 w-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold text-gray-900 dark:text-white sm:text-sm">{{ $item['label'] }}</p>
                            <p class="text-xs font-bold text-warning-600 dark:text-warning-400 sm:text-sm">{{ $item['count'] }}</p>
                            <p class="truncate text-xs text-gray-500 dark:text-gray-400" title="{{ $item['subjects'] }}">{{ $item['subjects'] }}</p>
                        </div>
                        <x-heroicon-o-chevron-right class="h-4 w-4 shrink-0 text-gray-400" />
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
