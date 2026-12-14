<?php

use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildStudentMarksDetail;
use App\Actions\CalculateExamRankings;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\StudentAttendanceMark;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function removedSubjectTestSubject(Classes $class, string $name, ?Subject $parent = null): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true, 'parent_subject_id' => $parent?->id]);
    $subject->classes()->attach($class->id, ['group_id' => null, 'subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function removedSubjectTestConfig(Exam $exam, Subject $subject, float $totalMarks = 100): ExamSubjectConfig
{
    return ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => $totalMarks,
        'total_marks' => $totalMarks,
        'pass_mark' => 0,
    ]);
}

function removedSubjectTestResult(Exam $exam, Subject $subject, StudentProfile $student, float $marks): void
{
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'class_id' => $exam->class_id, 'student_id' => $student->id, 'written_marks' => $marks]);
}

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Four', 'order' => 4, 'is_active' => true]);
    $this->bangla = removedSubjectTestSubject($this->class, 'Bangla');
    $this->attendance = removedSubjectTestSubject($this->class, 'Attendance');

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Second Terminal', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
    ]);

    $this->student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 16,
        'current_class_id' => $this->class->id,
        'session_year' => $this->exam->session_year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);

    removedSubjectTestConfig($this->exam, $this->bangla);
    $this->attendanceConfig = removedSubjectTestConfig($this->exam, $this->attendance, 15);
    removedSubjectTestResult($this->exam, $this->bangla, $this->student, 70);
    // 2.86 of 15 = 19%: an F, failing the student while the subject is in the exam
    removedSubjectTestResult($this->exam, $this->attendance, $this->student, 2.86);
});

it('leaves a subject removed from the exam out of the result, keeping its marks', function () {
    app(CalculateExamRankings::class)->execute($this->exam);

    expect(app(CalculateExamRankings::class)->summarizeStudents($this->exam)[0]['is_overall_fail'])->toBeTrue();

    $this->attendanceConfig->delete();
    app(CalculateExamRankings::class)->execute($this->exam);

    $ranking = StudentMeritRanking::where('student_id', $this->student->id)->sole();
    $summary = app(CalculateExamRankings::class)->summarizeStudents($this->exam)[0];

    expect($summary['is_overall_fail'])->toBeFalse()
        ->and($ranking->total_marks)->toBe(70.0)
        ->and($ranking->gpa)->toBeGreaterThan(0.0)
        ->and(app(BuildStudentMarksDetail::class)->handle($ranking)['rows']->pluck('subject_name')->all())->toBe(['Bangla'])
        ->and(app(BuildExamTabulationSheetDetail::class)->handle($this->exam->fresh())['rows'][0]['marks']->keys()->all())->toBe([$this->bangla->id])
        ->and(StudentResult::where('subject_id', $this->attendance->id)->count())->toBe(1);
});

it('counts the subject again once it is restored', function () {
    $this->attendanceConfig->delete();
    $this->attendanceConfig->restore();

    app(CalculateExamRankings::class)->execute($this->exam);

    expect(StudentMeritRanking::where('student_id', $this->student->id)->value('total_marks'))->toBe(72.86);
});

it('deletes the students\' marks, routine day and hand-written attendance marks with a subject removed for good', function () {
    ExamSchedule::create(['exam_id' => $this->exam->id, 'subject_id' => $this->attendance->id, 'exam_date' => now()->toDateString()]);
    StudentAttendanceMark::factory()->create(['exam_id' => $this->exam->id, 'student_id' => $this->student->id, 'subject_id' => $this->attendance->id, 'marks' => 3]);

    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->attendanceConfig->delete();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->filterTable('trashed', true)
        ->selectTableRecords([$this->attendanceConfig->id])
        ->callAction(TestAction::make(ForceDeleteBulkAction::class)->table()->bulk());

    expect(ExamSubjectConfig::withTrashed()->where('subject_id', $this->attendance->id)->exists())->toBeFalse()
        ->and(StudentResult::where('subject_id', $this->attendance->id)->exists())->toBeFalse()
        ->and(ExamSchedule::where('subject_id', $this->attendance->id)->exists())->toBeFalse()
        ->and(StudentAttendanceMark::where('subject_id', $this->attendance->id)->exists())->toBeFalse()
        ->and(StudentResult::where('subject_id', $this->bangla->id)->count())->toBe(1);
});

it('keeps a main subject\'s hand-written attendance marks while another of its papers stays in the exam', function () {
    $physics = removedSubjectTestSubject($this->class, 'Physics');
    $firstPaper = removedSubjectTestSubject($this->class, 'Physics 1st Paper', $physics);
    $secondPaper = removedSubjectTestSubject($this->class, 'Physics 2nd Paper', $physics);
    $firstConfig = removedSubjectTestConfig($this->exam, $firstPaper);
    removedSubjectTestConfig($this->exam, $secondPaper);
    StudentAttendanceMark::factory()->create(['exam_id' => $this->exam->id, 'student_id' => $this->student->id, 'subject_id' => $physics->id, 'marks' => 8]);

    $firstConfig->forceDelete();

    expect(StudentAttendanceMark::where('subject_id', $physics->id)->exists())->toBeTrue();
});
