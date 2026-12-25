<x-filament-panels::page>
    @if ($this->classes->isEmpty())
        <x-filament::empty-state
            icon="heroicon-o-document-text"
            heading="প্রশংসাপত্র দেওয়ার মতো কোনো শ্রেণি নেই"
            description="Institute Settings → Certificate Settings থেকে Testimonial Classes বাছুন।"
        />
    @else
        <div class="flex flex-wrap items-end gap-3">
            <label class="grid gap-1 text-xs font-medium text-gray-700 sm:text-sm dark:text-gray-300">
                Class
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="classId">
                        @foreach ($this->classes as $class)
                            <option value="{{ $class->id }}">{{ $class->name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

            <label class="grid gap-1 text-xs font-medium text-gray-700 sm:text-sm dark:text-gray-300">
                Session
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="year">
                        @foreach ($this->sessionOptions() as $year => $label)
                            <option value="{{ $year }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>

        @if ($this->isBoardClass())
            <p class="rounded-xl bg-warning-50 px-4 py-2.5 text-xs text-warning-700 ring-1 ring-warning-600/20 sm:text-sm dark:bg-warning-950 dark:text-warning-400 dark:ring-warning-400/20">
                এই শ্রেণির শিক্ষার্থীদের বোর্ড পরীক্ষার ফল একজন একজন করে লিখতে হয়। তাই প্রশংসাপত্র দিন শিক্ষার্থীর View পেজের Issue Certificate থেকে।
            </p>
        @endif

        {{ $this->table }}
    @endif
</x-filament-panels::page>
