<?php

namespace App\Filament\Concerns;

use App\Actions\Attendance\BuildExamAttendanceSpreadsheetAction;
use App\Actions\Attendance\ImportExamAttendanceFromSpreadsheetAction;
use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\Attendance\ResolveStudentAttendanceTotals;
use App\Actions\Attendance\SaveExamAttendanceSummariesAction;
use App\Actions\Attendance\SaveStudentAttendanceMarksAction;
use App\Enums\AttendanceMarksInput;
use App\Enums\StudentStatus;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\StudentAttendanceMark;
use App\Models\StudentAttendanceSummary;
use App\Models\StudentProfile;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Attendance Totals" page: the class teacher or an admin writes each
 * student's total attendance up to an exam (e.g. when most days were taken on
 * paper), which the marksheet and attendance rankings then show instead of
 * the count of daily attendance rows.
 *
 * Where the exam's result rule wants one hand-written attendance number for
 * every subject, the page also has an "Attendance Marks" box per student,
 * saved on its own.
 *
 * Like Enter Marks, the page has a Section filter (other sections' rows stay
 * on the page, hidden), Download / Upload Excel, and a browser draft of the
 * boxes not yet saved (marks-entry-draft-script).
 */
trait ManagesExamAttendanceTotals
{
    use FiltersMarksEntryBySection;

    #[Url(as: 'classId')]
    public int $classId = 0;

    #[Url(as: 'examId')]
    public int $examId = 0;

    public int|string|null $workingDays = null;

    /** @var array<int|string, int|string|null> present days keyed by student id */
    public array $presentDays = [];

    /** @var array<int|string, int|float|string|null> hand-written attendance marks keyed by student id */
    public array $attendanceMarks = [];

    /**
     * Whether the logged-in user may write totals for this class.
     */
    abstract protected function canManageClass(int $classId): bool;

    /**
     * @return Collection<int, Classes>
     */
    abstract public function getClasses(): Collection;

    public function mount(): void
    {
        if ($this->examId && ($exam = Exam::find($this->examId))) {
            $this->classId = $exam->class_id;
        }

        if (! $this->classId) {
            $this->classId = (int) ($this->getClasses()->first()?->id ?? 0);
        }

        if ($this->classId) {
            abort_unless($this->canManageClass($this->classId), 403);
        }

        if (! $this->examId || $this->resolveExam()?->class_id !== $this->classId) {
            $this->examId = (int) ($this->getExams()->first()?->id ?? 0);
        }

        $this->loadTotals();
        $this->initSectionFilter();
    }

    public function updatedClassId(): void
    {
        abort_unless($this->canManageClass($this->classId), 403);

        $this->examId = (int) ($this->getExams()->first()?->id ?? 0);

        $this->loadTotals();
        $this->initSectionFilter();
    }

    public function updatedExamId(): void
    {
        $this->loadTotals();
        $this->initSectionFilter();
    }

