<?php

namespace App\Filament\Teacher\Concerns;

use App\Enums\Permissions\FeePermission;
use App\Models\Classes;
use App\Support\ClassTeacherPromotion;

/**
 * What the class teacher's single and bulk Promote pages share: the target
 * (own class, and own sections for a section's teacher) of the source class
 * in the URL, access, the title, the one target class, the section filter
 * and the fee permission.
 */
trait PromotesIntoOwnClass
{
    /**
     * @var array{target: Classes, source: Classes, section_ids: list<int>|null}|null
     */
    private ?array $target = null;

    public static function canAccess(): bool
    {
        return ClassTeacherPromotion::targetsFor(auth()->user())->isNotEmpty();
    }

    /**
     * @return array{target: Classes, source: Classes, section_ids: list<int>|null}|null
     */
    protected function target(): ?array
    {
        return $this->target ??= ClassTeacherPromotion::targetForSource(auth()->user(), $this->classId);
    }

    protected function abortUnlessOwnTarget(): void
    {
        abort_unless($this->target() !== null, 403);
    }

    protected function ownTargetTitle(string $prefix): string
    {
        $target = $this->target();

        return $prefix.' - '.($target ? $target['source']->name.' → '.$target['target']->name : 'Class');
    }

    /**
     * @return array<int, string>
     */
    protected function ownTargetClassOptions(): array
    {
        $target = $this->target();

        return $target ? [$target['target']->id => $target['target']->name] : [];
    }

    /**
     * The section ids a section's teacher is limited to; null = any section.
     *
     * @return list<int>|null
     */
    protected function allowedSectionIds(): ?array
    {
        return $this->target()['section_ids'] ?? null;
    }

    /**
     * @param  array<int|string, string>  $options  section id => name
     * @return array<int|string, string>
     */
    protected function onlyAllowedSections(array $options): array
    {
        $allowed = $this->allowedSectionIds();

        return $allowed === null
            ? $options
            : array_filter($options, fn (int|string $sectionId): bool => in_array((int) $sectionId, $allowed, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The admin's default section kept when allowed, otherwise the section
     * teacher's only section (or none to pick from several).
     */
    protected function allowedSectionOr(?int $sectionId): ?int
    {
        $allowed = $this->allowedSectionIds();

        if ($allowed === null || in_array((int) $sectionId, $allowed, true)) {
            return $sectionId;
        }

        return count($allowed) === 1 ? $allowed[0] : null;
    }

    protected function allowsOwnPromotion(mixed $status, mixed $classId, mixed $sectionId): bool
    {
        return ClassTeacherPromotion::allows(
            $this->target(),
            $status,
            (int) $classId,
            filled($sectionId) ? (int) $sectionId : null,
        );
    }

    protected function notOwnPromotionMessage(): string
    {
        return 'শুধু নিজের ক্লাস'.($this->allowedSectionIds() !== null ? ' ও সেকশনে (Section অবশ্যই দিন)' : '').' promote করতে পারবেন।';
    }

    protected static function canTakeFees(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::CREATE_FEE_PAYMENTS->value);
    }
}
