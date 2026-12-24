<x-filament-panels::page>
    <div class="max-w-xs">
        <label for="promote-year" class="text-sm font-medium text-gray-700 dark:text-gray-200">
            Session Year
        </label>
        <select
            id="promote-year"
            wire:model.live="year"
            class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white"
        >
            @foreach ($this->getYearOptions() as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <p class="text-sm text-gray-600 dark:text-gray-400">
        আপনি যে ক্লাসের শ্রেণি শিক্ষক, তার ঠিক নিচের ক্লাসের শিক্ষার্থীদের এখান থেকে নিজের ক্লাসে promote করে ভর্তি করতে পারবেন।
    </p>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($this->getTargets() as $target)
            <a
                href="{{ \App\Filament\Teacher\Pages\TeacherPromoteStudentsForClass::getUrl(['classId' => $target['source']->id, 'year' => $year]) }}"
                class="group flex flex-col gap-y-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-950/5 transition-all duration-150 hover:shadow-md dark:bg-gray-900 dark:ring-white/10"
            >
                <div class="flex items-center gap-x-2">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary-50 dark:bg-primary-950">
                        <x-heroicon-o-arrow-trending-up class="h-4 w-4 text-primary-600 dark:text-primary-400" />
                    </div>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                        {{ $target['source']->name }} → {{ $target['target']->name }}
                    </h3>
                </div>

                @if ($target['section_ids'] !== null)
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        শুধু আপনার সেকশনে:
                        {{ \App\Models\Section::whereIn('id', $target['section_ids'])->orderBy('name')->pluck('name')->implode(', ') }}
                    </p>
                @endif

                <div class="flex items-end justify-between">
                    <div>
                        <p class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">
                            {{ $target['pending_count'] }}
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            promote বাকি ({{ $target['source']->name }}, {{ $target['source']->sessionLabel($year) }})
                        </p>
                    </div>

                    <x-heroicon-o-arrow-right
                        class="h-4 w-4 text-gray-300 transition-colors duration-150 group-hover:text-primary-500 dark:text-gray-600 dark:group-hover:text-primary-400"
                    />
                </div>
            </a>
        @endforeach
    </div>
</x-filament-panels::page>
