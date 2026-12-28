<?php

namespace App\Models;

use App\Models\Classes;
use App\Support\ClassGroupSubjectDefinitions;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Group extends Model
{
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = ['name', 'name_bn', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Locale-aware group name - বাংলা locale-এ name_bn (fallback: name), অন্যথায় name।
     */
    public function getDisplayNameAttribute(): string
    {
        if (app()->getLocale() === 'bn' && filled($this->name_bn)) {
            return $this->name_bn;
        }

        return $this->name;
    }

    /**
     * Orders groups in the secondary level's fixed sequence (Science,
     * Business Studies, Humanities); any other group comes after them, by id.
     */
    #[Scope]
    protected function inSecondaryGroupOrder(Builder $query): void
    {
        $groupNames = ClassGroupSubjectDefinitions::SECONDARY_GROUPS;

        $cases = collect($groupNames)
            ->keys()
            ->map(fn (int $position): string => "when ? then {$position}")
            ->implode(' ');

        $query
            ->orderByRaw("case {$this->qualifyColumn('name')} {$cases} else ".count($groupNames).' end', $groupNames)
            ->orderBy($this->qualifyColumn('id'));
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classes::class, 'class_groups', 'group_id', 'class_id')
            ->using(ClassGroup::class)
            ->withTimestamps();
    }

    /**
     * The groups a class has, for a dropdown (id => name).
     *
     * @return Collection<int, string>
     */
    public static function dropdownOptionsByClass(int $classId): Collection
    {
        return static::query()
            ->whereHas('classes', fn (Builder $class) => $class->whereKey($classId))
            ->orderBy('name')
            ->pluck('name', 'id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('group')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." group \"{$this->name}\".");
    }
}
