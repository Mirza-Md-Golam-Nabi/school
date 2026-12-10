<div class="flex flex-wrap items-center gap-2">
    <select
        wire:model.live="year"
        aria-label="Invoice year"
        class="fi-select-input rounded-lg border-none bg-white py-1 pe-8 ps-2 text-xs text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20 sm:text-sm"
    >
        <option value="">সব বছর</option>
        @foreach ($years as $year)
            <option value="{{ $year }}">{{ $year }}</option>
        @endforeach
    </select>

    @if ($reportUrl)
        <a
            href="{{ $reportUrl }}"
            wire:navigate
            class="text-xs font-medium text-primary-600 hover:underline dark:text-primary-400 sm:text-sm"
        >
            মওকুফ রিপোর্ট &rarr;
        </a>
    @endif
</div>
