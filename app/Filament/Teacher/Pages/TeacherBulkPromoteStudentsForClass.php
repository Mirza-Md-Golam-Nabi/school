<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\Permissions\FeePermission;
use App\Enums\PromotionStatus;
use App\Filament\Pages\BulkPromoteStudentsForClass;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Support\ClassTeacherPromotion;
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
    protected static ?string $slug = 'promote-into-my-class/bulk';

    /**
     * @var array{target: Classes, source: Classes, section_ids: list<int>|null}|null
     */
    private ?array $target = null;

    public static function canAccess(): bool
    {
        return ClassTeacherPromotion::targetsFor(auth()->user())->isNotEmpty();
    }

    public function mount(): void
    {
        abort_unless($this->target() !== null, 403);

        parent::mount();
    }

    public function getTitle(): string|Htmlable
    {
        $target = $this->target();

        return 'Bulk Promote - '.($target ? $target['source']->name.' → '.$target['target']->name : 'Class');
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
        $target = $this->target();

        return collect($target ? [$target['target']->id => $target['target']->name] : []);
    }

    public function getSectionOptions(?int $classId): Collection
    {
        $options = parent::getSectionOptions($classId);
        $allowed = $this->target()['section_ids'] ?? null;

        return $allowed === null
            ? $options
            : $options->filter(fn (string $name, int|string $sectionId): bool => in_array((int) $sectionId, $allowed, true));
    }

    public function canCreateInvoices(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::CREATE_FEE_PAYMENTS->value);
    }

    /**
     * A section's teacher starts with everyone left out, their own section
     * filled in, and ticks the students who join it.
     *
     * @param  EloquentCollection<int, StudentProfile>  $students
     */
    protected function afterRowsFilled(EloquentCollection $students): void
    {
        $allowed = $this->target()['section_ids'] ?? null;

        if ($allowed === null) {
            return;
        }

        foreach ($this->promotions as $studentId => $row) {
            $this->promotions[$studentId]['status'] = self::SKIP_STATUS;

            if (! in_array((int) ($row['section_id'] ?? 0), $allowed, true)) {
                $this->promotions[$studentId]['section_id'] = count($allowed) === 1 ? $allowed[0] : null;
            }
        }
    }

    protected function promotionRowsProblem(array $rows): ?string
    {
        $target = $this->target();
        $sourceIds = $this->getStudents()->modelKeys();

        foreach ($rows as $studentId => $row) {
            $sectionId = filled($row['section_id'] ?? null) ? (int) $row['section_id'] : null;

            $allowed = $target
                && in_array((int) $studentId, $sourceIds, true)
                && ($row['status'] ?? null) === PromotionStatus::Promoted->value
                && (int) ($row['class_id'] ?? 0) === $target['target']->id
                && ($target['section_ids'] === null || in_array($sectionId, $target['section_ids'], true));

            if (! $allowed) {
                return 'শুধু নিজের ক্লাস'.(($target['section_ids'] ?? null) !== null ? ' ও সেকশনে (Section অবশ্যই দিন)' : '').' promote করতে পারবেন।';
            }
        }

        return null;
    }

    /**
     * @return array{target: Classes, source: Classes, section_ids: list<int>|null}|null
     */
    protected function target(): ?array
    {
        return $this->target ??= ClassTeacherPromotion::targetForSource(auth()->user(), $this->classId);
    }
}
