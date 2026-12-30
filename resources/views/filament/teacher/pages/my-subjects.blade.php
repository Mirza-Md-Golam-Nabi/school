<x-filament-panels::page>
    <div class="space-y-3">

        @php
            $classes = $this->classesBySubjects;
            $totalSubjects = $classes->sum(fn($item) => $item['subjects']->count());
        @endphp

        {{-- Filter Card --}}
        <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">

            {{-- Header row: title + counts --}}
            <div class="flex items-center gap-x-2 border-b border-gray-100 px-3 py-2.5 dark:border-gray-800">
                <x-heroicon-o-book-open class="h-4 w-4 text-primary-500" />
                <span class="text-sm font-semibold text-gray-900 dark:text-white">My Subjects</span>
                <div class="ml-auto flex items-center gap-2">
                    <x-filament::badge color="primary">
                        {{ $classes->count() }} {{ Str::plural('class', $classes->count()) }}
                    </x-filament::badge>
                    <x-filament::badge color="gray">
                        {{ $totalSubjects }} {{ Str::plural('subject', $totalSubjects) }}
                    </x-filament::badge>
                </div>
            </div>

            {{-- Session selector row --}}
            <div class="flex flex-row items-center gap-2 px-3 py-2">
                <span
                    class="shrink-0 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Session
                    Year</span>
                <select wire:model.live="sessionYear"
                    class="w-full rounded-lg border-gray-300 py-1.5 px-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:w-40 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                    @foreach ($this->getSessionYearOptions() as $year => $label)
                        <option value="{{ $year }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Class Cards --}}
        @if ($classes->isEmpty())
            <x-filament::empty-state icon="heroicon-o-book-open">
                <x-slot name="heading">No subjects assigned</x-slot>
                <x-slot name="description">Your subject assignments for {{ $sessionYear ? $sessionYear : 'the current session' }} will appear here once added
                    by the admin.</x-slot>
            </x-filament::empty-state>
        @else
            @include('filament.shared.teacher-class-subject-cards', ['classes' => $classes])
        @endif
    </div>
</x-filament-panels::page>
