@php
    $state = $get($orientationField ?? 'orientation');
    $orientation = $state instanceof \BackedEnum ? $state->value : $state;
    $isPortrait = $orientation === 'P';
@endphp

@if (in_array($orientation, ['P', 'L'], true))
    <div class="flex flex-col items-center justify-center gap-2 py-1">
        <div
            @class([
                'flex flex-col justify-center gap-1 rounded border-2 border-primary-400 bg-primary-50 px-2 transition-all duration-500 ease-in-out dark:border-primary-500 dark:bg-primary-900/20',
                'h-24 w-16' => $isPortrait,
                'h-16 w-24' => ! $isPortrait,
            ])
        >
            <span class="h-0.5 w-full rounded bg-primary-300 dark:bg-primary-600"></span>
            <span class="h-0.5 w-3/4 rounded bg-primary-300 dark:bg-primary-600"></span>
            <span class="self-center text-[10px] font-semibold text-primary-600 dark:text-primary-300">A4</span>
            <span class="h-0.5 w-full rounded bg-primary-300 dark:bg-primary-600"></span>
            <span class="h-0.5 w-2/3 rounded bg-primary-300 dark:bg-primary-600"></span>
        </div>
        <span class="text-[10px] font-medium text-gray-600 dark:text-gray-300 sm:text-xs">
            {{ $isPortrait ? 'Portrait (খাড়া)' : 'Landscape (আড়াআড়ি)' }}
        </span>
    </div>
@endif
