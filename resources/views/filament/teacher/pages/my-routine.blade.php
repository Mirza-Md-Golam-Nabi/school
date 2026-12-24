@php
    $week = $this->week;
    $today = $this->today();
    $todayEntries = $week->get($today, collect());
    $substituteToday = $this->substituteToday;
    $coveredToday = $this->coveredToday;
@endphp

<x-filament-panels::page>
    {{-- Substitute classes today --}}
    @if ($substituteToday->isNotEmpty())
        <x-filament::section heading="আজ আপনার বদলি ক্লাস" icon="heroicon-o-arrows-right-left" icon-color="warning" data-substitute-today>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($substituteToday as $substitution)
                    <div class="rounded-lg bg-warning-50 px-3 py-2 ring-1 ring-warning-600/20 dark:bg-warning-950 dark:ring-warning-400/20">
                        <p class="text-xs font-semibold text-warning-700 dark:text-warning-300">{{ $substitution->entry->period->name }} · {{ $substitution->entry->period->timeRange(true) }}</p>
                        <p class="font-semibold text-gray-900 dark:text-white">{{ $substitution->entry->classSectionLabel() }}@if ($substitution->entry->group) ({{ $substitution->entry->group->display_name }})@endif</p>
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $substitution->entry->subject?->display_name ?? '-' }} - {{ $substitution->absentTeacher?->user?->name }}-এর বদলে</p>
                        @if ($substitution->note)
                            <p class="text-xs text-gray-500">{{ $substitution->note }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    @if ($week->isEmpty())
        <x-filament::empty-state
            icon="heroicon-o-calendar-days"
            heading="No routine yet"
            description="এখনো কোনো প্রকাশিত রুটিনে আপনার পিরিয়ড নেই।"
        />
    @else
        {{-- Today --}}
        <x-filament::section :heading="__('Today').' - '.$this->dayLabel($today)" icon="heroicon-o-sun">
            @if ($todayEntries->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">আজ আপনার কোনো ক্লাস নেই।</p>
            @else
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($todayEntries as $entry)
                        <div class="rounded-lg bg-primary-50 px-3 py-2 ring-1 ring-primary-600/20 dark:bg-primary-950 dark:ring-primary-400/20">
                            <p class="text-xs font-semibold text-primary-700 dark:text-primary-300">{{ $entry->period->name }} · {{ $entry->period->timeRange(true) }}</p>
                            <p class="font-semibold text-gray-900 dark:text-white">{{ $entry->classSectionLabel() }}@if ($entry->group) ({{ $entry->group->display_name }})@endif</p>
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $entry->subject?->display_name ?? '-' }}</p>
                            @if ($coveredToday->has($entry->id))
                                <p class="text-xs font-semibold text-warning-700 dark:text-warning-400">বদলি: {{ $coveredToday->get($entry->id)->substituteTeacher?->user?->name }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>

        {{-- Week --}}
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 text-left text-gray-700 dark:bg-white/5 dark:text-gray-200">
                        <th class="px-3 py-2">Day</th>
                        <th class="px-3 py-2">Time</th>
                        <th class="px-3 py-2">Class</th>
                        <th class="px-3 py-2">Subject</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($week as $day => $entries)
                        @foreach ($entries as $entry)
                            <tr @class([
                                'border-t border-gray-100 dark:border-white/5',
                                'bg-primary-50/50 dark:bg-primary-950/50' => $day === $today,
                            ])>
                                @if ($loop->first)
                                    <td class="px-3 py-2 align-top font-semibold text-gray-900 dark:text-white" rowspan="{{ $entries->count() }}">{{ $this->dayLabel($day) }}</td>
                                @endif
                                <td class="whitespace-nowrap px-3 py-2 text-gray-700 dark:text-gray-300">{{ $entry->period->timeRange(true) }} <span class="text-xs text-gray-500">({{ $entry->period->name }})</span></td>
                                <td class="px-3 py-2 text-gray-900 dark:text-white">{{ $entry->classSectionLabel() }}@if ($entry->group) ({{ $entry->group->display_name }})@endif</td>
                                <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $entry->subject?->display_name ?? '-' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- PDF --}}
        <div class="flex flex-wrap gap-2">
            @foreach ($this->routineSets as $routineSet)
                @foreach (config('app.available_locales') as $languageCode => $languageLabel)
                    <x-filament::button
                        tag="a"
                        :href="route('class-routines.teacher.pdf', ['routineSet' => $routineSet->id, 'language' => $languageCode])"
                        icon="heroicon-o-arrow-down-tray"
                        color="gray"
                        size="sm"
                    >
                        {{ $routineSet->name }} - PDF ({{ $languageLabel }})
                    </x-filament::button>
                @endforeach
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
