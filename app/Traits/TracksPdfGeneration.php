<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * For a document whose PDF is built by a queue job. is_generated alone can't
 * tell "being built" from "outdated" or "failed"; queued_at and failed_at do.
 */
trait TracksPdfGeneration
{
    /**
     * A PDF still not built this long after being queued is counted as failed
     * (its job was lost), so pages don't wait for it forever.
     */
    public const GENERATION_STALE_HOURS = 6;

    /**
     * Attributes to set when the PDF job is queued.
     *
     * @return array{is_generated: bool, queued_at: Carbon, failed_at: null}
     */
    public static function queuedAttributes(): array
    {
        return ['is_generated' => false, 'queued_at' => now(), 'failed_at' => null];
    }

    /**
     * Attributes to set when the PDF job has finished.
     *
     * @return array{is_generated: bool, queued_at: null, failed_at: null, file_generated_at: Carbon}
     */
    public static function generatedAttributes(): array
    {
        return ['is_generated' => true, 'queued_at' => null, 'failed_at' => null, 'file_generated_at' => now()];
    }

    public function scopeGenerating(Builder $query): Builder
    {
        return $query->where('is_generated', false)
            ->whereNull('failed_at')
            ->where('queued_at', '>', now()->subHours(self::GENERATION_STALE_HOURS));
    }

    public function scopeGenerationFailed(Builder $query): Builder
    {
        return $query->where('is_generated', false)
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('failed_at')
                ->orWhere('queued_at', '<=', now()->subHours(self::GENERATION_STALE_HOURS)));
    }

    public function isGenerating(): bool
    {
        return ! $this->is_generated
            && $this->failed_at === null
            && $this->queued_at !== null
            && $this->queued_at->gt(now()->subHours(self::GENERATION_STALE_HOURS));
    }

    public function hasGenerationFailed(): bool
    {
        return ! $this->is_generated
            && ($this->failed_at !== null || $this->queued_at !== null)
            && ! $this->isGenerating();
    }

    public function markGenerationFailed(): void
    {
        if (! $this->is_generated) {
            $this->update(['failed_at' => now()]);
        }
    }
}
