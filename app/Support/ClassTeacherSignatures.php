<?php

namespace App\Support;

use App\Enums\ClassTeacherSignatureMode;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\Section;
use App\Models\TeacherProfile;
use Illuminate\Support\Collection;

/**
 * Which class teachers' signatures print on an exam's documents: the class's
 * one teacher, or - where the class is set to "by section" - the teachers of
 * the sections ticked to sign. A ticked section without a teacher of its own
 * is signed by the class's; a teacher who uploaded no signature leaves the
 * space blank, for signing by hand.
 */
final class ClassTeacherSignatures
{
    /**
     * Local path of the signature on a student's marksheet, or null to leave
     * the space blank.
     */
    public static function forMarksheet(Marksheet $marksheet): ?string
    {
        $class = $marksheet->exam?->class;

        if (! self::isBySection($class, $class?->marksheet_teacher_signature)) {
            return self::path($class?->classTeacher);
        }

        $sectionId = $marksheet->student?->sectionAndRollFor($marksheet->exam)['section']?->id;
        $section = self::sections($class)->firstWhere('id', $sectionId);

        if ($section === null) {
            return self::path($class->classTeacher);
        }

        return $section->signs_marksheets ? self::path($section->classTeacher ?? $class->classTeacher) : null;
    }

    /**
     * The "Class Teacher" spaces of a tabulation sheet or exam report, side by
     * side; $section is the one the sheet is limited to. `label` names the
     * sections a teacher signs for, where that needs telling.
     *
     * @return list<array{path: ?string, label: ?string}>
     */
    public static function forSheet(Exam $exam, ?Section $section = null): array
    {
        $class = $exam->class;

        if (! self::isBySection($class, $class?->exam_sheet_teacher_signature)) {
            return [['path' => self::path($class?->classTeacher), 'label' => null]];
        }

        $sections = self::sections($class);
        $signing = $sections
            ->when($section !== null, fn (Collection $sections): Collection => $sections->where('id', $section->id))
            ->where('signs_exam_sheets', true);

        if ($signing->isEmpty()) {
            return [['path' => null, 'label' => null]];
        }

        // A teacher of several sections signs once; sections without any teacher keep a space each.
        $spaces = $signing->groupBy(fn (Section $section): string => ($teacher = $section->classTeacher ?? $class->classTeacher) ? "teacher-{$teacher->id}" : "section-{$section->id}");
        $needsLabel = $section === null && ! ($spaces->count() === 1 && $signing->count() === $sections->count());

        return $spaces
            ->map(fn (Collection $signedSections): array => [
                'path' => self::path($signedSections->first()->classTeacher ?? $class->classTeacher),
                'label' => $needsLabel ? $signedSections->map(fn (Section $section): string => $section->title())->implode(', ') : null,
            ])
            ->values()
            ->all();
    }

    private static function isBySection(?Classes $class, ?ClassTeacherSignatureMode $mode): bool
    {
        return $class !== null && $class->has_section && $mode === ClassTeacherSignatureMode::BySection;
    }

    /**
     * Loaded on the class itself, so a whole class's marksheets ask once.
     *
     * @return Collection<int, Section>
     */
    private static function sections(Classes $class): Collection
    {
        return $class->loadMissing(['classTeacher', 'sections.classTeacher'])->sections->sortBy('name')->values()->toBase();
    }

    private static function path(?TeacherProfile $teacher): ?string
    {
        return PdfImage::path($teacher?->signature);
    }
}
