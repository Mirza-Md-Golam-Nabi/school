<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * The ready-made PDF of every active student's ID card across all classes,
 * stored on the local disk. There is only ever one row - see current().
 */
class StudentIdCardBundle extends Model
{
    protected $fillable = [
        'file_path',
        'card_count',
        'is_generated',
        'generation_token',
        'requested_by_id',
        'file_generated_at',
        'failed_at',
    ];

    protected $casts = [
        'card_count' => 'integer',
        'is_generated' => 'boolean',
        'file_generated_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    /**
     * The school's one bundle row, or null when none was ever requested.
     */
    public static function current(): ?self
    {
        return self::query()->oldest('id')->first();
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * A queued build has not finished (or failed) yet.
     */
    public function isGenerating(): bool
    {
        return ! $this->is_generated && $this->failed_at === null;
    }

    /**
     * Built and stored, so it can be downloaded right now.
     */
    public function isReady(): bool
    {
        return $this->is_generated && $this->card_count > 0 && $this->hasStoredFile();
    }

    public function hasStoredFile(): bool
    {
        return $this->file_path !== null && Storage::disk('local')->exists($this->file_path);
    }

    public function deleteStoredFile(): void
    {
        if ($this->hasStoredFile()) {
            Storage::disk('local')->delete($this->file_path);
        }
    }
}
