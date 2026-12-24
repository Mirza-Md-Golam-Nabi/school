<x-filament-panels::page>
    @php
        $date = $this->selectedDate();
        $periods = $this->periods;
        $substitutions = $this->substitutions;
        $dayLabel = __(ucfirst(strtolower($date->englishDayOfWeek)));
    @endphp

    {{ $this->form }}

    @if (filled($this->data['teacher_id'] ?? null))
        <x-filament::section :heading="$date->format('d M Y').' ('.$dayLabel.')'" data-absent-periods>
            @if ($periods->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">এই দিনে প্রকাশিত কোনো রুটিনে এই শিক্ষকের পিরিয়ড নেই।</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-gray-600 dark:border-white/10 dark:text-gray-300">
                                <th class="px-2 py-2">Period</th>
                                <th class="px-2 py-2">Class</th>
                                <th class="px-2 py-2">Subject</th>
                                <th class="px-2 py-2">Substitute</th>
                                <th class="px-2 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($periods as $entry)
                                @php $substitution = $substitutions->get($entry->id); @endphp
                                <tr class="border-b border-gray-100 dark:border-white/5" data-absent-period="{{ $entry->id }}">
                                    <td class="px-2 py-2">{{ $entry->period->name }} <span class="text-xs text-gray-500">({{ $entry->period->timeRange() }})</span></td>
                                    <td class="px-2 py-2">{{ $entry->classSectionLabel() }}@if ($entry->group) <span class="text-xs text-gray-500">({{ $entry->group->display_name }})</span>@endif</td>
                                    <td class="px-2 py-2">{{ $entry->subject?->display_name ?? '-' }}</td>
                                    <td class="px-2 py-2">
                                        @if ($substitution)
                                            <span class="font-medium text-success-700 dark:text-success-400">{{ $substitution->substituteTeacher?->user?->name }}</span>
                                            @if ($substitution->note)
                                                <br><span class="text-xs text-gray-500">{{ $substitution->note }}</span>
                                            @endif
                                        @else
                                            <span class="text-xs text-danger-600 dark:text-danger-400">কেউ নেই</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-2 py-2 text-right">
                                        {{ ($this->assignAction)(['entryId' => $entry->id]) }}
                                        @if ($substitution)
                                            {{ ($this->removeAction)(['entryId' => $entry->id]) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif

    <x-filament::section heading="All substitutions on this day" collapsible data-day-substitutions>
        @if ($substitutions->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">এই দিনে কোনো বদলি নেই।</p>
        @else
            <ul class="space-y-1 text-sm">
                @foreach ($substitutions->sortBy(fn ($substitution) => $substitution->entry?->period?->startMinute()) as $substitution)
                    <li>
                        <span class="font-semibold">{{ $substitution->entry?->period?->timeRange() }}</span>
                        - {{ $substitution->entry?->classSectionLabel() }}, {{ $substitution->entry?->subject?->display_name }}:
                        {{ $substitution->absentTeacher?->user?->name ?? '-' }} → <span class="font-medium text-success-700 dark:text-success-400">{{ $substitution->substituteTeacher?->user?->name }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

</x-filament-panels::page>
