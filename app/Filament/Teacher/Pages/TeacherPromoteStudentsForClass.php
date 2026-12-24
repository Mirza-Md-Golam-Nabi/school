<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\Permissions\FeePermission;
use App\Enums\PromotionStatus;
use App\Filament\Pages\PromoteStudentsForClass;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Support\ClassTeacherPromotion;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * The admin's per-class Promote page for a class teacher: the students of
 * the class right below theirs, promoted only into their own class (and
 * section), with the fee part only for a teacher who may collect fees.
 */
class TeacherPromoteStudentsForClass extends PromoteStudentsForClass
{
    protected static ?string $slug = 'promote-into-my-class/students';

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
        parent::mount();

        abort_unless($this->target() !== null, 403);
    }

    public function getTitle(): string
    {
        $target = $this->target();

        return 'Promote - '.($target ? $target['source']->name.' → '.$target['target']->name : 'Class');
    }

    public function getBreadcrumbs(): array
    {
        return [
            PromoteIntoMyClass::getUrl() => 'Promote',
            '' => $this->resolveClass()?->name ?? 'Class',
        ];
    }

    public function getBackUrl(): string
    {
        return PromoteIntoMyClass::getUrl(['year' => $this->year]);
    }

    public function bulkPageUrl(): string
    {
        return TeacherBulkPromoteStudentsForClass::getUrl(['classId' => $this->classId, 'year' => $this->year]);
    }

    protected function getHeaderActions(): array
    {
        return collect(parent::getHeaderActions())
            ->reject(fn (Action $action): bool => $action->getName() === 'renumberRollsByGroup')
            ->values()
            ->all();
    }

    protected function statusOptions(): array
    {
        return [PromotionStatus::Promoted->value => PromotionStatus::Promoted->getLabel()];
    }

    protected function targetClassOptions(): array
    {
        $target = $this->target();

        return $target ? [$target['target']->id => $target['target']->name] : [];
    }

    protected function sectionOptionsFor(int $classId): array
    {
        $options = parent::sectionOptionsFor($classId);
        $allowed = $this->target()['section_ids'] ?? null;

        return $allowed === null
            ? $options
            : array_filter($options, fn (int|string $sectionId): bool => in_array((int) $sectionId, $allowed, true), ARRAY_FILTER_USE_KEY);
    }

    protected function sectionRequiredFor(int $classId): bool
    {
        return ($this->target()['section_ids'] ?? null) !== null;
    }

    /**
     * A section teacher's students go to their own section: the same-named
     * one when the admin's rule picks it, otherwise their only section.
     */
    protected function resolveDefaultSectionId(StudentProfile $record, ?int $targetClassId): ?int
    {
        $sectionId = parent::resolveDefaultSectionId($record, $targetClassId);
        $allowed = $this->target()['section_ids'] ?? null;

        if ($allowed === null || in_array((int) $sectionId, $allowed, true)) {
            return $sectionId;
        }

        return count($allowed) === 1 ? $allowed[0] : null;
    }

    protected function canCollectFees(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::CREATE_FEE_PAYMENTS->value);
    }

    protected function guardPromotion(StudentProfile $record, array $data, PromotionStatus $status, Action $action): void
    {
        $target = $this->target();
        $sectionId = filled($data['section_id'] ?? null) ? (int) $data['section_id'] : null;

        $allowed = $target
            && $status === PromotionStatus::Promoted
            && (int) $record->current_class_id === $target['source']->id
            && (int) ($data['class_id'] ?? 0) === $target['target']->id
            && ($target['section_ids'] === null || in_array($sectionId, $target['section_ids'], true));

        if ($allowed) {
            return;
        }

        Notification::make()
            ->danger()
            ->title('শুধু নিজের ক্লাস'.(($target['section_ids'] ?? null) !== null ? ' ও সেকশনে' : '').' promote করতে পারবেন।')
            ->send();

        $action->halt();
    }

    protected function canUndoPromotionOf(StudentProfile $record): bool
    {
        $history = $this->undoPromotion()->undoablePromotion($record);

        return $history !== null && ClassTeacherPromotion::canUndo(auth()->user(), $record, $history);
    }

    public function feeStructuresUrl(): ?string
    {
        return FeeStructureResource::canViewAny() ? FeeStructureResource::getUrl('index') : null;
    }

    /**
     * @return array{target: Classes, source: Classes, section_ids: list<int>|null}|null
     */
    protected function target(): ?array
    {
        return $this->target ??= ClassTeacherPromotion::targetForSource(auth()->user(), $this->classId);
    }
}
