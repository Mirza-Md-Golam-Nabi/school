@php
    $routineSet = $this->routineSet;
    $cells = $this->cells;
    $today = $this->today();
@endphp

<x-filament-panels::page>
    @if (! $routineSet)
        <x-filament::empty-state
            icon="heroicon-o-calendar-days"
            heading="No routine yet"
            description="এখনো আপনার ক্লাসের কোনো রুটিন প্রকাশ হয়নি।"
        />
    @else
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $routineSet->name }} · Session {{ $routineSet->session_year }}</p>

            <div class="flex flex-wrap gap-2">
                @foreach (config('app.available_locales') as $languageCode => $languageLabel)
                    <x-filament::button
                        tag="a"
                        :href="route('class-routines.student.pdf', ['language' => $languageCode])"
                        icon="heroicon-o-arrow-down-tray"
                        color="gray"
                        size="sm"
                    >
                        PDF ({{ $languageLabel }})
                    </x-filament::button>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-gray-50 dark:bg-white/5">
                        <th class="border-b border-r border-gray-200 px-3 py-2 text-left font-semibold text-gray-700 dark:border-white/10 dark:text-gray-200">Day</th>
                        @foreach ($routineSet->periods as $period)
                            <th class="min-w-28 border-b border-r border-gray-200 px-2 py-2 text-center font-semibold text-gray-700 dark:border-white/10 dark:text-gray-200">
                                <div>{{ $period->name }}</div>
                                <div class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $period->timeRange(true) }}</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($routineSet->workingDays() as $weekDay)
                        <tr @class(['bg-primary-50/50 dark:bg-primary-950/50' => $weekDay->value === $today])>
                            <th class="whitespace-nowrap border-b border-r border-gray-200 px-3 py-2 text-left font-semibold text-gray-800 dark:border-white/10 dark:text-gray-100">
                                {{ __($weekDay->getLabel()) }}
                            </th>
                            @foreach ($routineSet->periods as $period)
                                @if ($period->is_break)
                                    <td class="border-b border-r border-gray-200 bg-gray-100 text-center text-xs text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">{{ $period->name }}</td>
                                    @continue
                                @endif
                                <td class="border-b border-r border-gray-200 px-2 py-1.5 text-center dark:border-white/10">
                                    @foreach ($cells->get($weekDay->value.'|'.$period->id, collect()) as $entry)
                                        <div class="leading-tight">
                                            <span class="font-medium text-gray-900 dark:text-white">{{ $entry->subject?->display_name ?? '-' }}</span><br>
                                            <span class="text-xs text-gray-600 dark:text-gray-400">{{ $entry->teacher?->user?->name }}</span>
                                        </div>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
