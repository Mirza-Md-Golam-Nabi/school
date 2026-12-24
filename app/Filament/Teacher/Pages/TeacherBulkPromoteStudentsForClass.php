<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\PromotionStatus;
use App\Filament\Pages\BulkPromoteStudentsForClass;
use App\Filament\Teacher\Concerns\PromotesIntoOwnClass;
use App\Models\StudentProfile;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The admin's Bulk Promote page for a class teacher: every student of the
 * class below, each either promoted into the teacher's class (and section)
 * or left for now. A section's teacher starts with everyone left out and
 * picks their own students.
 */
class TeacherBulkPromoteStudentsForClass extends BulkPromoteStudentsForClass
{
    use PromotesIntoOwnClass;

    protected static ?string $slug = 'promote-into-my-class/bulk';

    public function mount(): void
    {
        $this->abortUnlessOwnTarget();

        parent::mount();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->ownTargetTitle('Bulk Promote');
    }

    public function getBreadcrumbs(): array
    {
        return [
            PromoteIntoMyClass::getUrl() => 'Promote',
            $this->getBackUrl() => $this->resolveClass()?->name ?? 'Class',
            '' => 'Bulk Promote',
        ];
    }

    public function getBackUrl(): string
    {
        return TeacherPromoteStudentsForClass::getUrl(['classId' => $this->classId, 'year' => $this->year]);
    }

    public function statusOptions(): array
    {
        return [
            PromotionStatus::Promoted->value => PromotionStatus::Promoted->getLabel(),
            self::SKIP_STATUS => 'এখন নয়',
        ];
    }

    public function getTargetClassOptions(): Collection
    {
        return collect($this->ownTargetClassOptions());
    }

    public function getSectionOptions(?int $classId): Collection
    {
        return collect($this->onlyAllowedSections(parent::getSectionOptions($classId)->all()));
    }

    public function canCreateInvoices(): bool
    {
        return self::canTakeFees();
    }

    /**
     * A section's teacher starts with everyone left out, their own section
     * filled in, and ticks the students who join it.
     *
     * @param  EloquentCollection<int, StudentProfile>  $students
     */
    protected function afterRowsFilled(EloquentCollection $students): void
    {
        if ($this->allowedSectionIds() === null) {
            return;
        }

        foreach ($this->promotions as $studentId => $row) {
            $this->promotions[$studentId]['status'] = self::SKIP_STATUS;
            $this->promotions[$studentId]['section_id'] = $this->allowedSectionOr(filled($row['section_id'] ?? null) ? (int) $row['section_id'] : null);
        }
    }

    protected function promotionRowsProblem(array $rows): ?string
    {
        $sourceIds = $this->getStudents()->modelKeys();

        foreach ($rows as $studentId => $row) {
            if (! in_array((int) $studentId, $sourceIds, true)
                || ! $this->allowsOwnPromotion($row['status'] ?? null, $row['class_id'] ?? null, $row['section_id'] ?? null)) {
                return $this->notOwnPromotionMessage();
            }
        }

        return null;
    }
}
