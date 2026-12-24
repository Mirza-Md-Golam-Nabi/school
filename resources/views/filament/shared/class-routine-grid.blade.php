@php
    use Illuminate\Support\Js;

    $routineSet = $this->routineSet;
    $periods = $this->periods;
    $rows = $this->rows;
    $cells = $this->cells;
    $clashes = $this->clashes;
    $clashLines = $this->clashLines;
    $canManage = $this->canManage();
    $workingDays = $routineSet->workingDays();
    $maxPerDay = $routineSet->max_teacher_periods_per_day;
    $clashCountByDay = collect($clashLines)->countBy('day');
@endphp

<x-filament-panels::page>
    {{-- Status --}}
    <div class="flex flex-wrap items-center gap-2">
        <x-filament::badge :color="$routineSet->isPublished() ? 'success' : 'gray'">
            {{ $routineSet->isPublished() ? 'Published' : 'Draft' }}
        </x-filament::badge>
        <x-filament::badge color="info">Session {{ $routineSet->session_year }}</x-filament::badge>
        @unless ($routineSet->is_active)
            <x-filament::badge color="warning">Inactive</x-filament::badge>
        @endunless

        @if ($clashLines === [])
            <span class="inline-flex items-center gap-1 text-sm text-success-600 dark:text-success-400">
                <x-heroicon-o-check-circle class="h-4 w-4" /> কোনো শিক্ষক বা রুমের সময়-সংঘর্ষ নেই
            </span>
        @else
            <span class="inline-flex items-center gap-1 text-sm font-semibold text-danger-600 dark:text-danger-400">
                <x-heroicon-o-exclamation-triangle class="h-4 w-4" /> {{ count($clashLines) }}টি ঘরে শিক্ষক বা রুমের সময়-সংঘর্ষ
            </span>
        @endif
    </div>

    {{-- Clash list --}}
    @if ($clashLines !== [])
        <div class="rounded-xl bg-danger-50 p-3 ring-1 ring-danger-600/20 dark:bg-danger-950 dark:ring-danger-400/20" data-routine-clashes>
            <p class="mb-1 text-sm font-semibold text-danger-700 dark:text-danger-400">একই শিক্ষক বা একই রুম একই সময়ে একাধিক জায়গায়:</p>
            <ul class="space-y-0.5 text-sm text-danger-700 dark:text-danger-300">
                @foreach ($clashLines as $line)
                    <li>
                        <button type="button" wire:click="selectDay('{{ $line['day'] }}')" class="text-left hover:underline">
                            <span class="font-semibold">{{ $line['day_label'] }}</span> - {{ $line['text'] }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($periods->isEmpty() || $rows === [])
        <x-filament::empty-state
            icon="heroicon-o-calendar-days"
            heading="Routine is not ready yet"
            description="Add periods and classes to this routine first (Periods & Classes)."
        />
    @else
        {{-- Day tabs --}}
        <x-filament::tabs>
            @foreach ($workingDays as $weekDay)
                <x-filament::tabs.item
                    :active="$day === $weekDay->value"
                    wire:click="selectDay('{{ $weekDay->value }}')"
                    :badge="$clashCountByDay->get($weekDay->value)"
                    badge-color="danger"
                >
                    {{ __($weekDay->getLabel()) }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>

        {{-- Class view / teacher view --}}
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button size="sm" :color="$viewMode === 'class' ? 'primary' : 'gray'" icon="heroicon-o-building-library" wire:click="selectViewMode('class')">
                Class view
            </x-filament::button>
            <x-filament::button size="sm" :color="$viewMode === 'teacher' ? 'primary' : 'gray'" icon="heroicon-o-user-group" wire:click="selectViewMode('teacher')">
                Teacher view
            </x-filament::button>
        </div>

        @if ($viewMode === 'teacher')
            {{-- Teacher view: a row per teacher, empty cells are free periods --}}
            <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" data-teacher-view>
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 dark:bg-white/5">
                            <th class="sticky left-0 z-10 border-b border-r border-gray-200 bg-gray-50 px-3 py-2 text-left font-semibold text-gray-700 dark:border-white/10 dark:bg-gray-800 dark:text-gray-200">Teacher</th>
                            @foreach ($periods as $period)
                                <th class="min-w-32 border-b border-r border-gray-200 px-2 py-2 text-center font-semibold text-gray-700 dark:border-white/10 dark:text-gray-200">
                                    <div>{{ $period->name }}</div>
                                    <div class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $period->timeRange() }}</div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->teacherRows as $teacherId => $teacherName)
                            <tr>
                                <th class="sticky left-0 z-10 whitespace-nowrap border-b border-r border-gray-200 bg-white px-3 py-2 text-left font-semibold text-gray-800 dark:border-white/10 dark:bg-gray-900 dark:text-gray-100">{{ $teacherName }}</th>
                                @foreach ($periods as $period)
                                    @if ($period->is_break)
                                        <td class="border-b border-r border-gray-200 bg-gray-100 text-center text-xs text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">{{ $period->name }}</td>
                                        @continue
                                    @endif
                                    @php
                                        $entries = $this->teacherCells->get($teacherId)?->get($period->id) ?? collect();
                                        $hasClash = $entries->count() > 1 || $entries->contains(fn ($entry) => $clashes->has($entry->id));
                                    @endphp
                                    <td class="border-b border-r border-gray-200 px-2 py-1.5 align-top dark:border-white/10"
                                        @if ($hasClash) style="background-color: rgba(239, 68, 68, 0.15); box-shadow: inset 0 0 0 2px rgb(239, 68, 68);" data-clash @endif>
                                        @forelse ($entries as $entry)
                                            <div class="leading-tight {{ $loop->last ? '' : 'mb-1' }}">
                                                <span class="font-medium text-gray-900 dark:text-white">{{ $entry->classSectionLabel() }}</span>
                                                @if ($entry->group)
                                                    <span class="text-[10px] text-gray-500">({{ $entry->group->display_name }})</span>
                                                @endif
                                                <br><span class="text-xs text-gray-600 dark:text-gray-400">{{ $entry->subject?->display_name ?? '-' }}</span>
                                            </div>
                                        @empty
                                            <span class="text-xs text-success-600 dark:text-success-400">Free</span>
                                        @endforelse
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ $periods->count() + 1 }}" class="px-3 py-4 text-center text-sm text-gray-500">এখনো কোনো শিক্ষক বসানো হয়নি।</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
        {{-- Grid --}}
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" x-data="{ dragFrom: null }">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-gray-50 dark:bg-white/5">
                        <th class="sticky left-0 z-10 border-b border-r border-gray-200 bg-gray-50 px-3 py-2 text-left font-semibold text-gray-700 dark:border-white/10 dark:bg-gray-800 dark:text-gray-200">
                            Class
                        </th>
                        @foreach ($periods as $period)
                            <th class="min-w-32 border-b border-r border-gray-200 px-2 py-2 text-center font-semibold text-gray-700 dark:border-white/10 dark:text-gray-200">
                                <div>{{ $period->name }}</div>
                                <div class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $period->timeRange() }}</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th class="sticky left-0 z-10 whitespace-nowrap border-b border-r border-gray-200 bg-white px-3 py-2 text-left font-semibold text-gray-800 dark:border-white/10 dark:bg-gray-900 dark:text-gray-100">
                                {{ $row['label'] }}
                            </th>

                            @foreach ($periods as $period)
                                @if ($period->is_break)
                                    <td class="border-b border-r border-gray-200 bg-gray-100 text-center text-xs text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">
                                        {{ $period->name }}
                                    </td>
                                    @continue
                                @endif

                                @php
                                    $entries = $cells->get($row['key'])?->get($period->id) ?? collect();
                                    $hasClash = $entries->contains(fn ($entry) => $clashes->has($entry->id));
                                    $arguments = ['classId' => $row['class']->id, 'sectionId' => $row['section']?->id, 'periodId' => $period->id];
                                @endphp

                                <td
                                    @if ($canManage) wire:click="mountAction('editCell', {{ Js::from($arguments) }})" @endif
                                    @class([
                                        'border-b border-r border-gray-200 px-2 py-1.5 align-top dark:border-white/10',
                                        'cursor-pointer hover:bg-primary-50 dark:hover:bg-primary-950' => $canManage && ! $hasClash,
                                        'cursor-pointer' => $canManage && $hasClash,
                                    ])
                                    @if ($hasClash) style="background-color: rgba(239, 68, 68, 0.15); box-shadow: inset 0 0 0 2px rgb(239, 68, 68);" data-clash @endif
                                    data-routine-cell="{{ $row['key'] }}-{{ $period->id }}"
                                    @if ($canManage)
                                        @if ($entries->isNotEmpty()) draggable="true" x-on:dragstart="dragFrom = { row: '{{ $row['key'] }}', period: {{ $period->id }} }" @endif
                                        x-on:dragover.prevent
                                        x-on:drop.prevent="if (dragFrom && dragFrom.row === '{{ $row['key'] }}' && dragFrom.period !== {{ $period->id }}) { $wire.swapCells('{{ $row['key'] }}', dragFrom.period, {{ $period->id }}) } dragFrom = null"
                                    @endif
                                >
                                    @forelse ($entries as $entry)
                                        @php $otherPlaces = $clashes->get($entry->id); @endphp
                                        <div
                                            class="leading-tight {{ $loop->last ? '' : 'mb-1 border-b border-dashed border-gray-200 pb-1 dark:border-white/10' }}"
                                            @if ($otherPlaces) title="এই সময় একই শিক্ষক বা রুম: {{ $otherPlaces->map(fn ($other) => $this->schedule->whereLabel($other))->implode(', ') }}" @endif
                                        >
                                            @if ($entry->group)
                                                <span class="text-[10px] font-semibold uppercase text-gray-500 dark:text-gray-400">{{ $entry->group->display_name }}</span><br>
                                            @endif
                                            <span class="font-medium text-gray-900 dark:text-white">{{ $entry->subject?->display_name ?? '-' }}</span><br>
                                            <span @class([
                                                'text-xs',
                                                'font-semibold text-danger-600 dark:text-danger-400' => $otherPlaces,
                                                'text-gray-600 dark:text-gray-400' => ! $otherPlaces,
                                            ])>{{ $entry->teacher?->user?->name ?? 'No teacher' }}</span>
                                            @php $entryRoom = $entry->effectiveRoom(); @endphp
                                            @if (filled($entryRoom) || $entry->is_auto)
                                                <br>
                                                @if (filled($entryRoom))
                                                    <span class="text-[10px] text-gray-500 dark:text-gray-400" data-room>{{ $entryRoom }}</span>
                                                @endif
                                                @if ($entry->is_auto)
                                                    <span class="text-[10px] text-primary-600 dark:text-primary-400" title="Auto Fill">✦</span>
                                                @endif
                                            @endif
                                        </div>
                                    @empty
                                        <span class="text-xs text-gray-300 dark:text-gray-600">{{ $canManage ? '+' : '' }}</span>
                                    @endforelse
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($canManage)
            <p class="text-xs text-gray-500 dark:text-gray-400">
                ঘরে ক্লিক করে বিষয় বেছে নিন - Teacher Subjects থেকে শিক্ষক নিজে থেকে বসবে। যে শিক্ষক ওই সময় অন্য ক্লাসে আছেন তার নামের পাশে "ব্যস্ত" লেখা থাকবে; তবুও বসালে ঘরটি লাল হয়ে যাবে। একই সারির একটি ঘর টেনে আরেকটি ঘরে ছাড়লে দুটোর বিষয় অদলবদল হয়। ✦ চিহ্ন মানে ঘরটি Auto Fill পূরণ করেছে।
            </p>
        @endif
        @endif

        {{-- Weekly periods per subject --}}
        @php $subjectProgress = collect($this->subjectProgress)->filter(); @endphp
        @if ($subjectProgress->isNotEmpty())
            <x-filament::section collapsible collapsed heading="Weekly Periods" description="প্রতি ক্লাসে প্রতিটি বিষয়ের সপ্তাহে কয়টি পিরিয়ড বসানো হয়েছে / কয়টি লাগবে। কম হলে লাল, বেশি হলে হলুদ।">
                <div class="space-y-2">
                    @foreach ($rows as $row)
                        @continue(empty($this->subjectProgress[$row['key']]))
                        <div class="flex flex-wrap items-center gap-1.5" data-weekly-periods="{{ $row['key'] }}">
                            <span class="mr-1 text-sm font-semibold text-gray-800 dark:text-gray-100">{{ $row['label'] }}:</span>
                            @foreach ($this->subjectProgress[$row['key']] as $progress)
                                @php
                                    $color = match (true) {
                                        $progress['required'] === null => 'gray',
                                        $progress['placed'] < $progress['required'] => 'danger',
                                        $progress['placed'] > $progress['required'] => 'warning',
                                        default => 'success',
                                    };
                                @endphp
                                <x-filament::badge :color="$color">
                                    {{ $progress['name'] }} {{ $progress['placed'] }}{{ $progress['required'] !== null ? '/'.$progress['required'] : '' }}
                                </x-filament::badge>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        {{-- Teacher load --}}
        @if ($this->teacherLoads->isNotEmpty())
            <x-filament::section collapsible collapsed heading="Teacher Load" description="প্রতিদিন কোন শিক্ষক কয়টা পিরিয়ড পড়াচ্ছেন (সব চালু রুটিন মিলিয়ে)।">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-600 dark:text-gray-300">
                                <th class="px-2 py-1">Teacher</th>
                                @foreach ($workingDays as $weekDay)
                                    <th class="px-2 py-1 text-center">{{ __($weekDay->getLabel()) }}</th>
                                @endforeach
                                <th class="px-2 py-1 text-center">Week</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->teacherLoads as $load)
                                <tr class="border-t border-gray-100 dark:border-white/5">
                                    <td class="px-2 py-1 font-medium text-gray-800 dark:text-gray-100">{{ $load['name'] }}</td>
                                    @foreach ($workingDays as $weekDay)
                                        @php $count = $load['days'][$weekDay->value] ?? 0; @endphp
                                        <td class="px-2 py-1 text-center"
                                            @if ($maxPerDay && $count > $maxPerDay) style="background-color: rgba(234, 179, 8, 0.25); font-weight: 600;" title="দিনে সর্বোচ্চ {{ $maxPerDay }}টি পিরিয়ড" @endif>
                                            {{ $count ?: '-' }}
                                        </td>
                                    @endforeach
                                    <td class="px-2 py-1 text-center font-semibold">{{ $load['total'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    @endif

</x-filament-panels::page>
