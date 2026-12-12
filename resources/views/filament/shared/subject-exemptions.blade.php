<x-filament-panels::page>
    @if ($this->classId === null)
        {{-- Step 1: pick a class. --}}
        @php $cards = $this->getExemptionClassCards(); @endphp

        @if ($cards->isEmpty())
            <x-filament::empty-state icon="heroicon-o-academic-cap">
                <x-slot name="heading">{{ __('No classes available.') }}</x-slot>
            </x-filament::empty-state>
        @else
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
                @foreach ($cards as $card)
                    <a
                        href="{{ $this->getExemptionsClassUrl($card['class']->id) }}"
                        class="group flex flex-col gap-y-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-950/5 transition-all duration-150 hover:shadow-md dark:bg-gray-900 dark:ring-white/10"
                    >
                        <div class="flex items-center gap-x-2">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary-50 dark:bg-primary-950">
                                <x-heroicon-o-academic-cap class="h-4 w-4 text-primary-600 dark:text-primary-400" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-xs font-semibold text-gray-900 dark:text-white">
                                    {{ $card['class']->name }}
                                </h3>
                                @if ($card['class']->level)
                                    <x-filament::badge :color="$card['class']->level->getColor()" size="sm">
                                        {{ $card['class']->level->getLabel() }}
                                    </x-filament::badge>
                                @endif
                            </div>
                        </div>

                        <p class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">
                            {{ $card['student_count'] }}
                            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ __('students exempted') }}</span>
                        </p>

                        <div class="flex flex-col gap-y-2 border-t border-gray-200 pt-3 text-xs dark:border-white/10 sm:text-sm">
                            <div class="flex items-center gap-x-1">
                                <x-heroicon-o-no-symbol class="h-4 w-4 shrink-0 text-gray-400" />
                                <span class="truncate text-gray-500 dark:text-gray-400">{{ __('Exemptions') }} :</span>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $card['exemption_count'] }}</span>
                            </div>
                            <div class="flex items-center gap-x-1">
                                <x-heroicon-o-calendar class="h-4 w-4 shrink-0 text-gray-400" />
                                <span class="truncate text-gray-500 dark:text-gray-400">{{ __('Session') }} :</span>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $card['session_label'] }}</span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    @else
        {{-- Step 2: the class's exemptions. --}}
        <div>
            <a href="{{ $this->getExemptionsIndexUrl() }}" class="inline-flex items-center gap-x-1 text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">
                <x-heroicon-o-arrow-left class="h-4 w-4" />
                {{ __('All classes') }}
            </a>
        </div>

        {{ $this->table }}
    @endif
</x-filament-panels::page>
