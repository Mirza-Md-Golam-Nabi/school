<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\PromotionStatus;
use App\Filament\Pages\PromoteStudentsForClass;
use App\Filament\Teacher\Concerns\PromotesIntoOwnClass;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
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
    use PromotesIntoOwnClass;

    protected static ?string $slug = 'promote-into-my-class/students';

    public function mount(): void
    {
        parent::mount();

        $this->abortUnlessOwnTarget();
    }

    public function getTitle(): string
    {
        return $this->ownTargetTitle('Promote');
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
        return $this->ownTargetClassOptions();
    }

    protected function sectionOptionsFor(int $classId): array
    {
        return $this->onlyAllowedSections(parent::sectionOptionsFor($classId));
    }

    protected function sectionRequiredFor(int $classId): bool
    {
        return $this->allowedSectionIds() !== null;
    }

    protected function resolveDefaultSectionId(StudentProfile $record, ?int $targetClassId): ?int
    {
        return $this->allowedSectionOr(parent::resolveDefaultSectionId($record, $targetClassId));
    }

    protected function canCollectFees(): bool
    {
        return self::canTakeFees();
    }

    protected function guardPromotion(StudentProfile $record, array $data, PromotionStatus $status, Action $action): void
    {
        if ((int) $record->current_class_id === ($this->target()['source']->id ?? null)
            && $this->allowsOwnPromotion($status, $data['class_id'] ?? null, $data['section_id'] ?? null)) {
            return;
        }

        Notification::make()
            ->danger()
            ->title($this->notOwnPromotionMessage())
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
}
