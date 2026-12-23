<?php

namespace App\Filament\Student\Resources\ExamResults\Pages;

use App\Actions\BuildStudentMarksDetail;
use App\Filament\Student\Resources\ExamResults\ExamResultResource;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\StudentMeritRanking;
use App\Support\StudentResultAccess;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

class ViewExamResult extends Page
{
    protected static string $resource = ExamResultResource::class;

    protected string $view = 'filament.student.pages.view-exam-result';

    public Exam $record;

    public function mount(Exam $record): void
    {
        abort_unless(StudentResultAccess::canViewExam(ExamResultResource::getStudentProfile(), $record), 404);

        $this->record = $record->load(['examType', 'class']);
    }

    public function getBreadcrumbs(): array
    {
        return [
            ExamResultResource::getUrl() => 'Exam Results',
            '#' => $this->record->examType?->name.' - '.$this->record->session_label,
        ];
    }

    public function getTitle(): string
    {
        return ($this->record->examType?->name ?? 'Exam').' - '.$this->record->session_label;
    }

    public function getRankings(): Collection
    {
        return StudentMeritRanking::where('exam_id', $this->record->id)
            ->with(['student.user', 'section'])
            ->orderByRaw('class_rank is null')
            ->orderBy('class_rank')
            ->get();
    }

    public function getMyStudentId(): ?int
    {
        $student = ExamResultResource::getStudentProfile();

        return $student?->id;
    }

    public function getMyMarksDetail(int $rankingId): View
    {
        $ranking = StudentMeritRanking::findOrFail($rankingId);

        abort_unless((int) $ranking->student_id === (int) $this->getMyStudentId(), 403);

        ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)->handle($ranking);

        return view('filament.shared.student-marks-detail', compact('rows', 'summary'));
    }

    /**
     * The school lets students download marksheets and this is a current
     * class exam, but the student's marksheet is not generated (or is
     * outdated) yet.
     */
    private function isMarksheetPending(): bool
    {
        $student = ExamResultResource::getStudentProfile();

        return $student !== null
            && Marksheet::studentsCanDownload()
            && StudentResultAccess::isCurrentClassExam($student, $this->record)
            && StudentResultAccess::downloadableMarksheet($student, $this->record) === null;
    }

    protected function getHeaderActions(): array
    {
        return [
            ExamResultResource::downloadMarksheetAction()
                ->record($this->record),

            Action::make('marksheetNotReady')
                ->label('Marksheet not ready yet')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->disabled()
                ->tooltip('Your marksheet will be available here once the school prepares it.')
                ->visible(fn (): bool => $this->isMarksheetPending()),

            Action::make('back')
                ->label('Back to Results')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(ExamResultResource::getUrl()),
        ];
    }
}
