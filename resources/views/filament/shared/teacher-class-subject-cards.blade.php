<div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 md:grid-cols-3">
    @php
        $accents = \App\Enums\CardAccentColor::cases();
    @endphp

    @foreach ($classes as $item)
        @php
            $class = $item['class'];
            $subjects = $item['subjects'];
            $count = $subjects->count();
            $accent = $accents[$loop->index % count($accents)];
        @endphp

        <div
            class="group flex flex-col gap-y-2 rounded-lg bg-white p-3 shadow-sm ring-1 ring-gray-950/5 transition-all duration-150 hover:shadow-md dark:bg-gray-900 dark:ring-white/10">

            {{-- Class header --}}
            <div class="flex items-center gap-x-2">
                <div
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md {{ $accent->iconBackground() }}">
                    <x-heroicon-o-academic-cap class="h-3.5 w-3.5 {{ $accent->iconColor() }}" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-semibold text-gray-900 dark:text-white">
                        {{ $class?->name }}</p>
                    <p class="text-xs text-gray-400 dark:text-gray-500">Class</p>
                </div>
                <x-filament::badge :color="$accent->getColor()">
                    {{ $count }}
                </x-filament::badge>
            </div>

            {{-- Subjects list --}}
            <div class="space-y-1 border-t border-gray-100 pt-2 dark:border-gray-800">
                @foreach ($subjects as $subject)
                    <div class="flex items-center justify-between gap-x-2">
                        <div class="flex min-w-0 items-center gap-x-1.5">
                            <div class="h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $accent->dotColor() }}"></div>
                            <span
                                class="truncate text-xs text-gray-600 dark:text-gray-300">{{ $subject['name'] }}</span>
                        </div>
                        @if ($subject['section'])
                            <span
                                class="shrink-0 text-xs font-medium text-gray-400 dark:text-gray-500">{{ $subject['section'] }}</span>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- Footer --}}
            <div
                class="flex items-center justify-between border-t border-gray-100 pt-1 dark:border-gray-800">
                <span class="text-xs text-gray-400 dark:text-gray-500">Session {{ $item['sessionLabel'] }}</span>
                <span class="text-xs font-medium text-gray-600 dark:text-gray-300">{{ $count }}
                    {{ Str::plural('subject', $count) }}</span>
            </div>
        </div>
    @endforeach
</div>
