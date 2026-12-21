<x-filament-panels::page>
    @php
        $classes = $this->getClasses();
        $exams = $this->getExams();
        $exam = $this->resolveExam();
        $students = $this->getStudents();
        // Section filter: other sections' rows stay on the page, only hidden, so their typed values are kept.
        $sectionOptions = $this->getSectionFilterOptions($students);
        $shownStudentCount = $students->filter(fn ($student): bool => $this->isStudentInSectionFilter($student))->count();
        $deviceTotals = $this->getDeviceTotals();
        $savedIds = $this->getSavedStudentIds()->flip();
        $attendanceMarksMax = $this->getAttendanceMarksForAllMax();
        $inputClass = 'rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-center text-xs shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 sm:text-sm dark:border-gray-500 dark:bg-gray-800 dark:text-white';
        $selectClass = 'w-full rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-xs shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white';
    @endphp

    @include('filament.shared.marks-entry-draft-script')

    <div
        class="space-y-3"
        wire:key="attendance-totals-draft-{{ $this->examId }}"
        x-data="marksEntryDraft(@js('attendance:'.auth()->id().':'.$this->examId))"
        x-on:input="record()"
        x-on:change="record()"
        x-on:marks-saved.window="saved($event)"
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
                        এই ব্রাউজারে এই পরীক্ষার উপস্থিতির একটি অসংরক্ষিত খসড়া পাওয়া গেছে - <strong x-text="pendingCount"></strong> জনের
                        (শেষ পরিবর্তন: <span x-text="pendingSavedAt"></span>)। ফিরিয়ে আনলে খসড়ার মানগুলো ঘরে বসবে, তারপর Save চাপতে হবে।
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

        {{-- Class / exam picker --}}
        <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Class</span>
                    <select wire:model.live="classId" class="{{ $selectClass }}">
                        @if ($classes->isEmpty())
                            <option value="0">-</option>
                        @endif
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}">{{ $class->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Exam</span>
                    <select wire:model.live="examId" class="{{ $selectClass }}">
                        @if ($exams->isEmpty())
                            <option value="0">-</option>
                        @endif
                        @foreach ($exams as $examOption)
                            <option value="{{ $examOption->id }}">{{ $examOption->examType?->name }} ({{ $examOption->session_label }})</option>
                        @endforeach
                    </select>
                </label>

                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">মোট কার্যদিবস</span>
                    <input
                        type="number"
                        min="1"
                        max="366"
                        step="1"
                        wire:model.blur="workingDays"
                        data-draft-field="workingDays"
                        @disabled(! $exam)
                        class="{{ $inputClass }} w-full @error('workingDays') border-danger-500 dark:border-danger-500 @enderror"
                    >
                    @error('workingDays')
                        <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </label>
            </div>

            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                এই পরীক্ষা পর্যন্ত (খাতা-কলম + ডিভাইস মিলিয়ে) প্রত্যেক ছাত্রের মোট উপস্থিতি লিখুন। সেভ করলে মার্কশিট আর attendance ranking-এ এই সংখ্যাই দেখাবে।
                ঘর খালি রাখলে সেই ছাত্রের জন্য ডিভাইসের হিসাব চলবে।
                @if ($exam)
                    ডিভাইসে নেওয়া কার্যদিবস: <span class="font-semibold">{{ $deviceTotals['working_days'] }}</span>
                @endif
            </p>
        </div>

        @if (! $exam)
            <x-filament::empty-state icon="heroicon-o-clipboard-document-list">
                <x-slot name="heading">এই ক্লাসে এখনো কোনো পরীক্ষা নেই।</x-slot>
            </x-filament::empty-state>
        @elseif ($students->isEmpty())
            <x-filament::empty-state icon="heroicon-o-users">
                <x-slot name="heading">এই ক্লাসে কোনো active student নেই।</x-slot>
            </x-filament::empty-state>
        @else
            <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-1.5 border-b border-gray-200 px-3 py-2.5 dark:border-gray-700 sm:px-4">
                    <x-heroicon-o-users class="h-4 w-4 text-gray-400" />
                    <span class="text-xs font-semibold text-gray-900 dark:text-white sm:text-sm">
                        Students ({{ $shownStudentCount === $students->count() ? $students->count() : $shownStudentCount.' / '.$students->count() }})
                    </span>
                    <div class="ml-auto flex flex-wrap items-center gap-2">
                        @if ($savedIds->isNotEmpty())
                            <x-filament::badge color="success" size="sm">
                                সেভ করা: {{ $savedIds->count() }}
                            </x-filament::badge>
                        @endif
                        @if ($sectionOptions !== [])
                            <label for="attendance-section-filter" class="text-xs text-gray-600 dark:text-gray-300 sm:text-sm">Section</label>
                            <x-filament::input.wrapper class="w-40">
                                <x-filament::input.select id="attendance-section-filter" wire:model.live="sectionFilter">
                                    @foreach ($sectionOptions as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        @endif
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs sm:text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800/50">
                                <th class="w-12 px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-4">Roll</th>
                                <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-4">Student</th>
                                <th class="px-2 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-3">Device</th>
                                <th class="px-2 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-3">
                                    উপস্থিত
                                    @if (filled($workingDays))
                                        <span class="block font-normal normal-case text-gray-400">/ {{ $workingDays }}</span>
                                    @endif
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $student)
                                <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/30 {{ ! $this->isStudentInSectionFilter($student) && ! $this->studentHasAttendanceErrors($student->id) ? 'hidden' : '' }}" wire:key="student-{{ $student->id }}">
                                    <td class="px-2 py-2 text-xs text-gray-500 dark:text-gray-400 sm:px-4">{{ $student->roll_no }}</td>
                                    <td class="px-2 py-2 font-medium text-gray-900 dark:text-white sm:px-4">
                                        {{ $student->user?->name ?? '-' }}
                                        @if ($savedIds->has($student->id))
                                            <x-heroicon-s-check-circle class="inline h-3.5 w-3.5 text-success-500" title="সেভ করা" />
                                        @endif
                                    </td>
                                    <td class="px-2 py-2 text-center text-gray-500 dark:text-gray-400 sm:px-3">
                                        {{ $deviceTotals['present_days']->get($student->id, 0) }}
                                    </td>
                                    <td class="px-2 py-1.5 text-center sm:px-3">
                                        <input
                                            type="number"
                                            min="0"
                                            step="1"
                                            wire:model.blur="presentDays.{{ $student->id }}"
                                            data-draft-field="presentDays.{{ $student->id }}"
                                            class="{{ $inputClass }} w-16 sm:w-20 @error('presentDays.'.$student->id) border-danger-500 dark:border-danger-500 @enderror"
                                        >
                                        @error('presentDays.'.$student->id)
                                            <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                        @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-col gap-2 rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    {{ $this->resetToDeviceCountAction }}
                    <div wire:ignore>
                        <div x-show="unsavedCount > 0" x-cloak>
                            <x-filament::badge color="warning" icon="heroicon-o-cloud-arrow-up">
                                অসংরক্ষিত: <span x-text="unsavedCount"></span> জন
                            </x-filament::badge>
                        </div>
                    </div>
                </div>

                <x-filament::button
                    wire:click="save"
                    wire:loading.attr="disabled"
                    icon="heroicon-o-check"
                >
                    <span wire:loading.remove wire:target="save">Save Totals</span>
                    <span wire:loading wire:target="save">Saving...</span>
                </x-filament::button>
            </div>

            @if ($attendanceMarksMax !== null)
                @php
                    $missingMarksCount = $students->filter(fn ($student): bool => blank($attendanceMarks[$student->id] ?? null))->count();
                @endphp
                <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="border-b border-gray-200 px-3 py-2.5 dark:border-gray-700 sm:px-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-heroicon-o-academic-cap class="h-4 w-4 text-gray-400" />
                            <span class="text-xs font-semibold text-gray-900 dark:text-white sm:text-sm">{{ __('Attendance Marks (for the result)') }}</span>
                            @if ($missingMarksCount > 0)
                                <x-filament::badge color="warning" size="sm" class="ml-auto">
                                    {{ __('Attendance marks not given: :count (counted as 0)', ['count' => $missingMarksCount]) }}
                                </x-filament::badge>
                            @endif
                        </div>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ __('This exam\'s result rule takes one attendance number per student, added to every subject. Write it out of :max. An empty box counts as 0.', ['max' => $attendanceMarksMax]) }}
                        </p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs sm:text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800/50">
                                    <th class="w-12 px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-4">Roll</th>
                                    <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-4">Student</th>
                                    <th class="px-2 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500 sm:px-3">
                                        {{ __('Attendance') }}
                                        <span class="block font-normal normal-case text-gray-400">/ {{ $attendanceMarksMax }}</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($students as $student)
                                    <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/30 {{ ! $this->isStudentInSectionFilter($student) && ! $this->studentHasAttendanceErrors($student->id) ? 'hidden' : '' }}" wire:key="attendance-marks-{{ $student->id }}">
                                        <td class="px-2 py-2 text-xs text-gray-500 dark:text-gray-400 sm:px-4">{{ $student->roll_no }}</td>
                                        <td class="px-2 py-2 font-medium text-gray-900 dark:text-white sm:px-4">{{ $student->user?->name ?? '-' }}</td>
                                        <td class="px-2 py-1.5 text-center sm:px-3">
                                            <input
                                                type="number"
                                                min="0"
                                                max="{{ $attendanceMarksMax }}"
                                                step="0.01"
                                                wire:model.blur="attendanceMarks.{{ $student->id }}"
                                                data-draft-field="attendanceMarks.{{ $student->id }}"
                                                class="{{ $inputClass }} w-16 sm:w-20 @error('attendanceMarks.'.$student->id) border-danger-500 dark:border-danger-500 @enderror"
                                            >
                                            @error('attendanceMarks.'.$student->id)
                                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-end border-t border-gray-200 p-3 dark:border-gray-700">
                        <x-filament::button
                            wire:click="saveAttendanceMarks"
                            wire:loading.attr="disabled"
                            icon="heroicon-o-check"
                        >
                            <span wire:loading.remove wire:target="saveAttendanceMarks">{{ __('Save Attendance Marks') }}</span>
                            <span wire:loading wire:target="saveAttendanceMarks">Saving...</span>
                        </x-filament::button>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