    /**
     * Whether a student's present-days or attendance-marks box failed
     * validation - a hidden row with an error is shown again.
     */
    public function studentHasAttendanceErrors(int $studentId): bool
    {
        return $this->getErrorBag()->has("presentDays.{$studentId}")
            || $this->getErrorBag()->has("attendanceMarks.{$studentId}");
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->downloadAttendanceSpreadsheetAction(),
            $this->uploadAttendanceSpreadsheetAction(),
        ];
    }

    /**
     * The Section filter's students with the values the boxes show now.
     */
    protected function downloadAttendanceSpreadsheetAction(): Action
    {
        return Action::make('downloadAttendanceSpreadsheet')
            ->label('Download Excel')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->hidden(fn (): bool => $this->getStudents()->isEmpty())
            ->action(function (): StreamedResponse {
                $exam = $this->resolveExam();

                abort_unless($exam && $this->canManageClass($exam->class_id), 403);

                $builder = app(BuildExamAttendanceSpreadsheetAction::class);

                $contents = $builder->handle(
                    $exam,
                    $this->getStudentsInSectionFilter(),
                    $this->workingDays,
                    $this->presentDays,
                    $this->attendanceMarks,
                    $this->getAttendanceMarksForAllMax(),
                );

                return response()->streamDownload(
                    fn () => print ($contents),
                    $builder->fileName($exam, $this->getSectionFilterLabel()),
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    protected function uploadAttendanceSpreadsheetAction(): Action
    {
        return Action::make('uploadAttendanceSpreadsheet')
            ->label('Upload Excel')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('Upload Attendance from Excel')
            ->modalDescription('এই পেজের "Download Excel" থেকে নেওয়া ফাইলে উপস্থিতি লিখে এখানে আপলোড করুন। খালি ঘরের মান যেমন আছে তেমন থাকবে। ফাইলে একটা ভুল থাকলেও কিছুই সেভ হবে না - ভুলগুলো দেখানো হবে।')
            ->modalSubmitActionLabel('Upload')
            ->hidden(fn (): bool => $this->getStudents()->isEmpty())
            ->schema([
                FileUpload::make('file')
                    ->label('Excel File (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $exam = $this->resolveExam();

                abort_unless($exam && $this->canManageClass($exam->class_id), 403);

                $file = $data['file'];

                $result = app(ImportExamAttendanceFromSpreadsheetAction::class)->handle(
                    $file instanceof TemporaryUploadedFile ? $file->getRealPath() : (string) $file,
                    $exam,
                    $this->getStudents(),
                    $this->getAttendanceMarksForAllMax(),
                    auth()->id(),
                );

                if ($result['errors'] !== []) {
                    $shown = array_slice($result['errors'], 0, 15);
                    $remaining = count($result['errors']) - count($shown);

                    Notification::make()
                        ->danger()
                        ->title('আপলোড হয়নি - ফাইলে '.count($result['errors']).'টা ভুল আছে')
                        ->body(implode('<br>', array_map('e', $shown)).($remaining > 0 ? "<br>...আরও {$remaining}টা" : ''))
                        ->persistent()
                        ->send();

                    return;
                }

                $this->resetErrorBag();
                $this->loadTotals();
                $this->dispatch('marks-saved');

                $body = "{$result['totals']} জনের মোট উপস্থিতি সেভ হয়েছে।";

                if ($this->getAttendanceMarksForAllMax() !== null) {
                    $body .= " {$result['marks']} জনের Attendance Marks সেভ হয়েছে।";
                }

                Notification::make()
                    ->success()
                    ->title('উপস্থিতি আপলোড হয়েছে')
                    ->body($body.' খালি ঘরের মান আগের মতো আছে।')
                    ->send();
            });
    }

    /**
     * Exams of the selected class, newest first.
     *
     * @return Collection<int, Exam>
     */
    public function getExams(): Collection
    {
        if (! $this->classId) {
            return collect();
        }

        return Exam::with(['examType:id,name', 'class'])
            ->where('class_id', $this->classId)
            ->orderByDesc('session_year')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Active students of the class, plus anyone who already has a written
     * total for the exam.
     *
     * @return Collection<int, StudentProfile>
     */
    public function getStudents(): Collection
    {
        $exam = $this->resolveExam();

        if (! $exam) {
            return collect();
        }

        $idsWithTotals = StudentAttendanceSummary::where('exam_id', $exam->id)->pluck('student_id');

        return StudentProfile::with('user:id,name')
            ->withTrashed()
            ->where(function ($query) use ($exam, $idsWithTotals): void {
                $query->where(fn ($active) => $active
                    ->where('current_class_id', $exam->class_id)
                    ->where('status', StudentStatus::Active)
                    ->whereNull('deleted_at'))
                    ->orWhereIn('id', $idsWithTotals);
            })
            ->orderBy('roll_no')
            ->get();
    }

    /**
     * The daily-attendance numbers for the exam's class and session year,
     * shown next to each box for reference.
     *
     * @return array{working_days: int, present_days: Collection<int, int>}
     */
    public function getDeviceTotals(): array
    {
        $exam = $this->resolveExam();

        if (! $exam) {
            return ['working_days' => 0, 'present_days' => collect()];
        }

        $resolver = app(ResolveStudentAttendanceTotals::class);

        return [
            'working_days' => $resolver->deviceWorkingDays($exam->session_year, $exam->class_id),
            'present_days' => $resolver->devicePresentCounts($exam->session_year, $exam->class_id, $this->getStudents()->pluck('id')),
        ];
    }

    /**
     * Student ids that already have a saved written total for the exam.
     *
     * @return Collection<int, int>
     */
    public function getSavedStudentIds(): Collection
    {
        return StudentAttendanceSummary::where('exam_id', $this->examId)->pluck('student_id');
    }

    public function save(): void
    {
        $exam = $this->resolveExam();

        abort_unless($exam && $this->canManageClass($exam->class_id), 403);

        $this->resetErrorBag();

        $saved = app(SaveExamAttendanceSummariesAction::class)->handle(
            $exam,
            $this->workingDays,
            $this->presentDays,
            auth()->id(),
        );

        $this->dispatch('marks-saved', fields: ['workingDays', 'presentDays']);

        Notification::make()
            ->success()
            ->title('মোট উপস্থিতি সেভ হয়েছে')
            ->body("{$saved} জন ছাত্রের মোট উপস্থিতি সেভ হয়েছে।")
            ->send();
    }

    /**
     * "Back to device count" button, behind Filament's confirmation modal.
     */
    public function resetToDeviceCountAction(): Action
    {
        return Action::make('resetToDeviceCount')
            ->label('ডিভাইসের হিসাবে ফেরাও')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->size(Size::Small)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading('ডিভাইসের হিসাবে ফেরাবেন?')
            ->modalDescription('এই পরীক্ষার সব লেখা মোট উপস্থিতি মুছে যাবে। মার্কশিট আর attendance ranking আবার ডিভাইসের হিসাব দেখাবে।')
            ->modalSubmitActionLabel('হ্যাঁ, ফেরাও')
            ->disabled(fn (): bool => $this->getSavedStudentIds()->isEmpty())
            ->action(fn () => $this->resetToDeviceCount());
    }

    /**
     * Removes every written total of the exam, so the marksheet and rankings
     * go back to the daily attendance count.
     */
    protected function resetToDeviceCount(): void
    {
        $exam = $this->resolveExam();

        abort_unless($exam && $this->canManageClass($exam->class_id), 403);

        $removed = app(SaveExamAttendanceSummariesAction::class)->clear($exam);

        $this->resetErrorBag();
        $this->loadTotals();
        $this->dispatch('marks-saved', fields: ['workingDays', 'presentDays']);

        Notification::make()
            ->success()
            ->title('ডিভাইসের হিসাবে ফেরানো হয়েছে')
            ->body("{$removed} জন ছাত্রের লেখা মোট উপস্থিতি মুছে ফেলা হয়েছে।")
            ->send();
    }

    /**
     * The most a student's attendance marks may be, or null when the exam's
     * result does not take one hand-written number for every subject.
     */
    public function getAttendanceMarksForAllMax(): ?float
    {
        $exam = $this->resolveExam();
        $settings = $exam ? app(ResolveManualAttendanceMarks::class)->settingsFor($exam) : null;

        return $settings && $settings['input'] === AttendanceMarksInput::ManualForAll
            ? $settings['part_marks'] + 0
            : null;
    }

    public function saveAttendanceMarks(): void
    {
        $exam = $this->resolveExam();

        abort_unless($exam && $this->canManageClass($exam->class_id), 403);

        $maxMarks = $this->getAttendanceMarksForAllMax();

        abort_if($maxMarks === null, 404);

        $this->resetErrorBag();

        $saved = app(SaveStudentAttendanceMarksAction::class)->handle(
            $exam,
            null,
            collect($this->attendanceMarks)->only($this->getStudents()->pluck('id')->all())->all(),
            $maxMarks,
            auth()->id(),
        );

        $this->dispatch('marks-saved', fields: ['attendanceMarks']);

        Notification::make()
            ->success()
            ->title(__('Attendance marks saved'))
            ->body(__(':count students have attendance marks.', ['count' => $saved]))
            ->send();
    }

    public function resolveExam(): ?Exam
    {
        return $this->examId ? Exam::with(['examType:id,name', 'class'])->find($this->examId) : null;
    }

    /**
     * Fills the boxes with the saved totals, or with the daily-attendance
     * count where nothing is saved yet.
     */
    private function loadTotals(): void
    {
        $this->workingDays = null;
        $this->presentDays = [];
        $this->attendanceMarks = [];

        if (! $this->resolveExam()) {
            return;
        }

        $savedMarks = StudentAttendanceMark::where('exam_id', $this->examId)->whereNull('subject_id')->pluck('marks', 'student_id');

        $summaries = StudentAttendanceSummary::where('exam_id', $this->examId)->get()->keyBy('student_id');
        $deviceTotals = $this->getDeviceTotals();

        $this->workingDays = $summaries->first()?->working_days ?? ($deviceTotals['working_days'] ?: null);

        foreach ($this->getStudents() as $student) {
            $this->presentDays[$student->id] = $summaries->get($student->id)?->present_days
                ?? $deviceTotals['present_days']->get($student->id, 0);

            $marks = $savedMarks->get($student->id);
            $this->attendanceMarks[$student->id] = $marks === null ? null : (float) $marks + 0;
        }
    }
}
