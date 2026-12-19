<?php

namespace App\Support;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * How far the queued PDFs (marksheets or admit cards) of a page have come -
 * shown as a status line that polls only while something is being built.
 */
class PdfGenerationProgress
{
    /**
     * How long after finishing the "all done" line stays.
     */
    private const FINISHED_VISIBLE_MINUTES = 10;

    public function __construct(
        public readonly bool $isGenerating,
        public readonly int $doneCount,
        public readonly int $totalCount,
        public readonly int $failedCount,
        public readonly bool $hasFailedBundle,
        public readonly bool $hasJustFinished,
    ) {}

    /**
     * Both models must use TracksPdfGeneration; the queries are limited to
     * what the page shows. The counts cover only exams being generated now.
     */
    public static function for(Builder $documents, Builder $bundles): self
    {
        $examIds = $documents->clone()->generating()->distinct()->pluck('exam_id')
            ->merge($bundles->clone()->generating()->distinct()->pluck('exam_id'))
            ->unique();

        $failedCount = $documents->clone()->generationFailed()->count();
        $doneCount = 0;
        $totalCount = 0;

        if ($examIds->isNotEmpty()) {
            $examDocuments = $documents->clone()->whereIn('exam_id', $examIds);

            $doneCount = $examDocuments->clone()->where('is_generated', true)->count();
            $totalCount = $doneCount
                + $examDocuments->clone()->generating()->count()
                + $examDocuments->clone()->generationFailed()->count();
        }

        return new self(
            isGenerating: $examIds->isNotEmpty(),
            doneCount: $doneCount,
            totalCount: $totalCount,
            failedCount: $failedCount,
            hasFailedBundle: $bundles->clone()->generationFailed()->exists(),
            hasJustFinished: $examIds->isEmpty() && $documents->clone()
                ->where('is_generated', true)
                ->where('file_generated_at', '>=', now()->subMinutes(self::FINISHED_VISIBLE_MINUTES))
                ->exists(),
        );
    }

    /**
     * The status line, or null when there is nothing to tell.
     *
     * @param  string  $documentName  e.g. "মার্কশিট"
     */
    public function toView(string $documentName): ?View
    {
        if (! $this->isGenerating && $this->failedCount === 0 && ! $this->hasFailedBundle && ! $this->hasJustFinished) {
            return null;
        }

        return view('filament.shared.pdf-generation-progress', [
            'progress' => $this,
            'documentName' => $documentName,
        ]);
    }
}
