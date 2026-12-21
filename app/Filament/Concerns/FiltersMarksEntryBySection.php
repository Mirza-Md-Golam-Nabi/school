<?php

namespace App\Filament\Concerns;

use App\Models\Section;
use App\Models\StudentProfile;
use Illuminate\Support\Collection;

/**
 * The Section filter of the Enter Marks and Attendance Totals pages (admin +
 * teacher): shows only
 * one section's students, or all of them. Only the display is filtered -
 * every student's row stays on the page (hidden), so marks typed in one
 * section are kept when switching to another, Save Marks saves them all, and
 * the browser draft still tracks them. A hidden row with a validation error
 * is shown again so the error is never out of sight.
 *
 * Expects the page's $classId and getStudents().
 */
trait FiltersMarksEntryBySection
{
    public string $sectionFilter = self::ALL_SECTIONS;

    public const ALL_SECTIONS = 'all';

    public const NO_SECTION = 'none';

    /**
     * The filter the page opens with; the teacher page picks the teacher's
     * own section.
     */
    protected function defaultSectionFilter(): string
    {
        return self::ALL_SECTIONS;
    }

    protected function initSectionFilter(): void
    {
        $this->sectionFilter = $this->defaultSectionFilter();
        $this->updatedSectionFilter();
    }

    /**
     * Back to All Sections if the value is not one of the options.
     */
    public function updatedSectionFilter(): void
    {
        if (! array_key_exists($this->sectionFilter, $this->getSectionFilterOptions($this->getStudents()))) {
            $this->sectionFilter = self::ALL_SECTIONS;
        }
    }

    /**
     * "All Sections", the class's sections and, when some student has none,
     * "No Section" - empty when the class has no sections (no filter shown).
     *
     * @param  Collection<int, StudentProfile>  $students
     * @return array<string, string>
     */
    public function getSectionFilterOptions(Collection $students): array
    {
        $sections = Section::query()
            ->where('class_id', $this->classId)
            ->orderBy('name')
            ->pluck('name', 'id');

        if ($sections->isEmpty()) {
            return [];
        }

        $options = [self::ALL_SECTIONS => 'All Sections'];

        foreach ($sections as $id => $name) {
            $options[(string) $id] = $name;
        }

        if ($students->contains(fn (StudentProfile $student): bool => $student->current_section_id === null)) {
            $options[self::NO_SECTION] = 'No Section';
        }

        return $options;
    }

    public function isStudentInSectionFilter(StudentProfile $student): bool
    {
        return match ($this->sectionFilter) {
            self::ALL_SECTIONS => true,
            self::NO_SECTION => $student->current_section_id === null,
            default => (string) $student->current_section_id === $this->sectionFilter,
        };
    }

    /**
     * @return Collection<int, StudentProfile>
     */
    public function getStudentsInSectionFilter(): Collection
    {
        return $this->getStudents()
            ->filter(fn (StudentProfile $student): bool => $this->isStudentInSectionFilter($student))
            ->values();
    }

    /**
     * The chosen section's name for a file name, or null for all students.
     */
    public function getSectionFilterLabel(): ?string
    {
        return match ($this->sectionFilter) {
            self::ALL_SECTIONS => null,
            self::NO_SECTION => 'No Section',
            default => Section::query()->whereKey((int) $this->sectionFilter)->value('name'),
        };
    }

    /**
     * Whether a student's own marks, attendance or Tutorial boxes failed
     * validation.
     */
    public function studentHasMarksErrors(int $studentId): bool
    {
        $pattern = '/^((marks|attendanceMarks)\.'.$studentId.'|combinedMarks\.\d+\.'.$studentId.')(\.|$)/';

        foreach ($this->getErrorBag()->keys() as $key) {
            if (preg_match($pattern, $key)) {
                return true;
            }
        }

        return false;
    }
}
