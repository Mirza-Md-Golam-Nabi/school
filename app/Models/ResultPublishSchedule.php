<?php

namespace App\Models;

use App\Support\AcademicSession;
use Database\Factories\ResultPublishScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The time every class's exam of one exam type and session publishes its
 * result on its own - unless the exam has its own time
 * (`exams.scheduled_publish_at`). See PublishScheduledExamResultsAction.
 */
class ResultPublishSchedule extends Model
{
    /** @use HasFactory<ResultPublishScheduleFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'exam_type_id',
        'session_year',
        'publish_at',
        'created_by',
    ];

    protected $casts = [
        'session_year' => 'integer',
        'publish_at' => 'datetime',
    ];

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Every class's exam of this exam type and session, trashed ones left out.
     */
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'exam_type_id', 'exam_type_id')
            ->where('exams.session_year', $this->session_year);
    }

    public function sessionLabel(): string
    {
        return AcademicSession::label($this->session_year);
    }

    public function displayLabel(): string
    {
        return "{$this->examType?->name} ({$this->sessionLabel()})";
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['exam_type_id', 'session_year', 'publish_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('exam')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." result publish schedule \"{$this->displayLabel()}\".");
    }
}
