<?php

namespace App\Filament\Teacher\Widgets;

use App\Actions\CalculateMarksEntryProgressAction;
use App\Models\Exam;
use App\Models\TeacherSubject;
use App\Support\BengaliNumber;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class TeacherMarksPendingWidget extends Widget
{
    protected string $view = 'filament.teacher.widgets.marks-pending';

    protected static ?int $sort = 8;

    protected int|string|array $columnSpan = [
        'default' => 1,
    ];

    protected static bool $isLazy = false;

    /**
     * Any teaching assignment, not just this session's: a teacher of last
     * session's class still owes marks for its exam that ran into this one.
     */
    public static function canView(): bool
    {
        return TeacherSubject::where('teacher_id', Auth::user()?->teacherProfile?->id)->exists();
    }

    /**
     * A subject stays pending until every student the teacher teaches in it
     * (in their own sections, or the whole class) has a mark or an absence -
     * not just once the first few are entered.
     *
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        // Every session's assignments: each exam is matched against the
        // assignments of its own session below.
        $assignments = TeacherSubject::where('teacher_id', Auth::user()->teacherProfile->id)
            ->with(['teacher.user', 'section'])
            ->get();

        $exams = Exam::whereIn('class_id', $assignments->pluck('class_id')->unique())
            ->inCurrentSessionOrCarriedOver()
            ->with(['examType', 'class'])
            ->get();

        $progressAction = app(CalculateMarksEntryProgressAction::class);

        $pending = [];

        foreach ($exams as $exam) {
            $examAssignments = $assignments
                ->where('class_id', $exam->class_id)
                ->where('session_year', $exam->session_year)
                ->groupBy(fn (TeacherSubject $assignment): int => (int) $assignment->subject_id);

            if ($examAssignments->isEmpty()) {
                continue;
            }

            foreach ($progressAction->handle($exam, $examAssignments->keys()->all()) as $subjectId => $subjectProgress) {
                $ownProgress = $progressAction->byTeacher($subjectProgress, $examAssignments->get($subjectId))->first();

                if ($ownProgress === null || $ownProgress['pending'] === 0) {
                    continue;
                }

                $pending[] = [
                    'label' => ($exam->examType?->name ?? __('Exam')).' - '.$subjectProgress['config']->subjectDisplayName(),
                    'sublabel' => collect([
                        $exam->class?->name,
                        __(':pending of :total students left', [
                            'pending' => BengaliNumber::localize((string) $ownProgress['pending']),
                            'total' => BengaliNumber::localize((string) $ownProgress['eligible']),
                        ]),
                    ])->filter()->implode(' · '),
                    'url' => route('filament.teacher.pages.enter-student-marks').'?'.http_build_query([
                        'examId' => $exam->id,
                        'subjectId' => $subjectId,
                        'classId' => $exam->class_id,
                    ]),
                ];
            }
        }

        return ['pending' => $pending];
    }
}
