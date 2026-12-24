<x-filament-panels::page>
    @php
        $students = $this->getStudents();
        $targetClassOptions = $this->getTargetClassOptions();
        $statusCounts = collect($promotions)->countBy('status');
        $showSectionColumn = $this->nextClassHasSections();
        $showGroupColumn = $this->nextClassHasGroups();
        $statusOptions = $this->statusOptions();
        $invoiceStructures = $this->canCreateInvoices() ? $this->getInvoiceStructures() : collect();
    @endphp

    <div class="space-y-3">

        {{-- Top Bar --}}
        <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center gap-2 px-3 py-2.5">
                <a href="{{ $this->getBackUrl() }}">
                    <x-filament::icon-button icon="heroicon-o-arrow-left" color="gray" size="sm" label="Back" />
                </a>
                <x-filament::badge color="gray" icon="heroicon-o-calendar-days">
                    {{ $this->resolveClass() ? \App\Filament\Concerns\DescribesPromotionSession::promotionSessionText($this->resolveClass(), $year) : 'Session '.$year.' → '.($year + 1) }}
                </x-filament::badge>
                <div class="ml-auto flex flex-wrap items-center gap-2">
                    @foreach (\App\Enums\PromotionStatus::cases() as $status)
                        <x-filament::badge :color="$status->getColor()">
                            {{ $status->getLabel() }}: {{ $statusCounts[$status->value] ?? 0 }}
                        </x-filament::badge>
                    @endforeach
                </div>
            </div>
        </div>

        @if ($this->canCreateInvoices() && $this->getNextClass() && $invoiceStructures->isEmpty())
            <div class="flex items-center gap-x-2 rounded-xl bg-warning-50 px-4 py-2.5 ring-1 ring-warning-600/20 dark:bg-warning-950 dark:ring-warning-400/20">
                <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0 text-warning-600 dark:text-warning-400" />
                <p class="text-xs text-warning-700 dark:text-warning-400">
                    {{ $this->getNextClass()->name }} - {{ $this->getNextClass()->sessionLabel($year + 1) }} সেশনের কোনো active Fee Structure নেই, তাই promote-এর সাথে ইনভয়েস তৈরি করা যাবে না।
                </p>
            </div>
        @endif

        @if ($students->isEmpty())
            <x-filament::empty-state icon="heroicon-o-users">
                <x-slot name="heading">এই ক্লাসে এই session-এ কোনো active student নেই।</x-slot>
            </x-filament::empty-state>
        @else
            @if ($booksRolls)
                <div class="flex items-center gap-x-2 rounded-xl bg-info-50 px-4 py-2.5 ring-1 ring-info-600/20 dark:bg-info-950 dark:ring-info-400/20">
                    <x-heroicon-o-information-circle class="h-4 w-4 shrink-0 text-info-600 dark:text-info-400" />
                    <p class="text-xs text-info-700 dark:text-info-400">
                        পাস করা ছাত্ররা মেধাক্রম অনুযায়ী রোল পেয়েছে; ফেল করা ছাত্ররা ফলাফলের ক্রমে পরের ফাঁকা রোল পেয়েছে। চাইলে ফেল করা ছাত্রের রোল বদলাতে পারবেন।
                    </p>
                </div>
            @endif

            @if ($keepsCurrentRoll)
                <div class="flex items-center gap-x-2 rounded-xl bg-info-50 px-4 py-2.5 ring-1 ring-info-600/20 dark:bg-info-950 dark:ring-info-400/20">
                    <x-heroicon-o-information-circle class="h-4 w-4 shrink-0 text-info-600 dark:text-info-400" />
                    <p class="text-xs text-info-700 dark:text-info-400">
                        এই ক্লাসে promote করলে আগের রোলই থাকে, তাই "New Roll"-এ প্রত্যেকের বর্তমান রোল বসানো হয়েছে। চাইলে বদলাতে পারবেন।
                    </p>
                </div>
            @elseif (! $hasMainExamResults)
                <div class="flex items-center gap-x-2 rounded-xl bg-warning-50 px-4 py-2.5 ring-1 ring-warning-600/20 dark:bg-warning-950 dark:ring-warning-400/20">
                    <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0 text-warning-600 dark:text-warning-400" />
                    <p class="text-xs text-warning-700 dark:text-warning-400">
                        এই ক্লাসের Main Exam-এর merit ranking পাওয়া যায়নি, তাই "New Roll" ফাঁকা আছে - প্রতিটা student-এর জন্য ম্যানুয়ালি roll বসাতে হবে।
                    </p>
                </div>
            @endif

            {{-- Promotion Table --}}
            <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">

                <div class="flex items-center gap-x-1.5 border-b border-gray-200 px-4 py-2.5 dark:border-gray-700">
                    <x-heroicon-o-users class="h-4 w-4 text-gray-400" />
                    <span class="text-sm font-semibold text-gray-900 dark:text-white">
                        Students ({{ $students->count() }})
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800/50">
                                <th class="w-16 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Roll</th>
                                <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Student</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Target Class</th>
                                @if ($showSectionColumn)
                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Section</th>
                                @endif
                                @if ($showGroupColumn)
                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Group</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Main Optional</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Extra Optional</th>
                                @endif
                                <th class="w-24 px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">New Roll (Merit)</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $student)
                                @php
                                    $row = $promotions[$student->id] ?? [];
                                    $isLeaving = in_array($row['status'] ?? null, ['graduated', 'transferred', 'dropped'], true);
                                    $isSkipped = ($row['status'] ?? null) === \App\Filament\Pages\BulkPromoteStudentsForClass::SKIP_STATUS;
                                    $sectionOptions = $this->getSectionOptions($row['class_id'] ?? null);
                                    $groupOptions = $this->getGroupOptions($row['class_id'] ?? null);
                                    $mainOptionalSubjectOptions = $this->getMainOptionalSubjectOptions($row['class_id'] ?? null, $row['group_id'] ?? null);
                                    $mainOptionalCount = $this->getMainOptionalCount($row['class_id'] ?? null, $row['group_id'] ?? null);
                                    $extraOptionalSubjectOptions = $this->getExtraOptionalSubjectOptions($row['class_id'] ?? null, $row['group_id'] ?? null);
                                @endphp
                                <tr class="border-b border-gray-100 transition-colors hover:bg-gray-50 last:border-0 dark:border-gray-800 dark:hover:bg-gray-800/30 {{ $isLeaving ? 'bg-danger-50/30 dark:bg-danger-900/10' : '' }} {{ $isSkipped ? 'opacity-50' : '' }}"
                                    wire:key="student-{{ $student->id }}">
                                    <td class="px-4 py-2.5 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $student->roll_no }}
                                    </td>
                                    <td class="px-4 py-2.5 font-medium text-gray-900 dark:text-white">
                                        {{ $student->user?->name ?? '-' }}
                                    </td>

                                    <td class="px-3 py-1.5">
                                        <select
                                            wire:model.live="promotions.{{ $student->id }}.status"
                                            class="w-32 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                            @foreach ($statusOptions as $statusValue => $statusLabel)
                                                <option value="{{ $statusValue }}">{{ $statusLabel }}</option>
                                            @endforeach
                                        </select>
                                    </td>

                                    <td class="px-3 py-1.5">
                                        <select
                                            wire:model.live="promotions.{{ $student->id }}.class_id"
                                            @disabled($isLeaving)
                                            class="w-36 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:disabled:bg-gray-900">
                                            <option value="">-</option>
                                            @foreach ($targetClassOptions as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </td>

                                    @if ($showSectionColumn)
                                        <td class="px-3 py-1.5">
                                            <select
                                                wire:model="promotions.{{ $student->id }}.section_id"
                                                @disabled($isLeaving || $sectionOptions->isEmpty())
                                                class="w-32 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:disabled:bg-gray-900">
                                                <option value="">-</option>
                                                @foreach ($sectionOptions as $id => $name)
                                                    <option value="{{ $id }}">{{ $name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @endif

                                    @if ($showGroupColumn)
                                        <td class="px-3 py-1.5">
                                            <select
                                                wire:model.live="promotions.{{ $student->id }}.group_id"
                                                @disabled($isLeaving || $groupOptions->isEmpty())
                                                class="w-32 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:disabled:bg-gray-900">
                                                <option value="">-</option>
                                                @foreach ($groupOptions as $id => $name)
                                                    <option value="{{ $id }}">{{ $name }}</option>
                                                @endforeach
                                            </select>
                                        </td>

                                        <td class="px-3 py-1.5">
                                            <div class="flex flex-col gap-1">
                                                @for ($slot = 0; $slot < max(1, $mainOptionalCount); $slot++)
                                                    <select
                                                        wire:model="promotions.{{ $student->id }}.main_optional_subject_ids.{{ $slot }}"
                                                        @disabled($isLeaving || $mainOptionalCount === 0 || $mainOptionalSubjectOptions->isEmpty())
                                                        title="সাধারণত আগের ক্লাসের subject-ই বহাল থাকে - শুধু এই group-এর নিজস্ব optional subject দেখাচ্ছে"
                                                        class="w-36 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:disabled:bg-gray-900">
                                                        <option value="">-</option>
                                                        @foreach ($mainOptionalSubjectOptions as $id => $name)
                                                            <option value="{{ $id }}">{{ $name }}</option>
                                                        @endforeach
                                                    </select>
                                                @endfor
                                            </div>
                                        </td>

                                        <td class="px-3 py-1.5">
                                            <select
                                                wire:model="promotions.{{ $student->id }}.extra_optional_subject_id"
                                                @disabled($isLeaving || $extraOptionalSubjectOptions->isEmpty())
                                                title="সাধারণত আগের ক্লাসের subject-ই বহাল থাকে - এই group-এর + All Groups optional subject দেখাচ্ছে"
                                                class="w-36 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:disabled:bg-gray-900">
                                                <option value="">-</option>
                                                @foreach ($extraOptionalSubjectOptions as $id => $name)
                                                    <option value="{{ $id }}">{{ $name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @endif

                                    <td class="px-3 py-1.5">
                                        @if ($isLeaving)
                                            <span class="text-xs text-gray-500 dark:text-gray-400">
                                                @if ($rank = $this->meritRanks->get($student->id))
                                                    Final Rank: {{ $rank }}
                                                @else
                                                    -
                                                @endif
                                            </span>
                                        @else
                                            <input
                                                type="number"
                                                min="1"
                                                @if (isset($lockedRolls[$student->id]) && ($row['status'] ?? null) === \App\Enums\PromotionStatus::Promoted->value)
                                                    readonly
                                                    title="পাস করা ছাত্র - মেধাক্রম অনুযায়ী রোল, বদলানো যাবে না।"
                                                @endif
                                                wire:model="promotions.{{ $student->id }}.roll_no"
                                                class="w-20 rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-center text-sm shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 dark:border-gray-500 dark:bg-gray-800 dark:text-white">
                                        @endif
                                    </td>

                                    <td class="px-3 py-1.5">
                                        <input
                                            type="text"
                                            wire:model="promotions.{{ $student->id }}.remarks"
                                            placeholder="Optional"
                                            class="w-36 rounded-lg border border-gray-400 bg-white px-2 py-1.5 text-sm shadow-sm transition focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 dark:border-gray-500 dark:bg-gray-800 dark:text-white">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- New class invoices (optional) --}}
            @if ($invoiceStructures->isNotEmpty())
                <div class="space-y-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div>
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">নতুন ক্লাসের ইনভয়েস তৈরি করুন (ঐচ্ছিক)</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            যে ফি বাছাই করবেন, Promoted প্রতিটা student-এর জন্য তার ইনভয়েস তৈরি হবে (নির্ধারিত ছাড়সহ)। এখানে টাকা নেওয়া হয় না - পরে Collect Fee থেকে নিন। কিছু বাছাই না করলে শুধু promote হবে।
                        </p>
                    </div>

                    @if ($this->getInvoicePackageOptions() !== [])
                        <div>
                            <label class="text-xs font-medium text-gray-700 dark:text-gray-300">Fee Package</label>
                            <select wire:model.live="invoicePackageId"
                                class="mt-1 block w-64 rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <option value="">- প্যাকেজ ছাড়া -</option>
                                @foreach ($this->getInvoicePackageOptions() as $packageId => $packageName)
                                    <option value="{{ $packageId }}">{{ $packageName }}</option>
                                @endforeach
                            </select>
                            @if ($missingText = $this->getInvoicePackageMissingText())
                                <p class="mt-1 text-xs text-warning-600 dark:text-warning-400">{{ $missingText }}</p>
                            @endif
                        </div>
                    @endif

                    <div>
                        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">Fees</p>
                        <div class="mt-1 flex flex-wrap gap-x-5 gap-y-1.5">
                            @foreach ($invoiceStructures as $structure)
                                <label class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-300" wire:key="invoice-structure-{{ $structure->id }}">
                                    <input type="checkbox" value="{{ $structure->id }}" wire:model.live="invoiceStructureIds"
                                        class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800">
                                    {{ $structure->feeType?->name }} ({{ $structure->feeType?->is_monthly ? 'Monthly' : 'One-time' }}) - ৳{{ number_format((float) $structure->amount, 2) }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    @if ($this->hasMonthlyInvoiceStructureSelected())
                        <div>
                            <p class="text-xs font-medium text-gray-700 dark:text-gray-300">Months (Monthly Fees)</p>
                            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1.5">
                                @foreach (range(1, 12) as $month)
                                    <label class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-300" wire:key="invoice-month-{{ $month }}">
                                        <input type="checkbox" value="{{ $month }}" wire:model.live="invoiceMonths"
                                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800">
                                        {{ \Carbon\Carbon::createFromFormat('!m', (string) $month)->format('F') }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Submit Footer --}}
            <div class="flex items-center justify-between rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <p class="text-xs text-gray-400 dark:text-gray-500">
                    "Repeated" status বেছে নিলে Target Class ম্যানুয়ালি বর্তমান ক্লাসে সেট করে দিন।
                </p>
                <x-filament::button
                    wire:click="mountAction('promote')"
                    icon="heroicon-o-check"
                    color="success">
                    Promote Students
                </x-filament::button>
            </div>
        @endif
    </div>
</x-filament-panels::page>
