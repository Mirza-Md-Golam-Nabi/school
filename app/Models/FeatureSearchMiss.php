<?php

namespace App\Models;

use Database\Factories\FeatureSearchMissFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something typed in the feature search (Ctrl + K) of a panel (admin or
 * teacher) that found nothing, kept once per panel and text with how often
 * it was searched, so the missing words can be added to the search.
 */
class FeatureSearchMiss extends Model
{
    /** @use HasFactory<FeatureSearchMissFactory> */
    use HasFactory;

    protected $fillable = [
        'panel',
        'query',
        'times',
        'last_user_id',
        'last_searched_at',
    ];

    protected $casts = [
        'times' => 'integer',
        'last_searched_at' => 'datetime',
    ];

    public function lastUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_user_id');
    }
}
