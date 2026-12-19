<?php

namespace App\Filament\Teacher\Pages;

use App\Actions\ResolveEligibleStudentsForSubject;
use App\Filament\Concerns\EntersAttendanceMarks;
use App\Filament\Concerns\EntersCombinedExamMarks;
use App\Filament\Concerns\FiltersMarksEntryBySection;
use App\Filament\Concerns\HasExamMarksSpreadsheetActions;
use App\Filament\Concerns\ListsSubjectExemptStudents;
use App\Filament\Concerns\LocksPublishedExamMarks;
use App\Filament\Teacher\Resources\Exams\ExamResource;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\Section;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherSubject;
use App\Support\ClassTeacherAccess;
use App\Support\MarksheetLayout;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;
use UnitEnum;

class EnterStudentMarks extends Page
{
    use EntersAttendanceMarks;
    use EntersCombinedExamMarks;
    use FiltersMarksEntryBySection;
    use HasExamMarksSpreadsheetActions;
    use ListsSubjectExemptStudents;
    use LocksPublishedExamMarks;

    protected string $view = 'filament.shared.enter-student-marks';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static bool $shouldRegisterNavigation = false;

    #[Url(as: 'examId')]
    public int $examId = 0;

    #[Url(as: 'subjectId')]
    public int $subjectId = 0;

    #[Url(as: 'classId')]
    public int $classId = 0;

    /** @var array<int|string, array<string, mixed>> */
    public array $marks = [];

    public function mount(): void
    {
        abort_unless($this->examId && $this->subjectId && $this->classId, 404);

        abort_unless($this->teacherCanEnterMarks(), 403);

        $this->loadExistingResults();
        $this->loadAttendanceMarks();
        $this->loadCombinedMarks();
        $this->initSectionFilter();
    }

    /**
     * A teacher given only some sections of this subject (Assign Subject with
     * a section) opens on their first such section; one teaching the whole
     * class opens on All Sections.
     */
    protected function defaultSectionFilter(): string
    {
        $sessionYear = Exam::whereKey($this->examId)->value('session_year');

        $sectionIds = TeacherSubject::query()
            ->where('teacher_id', auth()->user()?->teacherProfile?->id)
            ->where('class_id', $this->classId)
            ->where('subject_id', $this->subjectId)
            ->where('session_year', $sessionYear)
            ->pluck('section_id');

        if ($sectionIds->isEmpty() || $sectionIds->contains(null)) {
            return self::ALL_SECTIONS;
        }

        $sectionId = Section::query()->whereIn('id', $sectionIds)->orderBy('name')->value('id');

        return $sectionId === null ? self::ALL_SECTIONS : (string) $sectionId;
    }

    /**
     * Only the teacher assigned (via TeacherSubject) to this class+subject for
     * the exam's session year, or the class teacher the admin lets enter every
     * subject's marks, may enter marks - re-checked in save() too, since the
     * URL-bound properties could otherwise be tampered with after mount. The
     * class must be the exam's own, as access is decided by the exam's class.
     */
    private function teacherCanEnterMarks(): bool
    {
        $exam = Exam::find($this->examId);
        $user = auth()->user();

        return $exam !== null
            && $user !== null
            && (int) $exam->class_id === $this->classId
            && ClassTeacherAccess::canEnterMarksOf($user, $exam, $this->subjectId);
    }

    protected function authorizeMarksEntry(): void
    {
        abort_unless($this->teacherCanEnterMarks(), 403);
    }

    private function loadExistingResults(): void
    {
        $results = StudentResult::where('exam_id', $this->examId)
            ->where('subject_id', $this->subjectId)
            ->get()
            ->keyBy('student_id');

        foreach ($this->getStudents() as $student) {
            $result = $results->get($student->id);
            $this->marks[$student->id] = [
                'mcq_marks' => $result?->mcq_marks,
                'written_marks' => $result?->written_marks,
                'practical_marks' => $result?->practical_marks,
                'is_absent' => (bool) ($result?->is_absent ?? false),
                'is_theory_absent' => (bool) ($result?->is_theory_absent ?? false),
                'is_practical_absent' => (bool) ($result?->is_practical_absent ?? false),
            ];
        }
    }

