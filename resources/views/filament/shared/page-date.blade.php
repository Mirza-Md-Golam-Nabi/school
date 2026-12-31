{{-- The day being marked, on a page using PicksPageDates --}}
<div class="flex items-center gap-x-1.5">
    <span class="shrink-0 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
        Date {{ \App\Support\DateInput::PATTERN_LABEL }}
    </span>
    <div class="w-32">
        {{ $this->pageDatePicker('date', 'Date', isLive: true, isLabelHidden: true) }}
    </div>
</div>
