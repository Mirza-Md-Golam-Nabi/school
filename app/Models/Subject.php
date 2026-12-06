<?php

namespace App\Models;

use App\Enums\ClassLevel;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Subject extends Model
{
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'name_bn',
        'code',
        'parent_subject_id',
        'sort_order',
        'has_mcq',
        'has_written',
        'has_practical',
        'is_active',
    ];

    protected $casts = [
        'parent_subject_id' => 'integer',
        'sort_order' => 'integer',
        'has_mcq' => 'boolean',
        'has_written' => 'boolean',
        'has_practical' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * The main subject this paper belongs to (Biology 1st Paper → Biology).
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'parent_subject_id');
    }

    /**
     * The papers of this main subject (Biology → Biology 1st / 2nd Paper),
     * in the school-wide subject order.
     */
    public function papers(): HasMany
    {
        return $this->hasMany(Subject::class, 'parent_subject_id')->ordered();
    }

    public function isPaper(): bool
    {
        return $this->parent_subject_id !== null;
    }

    /**
     * The names a subject is listed by wherever a student's subjects are
     * shown: its papers (Biology 1st Paper, Biology 2nd Paper), or its own
     * name when it has none. Eager load `papers` when listing many subjects.
     *
     * @return Collection<int, string>
     */
    public function displayNamesWithPapers(): Collection
    {
        if ($this->papers->isEmpty()) {
            return collect([$this->display_name]);
        }

        return $this->papers
            ->map(fn (Subject $paper): string => $paper->display_name)
            ->values();
    }

    /**
     * Why this subject cannot join the given subjects of one exam (or one
     * exam's default), or null when it can: an exam takes a subject either
     * whole (Biology) or by its papers (Biology 1st / 2nd Paper), never both.
     *
     * @param  iterable<int, int|string>  $subjectIds
     */
    public function paperConflictAmong(iterable $subjectIds): ?string
    {
        $subjectIds = collect($subjectIds)->map(fn (mixed $id): int => (int) $id)->reject(fn (int $id): bool => $id === (int) $this->id);

        if ($this->isPaper() && $subjectIds->contains((int) $this->parent_subject_id)) {
            return "মূল বিষয় \"{$this->parent?->display_name}\" আগেই আছে - তার পত্র আলাদা যোগ করা যাবে না।";
        }

        $paper = self::query()
            ->whereKey($subjectIds->all())
            ->where('parent_subject_id', $this->id)
            ->first();

        if ($paper) {
            return "এর পত্র \"{$paper->display_name}\" আগেই আছে - মূল বিষয় আর তার পত্র একসাথে যোগ করা যাবে না।";
        }

        return null;
    }

    /**
     * Subjects a class's exams, merges and teachers can use: every subject in
     * the class syllabus, plus - in a college class only - the papers of
     * those subjects (the syllabus lists only the main subject - Biology -
     * not its papers). School classes share main subjects with college
     * (Bangla in Class 1-5, Physics in Class 9-10) but not their papers.
     */
    public function scopeTaughtInClass(Builder $query, int $classId): Builder
    {
        $inClass = fn (Builder $query) => $query->where('classes.id', $classId);

        return $query->where(fn (Builder $query) => $query
            ->whereHas('classes', $inClass)
            ->orWhereHas('parent', fn (Builder $query) => $query->whereHas('classes', fn (Builder $query) => $query
                ->where('classes.id', $classId)
                ->where('classes.level', ClassLevel::College))));
    }

    /**
     * Pivot entries that assign this subject to classes/groups.
     */
    public function classGroupSubjects(): HasMany
    {
        return $this->hasMany(ClassGroupSubject::class);
    }

    /**
     * Classes this subject is assigned to (via pivot).
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classes::class, 'class_group_subject', 'subject_id', 'class_id')
            ->using(ClassGroupSubject::class)
            ->withPivot('id', 'group_id', 'subject_type')
            ->withTimestamps();
    }

    /**
     * A new subject without an explicit position goes after every existing one.
     */
    protected static function booted(): void
    {
        static::creating(function (Subject $subject): void {
            if (! $subject->sort_order) {
                $subject->sort_order = (int) static::withTrashed()->max('sort_order') + 1;
            }
        });
    }

    public function scopeActive(Builder $query)
    {
        return $query->where('is_active', true);
    }

    /**
     * The school-wide subject order (marksheets, results) - the single place
     * that defines it. Models that hold a subject_id sort by it through the
     * OrdersBySubject trait, which reads the same columns.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Locale-aware subject name - বাংলা locale-এ name_bn (fallback: name), অন্যথায় name।
     */
    public function getDisplayNameAttribute(): string
    {
        if (app()->getLocale() === 'bn' && filled($this->name_bn)) {
            return $this->name_bn;
        }

        return $this->name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('subject')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." subject \"{$this->name}\".");
    }
}
