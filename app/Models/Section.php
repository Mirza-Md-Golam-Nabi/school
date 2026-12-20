<?php

namespace App\Models;

use App\Models\Classes;
use App\Traits\LogsRelationLabels;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Section extends Model
{
    use LogsActivity;
    use LogsRelationLabels;
    use SoftDeletes;

    protected $fillable = ['class_id', 'name', 'class_teacher_id', 'signs_marksheets', 'signs_exam_sheets', 'capacity', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'signs_marksheets' => 'boolean',
        'signs_exam_sheets' => 'boolean',
    ];

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    /**
     * The section's own class teacher; null leaves it to the class's.
     */
    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'class_teacher_id');
    }

    /**
     * The name as printed on its own - "Section A" whether the school named
     * it "A" or "Section A".
     */
    public function title(): string
    {
        return Str::contains($this->name, ['section', 'শাখা', 'সেকশন'], ignoreCase: true) ? $this->name : "Section {$this->name}";
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public static function dropdownOptionsByClass(int $classId): Collection
    {
        return static::query()
            ->active()
            ->where('class_id', $classId)
            ->pluck('name', 'id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('section')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." section \"{$this->name}\" ({$this->class?->name}).");
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'class_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Classes::class, $id),
            'class_teacher_id' => fn (int|string|null $id): ?string => $id === null ? null : TeacherProfile::find($id)?->user?->name,
        ];
    }
}
