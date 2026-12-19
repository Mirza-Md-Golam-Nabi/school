{{-- Only spans: a table's description is printed inside a <p>. Polls only while the queue is still building PDFs. --}}
@php
    $hasFailed = $progress->failedCount > 0 || $progress->hasFailedBundle;
@endphp

<span
    wire:key="pdf-generation-{{ $progress->isGenerating ? 'running' : 'idle' }}"
    @if ($progress->isGenerating) wire:poll.5s @endif
    @class([
        'flex items-start gap-3 rounded-xl p-3 text-xs ring-1 sm:text-sm',
        'bg-info-50 text-info-700 ring-info-600/20 dark:bg-info-400/10 dark:text-info-400 dark:ring-info-400/30' => $progress->isGenerating,
        'bg-danger-50 text-danger-700 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/30' => ! $progress->isGenerating && $hasFailed,
        'bg-success-50 text-success-700 ring-success-600/20 dark:bg-success-400/10 dark:text-success-400 dark:ring-success-400/30' => ! $progress->isGenerating && ! $hasFailed,
    ])
>
    @if ($progress->isGenerating)
        <x-filament::loading-indicator class="h-5 w-5 shrink-0" />
        <span>
            @if ($progress->doneCount + $progress->failedCount < $progress->totalCount)
                {{ $documentName }} তৈরি হচ্ছে… {{ $progress->doneCount }}/{{ $progress->totalCount }}টি হয়েছে।
            @else
                {{ $documentName }} {{ $progress->doneCount }}/{{ $progress->totalCount }}টি হয়েছে, এখন সবার একত্রিত PDF তৈরি হচ্ছে…
            @endif
            @if ($progress->failedCount > 0)
                {{ $progress->failedCount }}টি তৈরি করা যায়নি।
            @endif
            পেজ রিফ্রেশ করতে হবে না, নিজে থেকেই আপডেট হবে।
        </span>
    @elseif ($progress->failedCount > 0)
        <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" />
        <span>{{ $progress->failedCount }}টি {{ $documentName }} তৈরি করা যায়নি। সারির মেনু থেকে <strong>Regenerate</strong> চাপুন, অথবা আবার Generate করুন।</span>
    @elseif ($progress->hasFailedBundle)
        <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" />
        <span>একত্রিত PDF তৈরি করা যায়নি - ডাউনলোডের সময় তৈরি হবে, অথবা আবার Generate করুন।</span>
    @else
        <x-heroicon-o-document-check class="h-5 w-5 shrink-0" />
        <span>সব {{ $documentName }} তৈরি হয়েছে - এখন ডাউনলোড করা যাবে।</span>
    @endif
</span>
