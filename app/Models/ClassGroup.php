<?php

namespace App\Models;

use App\Traits\LogsRelationLabels;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ClassGroup extends Pivot
{
    use LogsActivity;
    use LogsRelationLabels;

    /**
     * class_groups has its own auto-incrementing `id` - see ClassGroupSubject
     * for why Pivot's default (false) breaks a later re-select by key.
     */
    public $incrementing = true;

    protected $table = 'class_groups';

    protected $fillable = [
        'class_id',
        'group_id',
        'main_optional_count',
    ];

    protected $casts = [
        'main_optional_count' => 'integer',
    ];

    /**
     * কয়টা main optional subject একজন student-কে এই class + group-এর optional
     * pool থেকে নিতে হবে। Group ছাড়া বা class-এ group যুক্ত না থাকলে ০।
     */
    public static function mainOptionalCount(?int $classId, ?int $groupId): int
    {
        if (! $classId || ! $groupId) {
            return 0;
        }

        return (int) (static::query()
            ->where('class_id', $classId)
            ->where('group_id', $groupId)
            ->value('main_optional_count') ?? 0);
    }

    /**
     * Student-এর main optional subject সংখ্যা class + group-এর নির্ধারিত সংখ্যার
     * সাথে না মিললে সতর্কবার্তা - সেভ আটকানো হয় না, শুধু জানানো হয়। Group-এর
     * নিজস্ব optional pool খালি হলে বা সংখ্যা ০ হলে বাছাইয়ের কিছু নেই, তাই
     * সতর্কবার্তাও নেই।
     */
    public static function mainOptionalCountWarning(?int $classId, ?int $groupId, int $selectedCount): ?string
    {
        $requiredCount = static::mainOptionalCount($classId, $groupId);

        if ($requiredCount === 0 || $selectedCount === $requiredCount) {
            return null;
        }

        if (ClassGroupSubject::mainOptionalSubjectOptions($classId, $groupId)->isEmpty()) {
            return null;
        }

        return "এই group-এ {$requiredCount}টা main optional subject বাছাই করার কথা, বাছাই করা হয়েছে {$selectedCount}টা।";
    }

    /**
     * Student profile সেভ হওয়ার পর main optional subject সংখ্যা না মিললে
     * সতর্কবার্তা পাঠায় (সেভ আগেই হয়ে গেছে)।
     *
     * @param  array<int, int|string|null>  $mainOptionalSubjectIds
     */
    public static function notifyMainOptionalCountMismatch(StudentProfile $student, array $mainOptionalSubjectIds): void
    {
        $warning = static::mainOptionalCountWarning(
            $student->current_class_id ? (int) $student->current_class_id : null,
            $student->current_group_id ? (int) $student->current_group_id : null,
            count(array_filter($mainOptionalSubjectIds, fn (mixed $subjectId): bool => filled($subjectId))),
        );

        if ($warning !== null) {
            Notification::make()
                ->warning()
                ->title('Main optional subject সম্পূর্ণ হয়নি')
                ->body($warning)
                ->persistent()
                ->send();
        }
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('class_group')
            ->setDescriptionForEvent(fn (string $eventName): string => $this->activityLogDescription($eventName));
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'class_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Classes::class, $id),
            'group_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Group::class, $id),
        ];
    }

    private function activityLogDescription(string $eventName): string
    {
        $classLabel = self::activityNameLabel(Classes::class, $this->class_id) ?? "Class #{$this->class_id}";
        $groupLabel = self::activityNameLabel(Group::class, $this->group_id) ?? "Group #{$this->group_id}";

        return match ($eventName) {
            'created' => "Attached group \"{$groupLabel}\" to class \"{$classLabel}\".",
            'deleted' => "Detached group \"{$groupLabel}\" from class \"{$classLabel}\".",
            default => "Updated group \"{$groupLabel}\" attachment on class \"{$classLabel}\".",
        };
    }
}