    /**
     * Whether absence is marked per part - theory (MCQ + written) and
     * practical - instead of for the whole subject: only where the subject
     * has a practical exam besides MCQ / written.
     */
    public function marksAbsencePerPart(): bool
    {
        $config = $this->getSubjectConfig();

        return $config?->practical_total !== null
            && ($config->mcq_total !== null || $config->written_total !== null);
    }

    public function getTitle(): string|Htmlable
    {
        $subject = Subject::find($this->subjectId);

        return 'Enter Marks - '.($subject?->display_name ?? 'Subject');
    }

    public function getBreadcrumbs(): array
    {
        return [
            ExamResource::getUrl('view', ['record' => $this->examId]) => 'Exam',
            '' => 'Enter Marks',
        ];
    }

    public function getBackUrl(): string
    {
        return ExamResource::getUrl('view', ['record' => $this->examId]);
    }

    public function getStudents(): Collection
    {
        $sessionYear = Exam::whereKey($this->examId)->value('session_year');

        // A missing exam lists no one rather than every session's students.
        if ($sessionYear === null) {
            return collect();
        }

        return app(ResolveEligibleStudentsForSubject::class)->execute($this->classId, $this->subjectId, (int) $sessionYear, $this->examId);
    }

    public function getSubjectConfig(): ?ExamSubjectConfig
    {
        return ExamSubjectConfig::where('exam_id', $this->examId)
            ->where('subject_id', $this->subjectId)
            ->first();
    }

    private function validateMarks(): void
    {
        $this->resetErrorBag();

        $config = $this->getSubjectConfig();

        $class = Classes::find($this->classId);

        $limits = [
            'mcq_marks' => ['label' => MarksheetLayout::markPartLabel('mcq', $class).' marks', 'max' => $config?->mcq_total],
            'written_marks' => ['label' => MarksheetLayout::markPartLabel('written', $class).' marks', 'max' => $config?->written_total],
            'practical_marks' => ['label' => MarksheetLayout::markPartLabel('practical', $class).' marks', 'max' => $config?->practical_total],
        ];

        $rules = [];
        $attributes = [];

        foreach ($limits as $field => ['label' => $label, 'max' => $max]) {
            if ($max === null) {
                continue;
            }

            $rules["marks.*.{$field}"] = ['nullable', 'numeric', 'min:0', "max:{$max}"];
            $attributes["marks.*.{$field}"] = $label;
        }

        if ($rules === []) {
            return;
        }

        $perPart = $this->marksAbsencePerPart();

        $marksForValidation = collect($this->marks)
            ->map(fn (array $mark): array => StudentResult::markEntryAttributes($mark, $perPart))
            ->all();

        Validator::make(['marks' => $marksForValidation], $rules, [], $attributes)->validate();
    }

    public function save(): void
    {
        abort_unless($this->teacherCanEnterMarks(), 403);

        if ($this->refuseLockedMarksEntry()) {
            return;
        }

        $this->validateMarks();
        $this->validateCombinedMarks();
        $this->saveAttendanceMarks();

        // One query for the rows that already exist, instead of the SELECT
        // that updateOrCreate() would run for every student.
        $existingResults = StudentResult::where('exam_id', $this->examId)
            ->where('subject_id', $this->subjectId)
            ->whereIn('student_id', array_map('intval', array_keys($this->marks)))
            ->get()
            ->keyBy('student_id');

        $perPart = $this->marksAbsencePerPart();

        foreach ($this->marks as $studentId => $mark) {
            $result = $existingResults->get((int) $studentId) ?? new StudentResult([
                'exam_id' => $this->examId,
                'subject_id' => $this->subjectId,
                'student_id' => (int) $studentId,
            ]);

            $result->fill([
                'class_id' => $this->classId,
                ...StudentResult::markEntryAttributes($mark, $perPart),
            ])->save();
        }

        $this->saveCombinedMarks();

        $this->dispatch('marks-saved');

        Notification::make()
            ->success()
            ->title('মার্ক্স সফলভাবে সেভ হয়েছে')
            ->send();
    }
}
