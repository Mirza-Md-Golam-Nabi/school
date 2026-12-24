<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many periods a week a subject needs in a class - "Math 6".
 */
class RoutineSubjectLoad extends Model
{
    protected $fillable = [
        'class_id',
        'subject_id',
        'periods_per_week',
    ];

    protected $casts = [
        'periods_per_week' => 'integer',
    ];

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
