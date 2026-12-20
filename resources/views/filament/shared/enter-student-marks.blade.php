<x-filament-panels::page>
    @php
        $config = $this->getSubjectConfig();
        $students = $this->getStudents();
        // Section filter: other sections' rows stay on the page, only hidden, so their typed marks are kept.
        $sectionOptions = $this->getSectionFilterOptions($students);
        $shownStudentCount = $students->filter(fn ($student): bool => $this->isStudentInSectionFilter($student))->count();
        $hasMcq = $config?->mcq_total !== null;
        $hasWritten = $config?->written_total !== null;
        $hasPractical = $config?->practical_total !== null;
        // The CQ / MCQ / Practical names the class's marksheet prints (Institute Settings / the class).
        $marksClass = \App\Models\Classes::find($this->classId);
        $partLabel = fn (string $part): string => \App\Support\MarksheetLayout::markPartLabel($part, $marksClass);
        $absencePerPart = $this->marksAbsencePerPart();
        $attendanceEntry = $this->getAttendanceMarksEntry();
        $combinedEntries = $this->getCombinedMarksEntries();
        $isLocked = $this->isMarksEntryLocked();
        $inputClass = 'w-20 rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-center text-sm shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:cursor-not-allowed disabled:border-gray-200 disabled:bg-gray-100 disabled:text-gray-400 dark:border-gray-500 dark:bg-gray-800 dark:text-white dark:disabled:border-gray-700 dark:disabled:bg-gray-900 dark:disabled:text-gray-600';
    @endphp

    @include('filament.shared.marks-entry-draft-script')

    <div
        class="space-y-3"
        x-data="marksEntryDraft(@js(auth()->id().':'.$this->examId.':'.$this->subjectId.':'.$this->classId))"
        x-on:input="record()"
        x-on:change="record()"
        x-on:marks-saved.window="saved()"
    >

        {{-- Unsaved draft from an earlier visit (power cut, closed tab ...) --}}
        <div wire:ignore>
            <div
                x-show="pending"
                x-cloak
                class="flex flex-col gap-3 rounded-xl bg-warning-50 p-3 ring-1 ring-warning-600/20 sm:flex-row sm:items-center dark:bg-warning-400/10 dark:ring-warning-400/30"
            >
                <div class="flex flex-1 items-start gap-2">
                    <x-heroicon-o-exclamation-triangle class="mt-0.5 h-5 w-5 shrink-0 text-warning-600 dark:text-warning-400" />
                    <p class="text-xs text-warning-800 sm:text-sm dark:text-warning-200">
                        এই ব্রাউজারে আগের একটি অসংরক্ষিত খসড়া পাওয়া গেছে - <strong x-text="pendingCount"></strong> জনের মার্কস
                        (শেষ পরিবর্তন: <span x-text="pendingSavedAt"></span>)। ফিরিয়ে আনলে খসড়ার নম্বরগুলো ঘরে বসবে, তারপর Save Marks চাপতে হবে।
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-filament::button size="sm" color="warning" icon="heroicon-o-arrow-uturn-left" x-on:click="restore()">
                        খসড়া ফিরিয়ে আনুন
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-trash" x-on:click="discard()">
                        খসড়া মুছে ফেলুন
                    </x-filament::button>
                </div>
            </div>
        </div>

        @if ($isLocked)
            <div class="flex items-start gap-2 rounded-xl bg-danger-50 p-3 ring-1 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30">
                <x-heroicon-o-lock-closed class="mt-0.5 h-5 w-5 shrink-0 text-danger-600 dark:text-danger-400" />
                <p class="text-xs text-danger-800 sm:text-sm dark:text-danger-200">
                    এই পরীক্ষার রেজাল্ট প্রকাশিত হয়েছে, তাই মার্কস লক করা আছে - শুধু দেখা যাবে, বদলানো বা Excel আপলোড করা যাবে না।
                    কোনো মার্ক ঠিক করতে হলে এডমিন আগে পরীক্ষাটার Published বন্ধ করবেন।
                </p>
            </div>
        @endif

        {{-- Top Bar --}}
        <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center gap-2 px-3 py-2.5">
                <a href="{{ $this->getBackUrl() }}" x-on:click="confirmLeave($event)">
                    <x-filament::icon-button icon="heroicon-o-arrow-left" color="gray" size="sm" label="Back" />
                </a>
                <div class="flex flex-wrap items-center gap-2 ml-auto">
                    @if ($config)
                        @if ($hasWritten)
                            <x-filament::badge color="warning">{{ $partLabel('written') }} / {{ $config->written_total }}</x-filament::badge>
                        @endif
                        @if ($hasMcq)
                            <x-filament::badge color="info">{{ $partLabel('mcq') }} / {{ $config->mcq_total }}</x-filament::badge>
                        @endif
                        @if ($hasPractical)
                            <x-filament::badge color="success">{{ $partLabel('practical') }} / {{ $config->practical_total }}</x-filament::badge>
                        @endif
                        <x-filament::badge color="primary">Total: {{ $config->total_marks }}</x-filament::badge>
                        <x-filament::badge color="danger">Pass: {{ $config->pass_mark }}</x-filament::badge>
                    @endif
                </div>
            </div>
        </div>

        @php $exemptStudentLabels = $this->getExemptStudentLabels(); @endphp
        @if ($exemptStudentLabels->isNotEmpty())
            {{-- Exempted from this subject by academic rule: not on the sheet, and the subject does not count in their result. --}}
            <div class="rounded-xl bg-gray-50 px-4 py-2.5 text-sm text-gray-700 ring-1 ring-gray-950/5 dark:bg-gray-800/50 dark:text-gray-300 dark:ring-white/10">
                <span class="font-semibold">{{ __('Exempted') }} ({{ $exemptStudentLabels->count() }}):</span>
                {{ $exemptStudentLabels->implode(', ') }}
            </div>
        @endif

        @if ($students->isEmpty())
            <x-filament::empty-state icon="heroicon-o-users">
                <x-slot name="heading">এই ক্লাসে কোনো active student নেই।</x-slot>
            </x-filament::empty-state>
        @else
            {{-- Student Marks Table --}}
            <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-hidden">

                {{-- Header --}}
                <div class="flex flex-wrap items-center gap-x-1.5 gap-y-2 border-b border-gray-200 px-4 py-2.5 dark:border-gray-700">
                    <x-heroicon-o-users class="h-4 w-4 text-gray-400" />
                    <span class="text-sm font-semibold text-gray-900 dark:text-white">
                        Students ({{ $shownStudentCount === $students->count() ? $students->count() : $shownStudentCount.' / '.$students->count() }})
                    </span>
                    @if ($sectionOptions !== [])
                        <div class="ml-auto flex items-center gap-2">
                            <label for="marks-section-filter" class="text-sm text-gray-600 dark:text-gray-300">Section</label>
                            <x-filament::input.wrapper class="w-44">
                                <x-filament::input.select id="marks-section-filter" wire:model.live="sectionFilter">
                                    @foreach ($sectionOptions as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </div>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800/50">
                                <th class="w-16 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Roll</th>
                                <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Student</th>
                                @if ($hasWritten)
                                    <th class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        {{ $partLabel('written') }}
                                        <span class="block text-gray-400 normal-case font-normal">/ {{ $config->written_total }}</span>
                                    </th>
                                @endif
                                @if ($hasMcq)
                                    <th class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        {{ $partLabel('mcq') }}
                                        <span class="block text-gray-400 normal-case font-normal">/ {{ $config->mcq_total }}</span>
                                    </th>
                                @endif
                                @if ($hasPractical)
                                    <th class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        {{ $partLabel('practical') }}
                                        <span class="block text-gray-400 normal-case font-normal">/ {{ $config->practical_total }}</span>
                                    </th>
                                @endif
                                <th class="px-4 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">Total</th>
                                @if ($attendanceEntry)
                                    <th class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        {{ __('Attendance') }}
                                        <span class="block text-gray-400 normal-case font-normal">/ {{ $attendanceEntry['max'] }}</span>
                                        @if ($attendanceEntry['is_shared_by_papers'])
                                            <span class="block text-gray-400 normal-case font-normal">{{ __(':subject - both papers together', ['subject' => $attendanceEntry['subject_name']]) }}</span>
                                        @endif
                                    </th>
                                @endif
                                @if ($absencePerPart)
                                    <th class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        লিখিত Absent
                                        <span class="block text-gray-400 normal-case font-normal">{{ $partLabel('written') }} + {{ $partLabel('mcq') }}</span>
                                    </th>
                                    <th class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        Practical Absent
                                    </th>
                                @else
                                    <th class="px-4 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">Absent</th>
                                @endif
                                @foreach ($combinedEntries as $combinedEntry)
                                    @foreach ($combinedEntry['parts'] as $field => $part)
                                        <th @class([
                                            'bg-primary-50/60 px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-primary-700 dark:bg-primary-400/10 dark:text-primary-300',
                                            'border-l border-gray-200 dark:border-gray-700' => $loop->first,
                                        ])>
                                            {{ $combinedEntry['label'] }}{{ count($combinedEntry['parts']) > 1 ? ' '.$part['label'] : '' }}
                                            <span class="block text-gray-400 normal-case font-normal">/ {{ $part['max'] }}</span>
                                            @if ($loop->first && $combinedEntry['date'])
                                                <span class="block text-gray-400 normal-case font-normal">{{ $combinedEntry['date'] }}</span>
                                            @endif
                                            @if ($loop->first && $combinedEntry['is_shared_by_papers'])
                                                <span class="block text-gray-400 normal-case font-normal">{{ $combinedEntry['subject_name'] }} - দুই পত্র একসাথে</span>
                                            @endif
                                            @if ($loop->first && $combinedEntry['is_locked'])
                                                <span class="mt-0.5 inline-flex items-center gap-0.5 text-danger-600 normal-case font-normal dark:text-danger-400">
                                                    <x-heroicon-m-lock-closed class="h-3 w-3" /> প্রকাশিত
                                                </span>
                                            @endif
                                        </th>
                                    @endforeach
                                    <th class="bg-primary-50/60 px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-primary-700 dark:bg-primary-400/10 dark:text-primary-300">
                                        {{ $combinedEntry['label'] }}
                                        <span class="block text-gray-400 normal-case font-normal">Absent</span>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $student)
                                @php
                                    $entry = \App\Models\StudentResult::markEntryAttributes($marks[$student->id] ?? [], $absencePerPart);
                                    $isAbsent = $entry['is_absent'];
                                    $isTheoryAbsent = $entry['is_theory_absent'];
                                    $isPracticalAbsent = $entry['is_practical_absent'];
                                    $isRowHidden = ! $this->isStudentInSectionFilter($student) && ! $this->studentHasMarksErrors($student->id);
                                    $computedTotal = $isAbsent
                                        ? null
                                        : ((float) ($entry['mcq_marks'] ?? 0) + (float) ($entry['written_marks'] ?? 0) + (float) ($entry['practical_marks'] ?? 0));
                                    $hasAnyMark = isset($entry['mcq_marks']) || isset($entry['written_marks']) || isset($entry['practical_marks']);
                                @endphp
                                <tr class="border-b border-gray-100 transition-colors hover:bg-gray-50 last:border-0 dark:border-gray-800 dark:hover:bg-gray-800/30 {{ $isRowHidden ? 'hidden' : '' }} {{ $isAbsent ? 'bg-danger-50/30 dark:bg-danger-900/10' : ($isTheoryAbsent || $isPracticalAbsent ? 'bg-warning-50/40 dark:bg-warning-900/10' : '') }}"
                                    wire:key="student-{{ $student->id }}">
                                    <td class="px-4 py-2.5 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $student->roll_no }}
                                    </td>
                                    <td class="px-4 py-2.5 font-medium text-gray-900 dark:text-white">
                                        {{ $student->user?->name ?? '-' }}
                                    </td>

                                    @if ($hasWritten)
                                        <td class="px-3 py-1.5 text-center">
                                            <input
                                                type="number"
                                                min="0"
                                                max="{{ $config->written_total }}"
                                                step="0.1"
                                                wire:model.lazy="marks.{{ $student->id }}.written_marks"
                                                data-draft-field="marks.{{ $student->id }}.written_marks"
                                                @disabled($isLocked || $isTheoryAbsent)
                                                class="w-20 rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-center text-sm shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:cursor-not-allowed disabled:border-gray-200 disabled:bg-gray-100 disabled:text-gray-400 dark:border-gray-500 dark:bg-gray-800 dark:text-white dark:disabled:border-gray-700 dark:disabled:bg-gray-900 dark:disabled:text-gray-600 @error('marks.'.$student->id.'.written_marks') border-danger-500 dark:border-danger-500 @enderror"
                                            >
                                            @error('marks.'.$student->id.'.written_marks')
                                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    @endif

                                    @if ($hasMcq)
                                        <td class="px-3 py-1.5 text-center">
                                            <input
                                                type="number"
                                                min="0"
                                                max="{{ $config->mcq_total }}"
                                                step="0.1"
                                                wire:model.lazy="marks.{{ $student->id }}.mcq_marks"
                                                data-draft-field="marks.{{ $student->id }}.mcq_marks"
                                                @disabled($isLocked || $isTheoryAbsent)
                                                class="w-20 rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-center text-sm shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:cursor-not-allowed disabled:border-gray-200 disabled:bg-gray-100 disabled:text-gray-400 dark:border-gray-500 dark:bg-gray-800 dark:text-white dark:disabled:border-gray-700 dark:disabled:bg-gray-900 dark:disabled:text-gray-600 @error('marks.'.$student->id.'.mcq_marks') border-danger-500 dark:border-danger-500 @enderror"
                                            >
                                            @error('marks.'.$student->id.'.mcq_marks')
                                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    @endif

                                    @if ($hasPractical)
                                        <td class="px-3 py-1.5 text-center">
                                            <input
                                                type="number"
                                                min="0"
                                                max="{{ $config->practical_total }}"
                                                step="0.1"
                                                wire:model.lazy="marks.{{ $student->id }}.practical_marks"
                                                data-draft-field="marks.{{ $student->id }}.practical_marks"
                                                @disabled($isLocked || $isPracticalAbsent)
                                                class="w-20 rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-center text-sm shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:cursor-not-allowed disabled:border-gray-200 disabled:bg-gray-100 disabled:text-gray-400 dark:border-gray-500 dark:bg-gray-800 dark:text-white dark:disabled:border-gray-700 dark:disabled:bg-gray-900 dark:disabled:text-gray-600 @error('marks.'.$student->id.'.practical_marks') border-danger-500 dark:border-danger-500 @enderror"
                                            >
                                            @error('marks.'.$student->id.'.practical_marks')
                                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    @endif

                                    <td class="px-4 py-2.5 text-center">
                                        @if ($isAbsent)
                                            <span class="text-sm font-semibold text-danger-600 dark:text-danger-400">Absent</span>
                                        @else
                                            <span class="text-sm font-semibold text-gray-900 dark:text-white">
                                                {{ $hasAnyMark ? $computedTotal + 0 : '-' }}
                                            </span>
                                            @if ($isTheoryAbsent)
                                                <span class="block text-xs text-warning-600 dark:text-warning-400">লিখিত Absent</span>
                                            @elseif ($isPracticalAbsent)
                                                <span class="block text-xs text-warning-600 dark:text-warning-400">Practical Absent</span>
                                            @endif
                                        @endif
                                    </td>

                                    @if ($attendanceEntry)
                                        <td class="px-3 py-1.5 text-center">
                                            <input
                                                type="number"
                                                min="0"
                                                max="{{ $attendanceEntry['max'] }}"
                                                step="0.01"
                                                wire:model.lazy="attendanceMarks.{{ $student->id }}"
                                                data-draft-field="attendanceMarks.{{ $student->id }}"
                                                @disabled($isLocked)
                                                class="{{ $inputClass }} @error('attendanceMarks.'.$student->id) border-danger-500 dark:border-danger-500 @enderror"
                                            >
                                            @error('attendanceMarks.'.$student->id)
                                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    @endif

                                    @if ($absencePerPart)
                                        <td class="px-3 py-2.5 text-center">
                                            <input
                                                type="checkbox"
                                                wire:model.live="marks.{{ $student->id }}.is_theory_absent"
                                                data-draft-field="marks.{{ $student->id }}.is_theory_absent"
                                                @disabled($isLocked)
                                                class="h-4 w-4 rounded border-gray-300 text-danger-600 focus:ring-danger-500 dark:border-gray-600"
                                            >
                                        </td>
                                        <td class="px-3 py-2.5 text-center">
                                            <input
                                                type="checkbox"
                                                wire:model.live="marks.{{ $student->id }}.is_practical_absent"
                                                data-draft-field="marks.{{ $student->id }}.is_practical_absent"
                                                @disabled($isLocked)
                                                class="h-4 w-4 rounded border-gray-300 text-danger-600 focus:ring-danger-500 dark:border-gray-600"
                                            >
                                        </td>
                                    @else
                                        <td class="px-4 py-2.5 text-center">
                                            <input
                                                type="checkbox"
                                                wire:model.live="marks.{{ $student->id }}.is_absent"
                                                data-draft-field="marks.{{ $student->id }}.is_absent"
                                                @disabled($isLocked)
                                                class="h-4 w-4 rounded border-gray-300 text-danger-600 focus:ring-danger-500 dark:border-gray-600"
                                            >
                                        </td>
                                    @endif

                                    @foreach ($combinedEntries as $combinedEntry)
                                        @php
                                            $combinedPath = 'combinedMarks.'.$combinedEntry['exam_id'].'.'.$student->id;
                                            $isCombinedLocked = $isLocked || $combinedEntry['is_locked'];
                                            $isCombinedAbsent = (bool) ($combinedMarks[$combinedEntry['exam_id']][$student->id]['is_absent'] ?? false);
                                        @endphp
                                        @foreach ($combinedEntry['parts'] as $field => $part)
                                            <td @class([
                                                'px-3 py-1.5 text-center',
                                                'border-l border-gray-200 dark:border-gray-700' => $loop->first,
                                            ])>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="{{ $part['max'] }}"
                                                    step="0.1"
                                                    wire:model.lazy="{{ $combinedPath }}.{{ $field }}"
                                                    data-draft-field="{{ $combinedPath }}.{{ $field }}"
                                                    @disabled($isCombinedLocked || $isCombinedAbsent)
                                                    class="{{ $inputClass }} @error($combinedPath.'.'.$field) border-danger-500 dark:border-danger-500 @enderror"
                                                >
                                                @error($combinedPath.'.'.$field)
                                                    <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                                @enderror
                                            </td>
                                        @endforeach
                                        <td class="px-3 py-2.5 text-center">
                                            <input
                                                type="checkbox"
                                                wire:model.live="{{ $combinedPath }}.is_absent"
                                                data-draft-field="{{ $combinedPath }}.is_absent"
                                                @disabled($isCombinedLocked)
                                                class="h-4 w-4 rounded border-gray-300 text-danger-600 focus:ring-danger-500 dark:border-gray-600"
                                            >
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Save Footer --}}
            <div class="flex items-center justify-between rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex flex-wrap gap-2">
                    @php
                        $entries = collect($marks)->map(fn (array $mark): array => \App\Models\StudentResult::markEntryAttributes($mark, $absencePerPart));
                        $absentCount = $entries->filter(fn (array $entry): bool => $entry['is_absent'])->count();
                        $partlyAbsentCount = $entries->filter(fn (array $entry): bool => ! $entry['is_absent'] && ($entry['is_theory_absent'] || $entry['is_practical_absent']))->count();
                        $presentCount = $students->count() - $absentCount - $partlyAbsentCount;
                    @endphp
                    <x-filament::badge color="success" icon="heroicon-o-check-circle">
                        Present: {{ $presentCount }}
                    </x-filament::badge>
                    <x-filament::badge color="danger" icon="heroicon-o-x-circle">
                        Absent: {{ $absentCount }}
                    </x-filament::badge>
                    @if ($absencePerPart)
                        <x-filament::badge color="warning" icon="heroicon-o-exclamation-circle">
                            আংশিক Absent: {{ $partlyAbsentCount }}
                        </x-filament::badge>
                    @endif
                    @if ($attendanceEntry && ($missingAttendanceCount = $this->getMissingAttendanceMarksCount()) > 0)
                        <x-filament::badge color="warning" icon="heroicon-o-exclamation-triangle">
                            {{ __('Attendance marks not given: :count (counted as 0)', ['count' => $missingAttendanceCount]) }}
                        </x-filament::badge>
                    @endif
                    <div wire:ignore>
                        <div x-show="unsavedCount > 0" x-cloak>
                            <x-filament::badge color="warning" icon="heroicon-o-cloud-arrow-up">
                                অসংরক্ষিত: <span x-text="unsavedCount"></span> জন
                            </x-filament::badge>
                        </div>
                    </div>
                </div>
                @if ($isLocked)
                    <x-filament::badge color="danger" icon="heroicon-o-lock-closed">
                        রেজাল্ট প্রকাশিত - লক করা
                    </x-filament::badge>
                @else
                    <x-filament::button
                        wire:click="save"
                        wire:loading.attr="disabled"
                        icon="heroicon-o-check"
                    >
                        <span wire:loading.remove wire:target="save">Save Marks</span>
                        <span wire:loading wire:target="save">Saving...</span>
                    </x-filament::button>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
