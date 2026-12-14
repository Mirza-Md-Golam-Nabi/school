<?php

use App\Actions\BuildExamResultReport;
use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildStudentMarksDetail;
use App\Actions\CalculateExamRankings;
use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceMarksPlacement;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\ResultComponentSource;
use App\Enums\ResultRounding;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\ResultRules\Pages\CreateResultRule;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\StudentAttendanceMark;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * A result rule whose attendance part adds its marks only to the grand
 * total: Second Terminal 100% + Attendance out of 15.
 */
const GRAND_TOTAL_TEST_SESSION = 2027;

function grandTotalTestSubject(Classes $class, string $name): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function grandTotalTestStudent(Classes $class, int $roll): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'session_year' => GRAND_TOTAL_TEST_SESSION,
        'gender' => 'male',
        'status' => 'active',
    ]);
}

function grandTotalTestMarks(Exam $exam, Subject $subject, StudentProfile $student, float $marks): void
{
    ExamSubjectConfig::firstOrCreate(
        ['exam_id' => $exam->id, 'subject_id' => $subject->id],
        ['written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33],
    );

    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        'written_marks' => $marks,
        'is_absent' => false,
    ]);
}

/**
 * @param  list<AttendanceStatus>  $statuses  one per January day
 */
function grandTotalTestAttendance(StudentProfile $student, Classes $class, array $statuses): void
{
    foreach ($statuses as $index => $status) {
        Attendance::create([
            'attendable_type' => StudentProfile::class,
            'attendable_id' => $student->id,
            'class_id' => $class->id,
            'date' => sprintf('%d-01-%02d', GRAND_TOTAL_TEST_SESSION, $index + 1),
            'status' => $status,
            'source' => AttendanceSource::Manual,
        ]);
    }
}

/**
 * @return list<AttendanceStatus>
 */
function grandTotalTestDays(int $present, int $total): array
{
    return [
        ...array_fill(0, $present, AttendanceStatus::Present),
        ...array_fill(0, $total - $present, AttendanceStatus::Absent),
    ];
}

/**
 * @param  array<string, mixed>  $attendance
 */
function grandTotalTestRule(Classes $class, ExamType $examType, array $attendance = []): ResultRule
{
    $rule = ResultRule::factory()->create(['name' => 'Second Terminal rule', 'target_exam_type_id' => $examType->id, 'full_marks' => 100, 'rounding' => ResultRounding::Decimal]);
    $rule->classes()->attach($class);

    $rule->components()->create(['exam_type_id' => $examType->id, 'weight_percent' => 100, 'sort_order' => 0]);
    $rule->components()->create([
        'source' => ResultComponentSource::Attendance,
        'weight_percent' => 0,
        'attendance_placement' => AttendanceMarksPlacement::GrandTotal,
        'max_marks' => 15,
        'attendance_method' => AttendanceMarksMethod::Proportional,
        'sort_order' => 1,
        ...$attendance,
    ]);

    return $rule;
}

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Four', 'order' => 4, 'is_active' => true]);
    $this->examType = ExamType::create(['name' => 'Second Terminal', 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $this->examType->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);
    $this->bangla = grandTotalTestSubject($this->class, 'Bangla');
    $this->math = grandTotalTestSubject($this->class, 'Mathematics');
    $this->student = grandTotalTestStudent($this->class, 1);

    $this->exam = Exam::create([
        'exam_type_id' => $this->examType->id,
        'class_id' => $this->class->id,
        'session_year' => GRAND_TOTAL_TEST_SESSION,
        'start_date' => GRAND_TOTAL_TEST_SESSION.'-06-01',
        'end_date' => GRAND_TOTAL_TEST_SESSION.'-06-10',
        'is_published' => false,
    ]);

    grandTotalTestMarks($this->exam, $this->bangla, $this->student, 80);
    grandTotalTestMarks($this->exam, $this->math, $this->student, 70);
});

it('adds the attendance marks once to the grand total, never to a subject or the GPA', function () {
    grandTotalTestRule($this->class, $this->examType);
    // 4 of 20 days = 20% → 3 of 15, a fail grade had it been a subject
    grandTotalTestAttendance($this->student, $this->class, grandTotalTestDays(4, 20));

    app(CalculateExamRankings::class)->execute($this->exam);

    $ranking = StudentMeritRanking::where('student_id', $this->student->id)->sole();
    $bangla = StudentResult::where('student_id', $this->student->id)->where('subject_id', $this->bangla->id)->sole();
    $withoutAttendance = app(CalculateExamRankings::class)->summarizeStudents($this->exam)[0];

    expect($ranking->total_marks)->toBe(153.0)
        ->and($ranking->attendance_marks)->toBe(3.0)
        ->and($ranking->attendance_full_marks)->toBe(15.0)
        ->and($ranking->gpa)->toBeGreaterThan(0.0)
        ->and($ranking->class_rank)->toBe(1)
        ->and($withoutAttendance['is_overall_fail'])->toBeFalse()
        ->and($bangla->final_marks)->toBe(80.0)
        ->and(collect($bangla->result_breakdown)->pluck('name')->all())->toBe(['Second Terminal']);
});

it('breaks a GPA tie with the attendance marks', function () {
    grandTotalTestRule($this->class, $this->examType);
    $other = grandTotalTestStudent($this->class, 2);
    grandTotalTestMarks($this->exam, $this->bangla, $other, 80);
    grandTotalTestMarks($this->exam, $this->math, $other, 70);
    grandTotalTestAttendance($this->student, $this->class, grandTotalTestDays(10, 20));
    grandTotalTestAttendance($other, $this->class, grandTotalTestDays(20, 20));

    app(CalculateExamRankings::class)->execute($this->exam);

    expect(StudentMeritRanking::where('student_id', $other->id)->value('class_rank'))->toBe(1)
        ->and(StudentMeritRanking::where('student_id', $this->student->id)->value('class_rank'))->toBe(2);
});

it('fails the student overall, without a failed subject, below the attendance pass marks where it must be passed', function () {
    grandTotalTestRule($this->class, $this->examType, ['must_pass' => true, 'pass_marks' => 5]);
    grandTotalTestAttendance($this->student, $this->class, grandTotalTestDays(4, 20));

    app(CalculateExamRankings::class)->execute($this->exam);

    $summary = app(CalculateExamRankings::class)->summarizeStudents($this->exam)[0];

    expect($summary['is_overall_fail'])->toBeTrue()
        ->and($summary['is_attendance_fail'])->toBeTrue()
        ->and($summary['failed_subject_count'])->toBe(0)
        ->and($summary['gpa'])->toBe(0.0);

    ResultRule::query()->update(['show_on_result_report' => true]);

    $report = app(BuildExamResultReport::class)->handle($this->exam->fresh());

    expect(collect($report['failRows'])->firstWhere('label', BuildExamResultReport::ATTENDANCE_ONLY_FAIL_LABEL)['total'])->toBe(1)
        ->and($report['failedLists'][0]['label'])->toBe(BuildExamResultReport::ATTENDANCE_ONLY_FAIL_LABEL)
        ->and($report['partRows'][0]['total'])->toBe(1);
});

it('never fails a student on attendance that need not be passed', function () {
    grandTotalTestRule($this->class, $this->examType);

    app(CalculateExamRankings::class)->execute($this->exam);

    expect(app(CalculateExamRankings::class)->summarizeStudents($this->exam)[0]['is_overall_fail'])->toBeFalse()
        ->and(StudentMeritRanking::where('student_id', $this->student->id)->value('attendance_marks'))->toBe(0.0);
});

it('takes the one number written by hand, up to the maximum marks', function () {
    grandTotalTestRule($this->class, $this->examType, ['attendance_input' => AttendanceMarksInput::ManualForAll]);
    $other = grandTotalTestStudent($this->class, 2);
    grandTotalTestMarks($this->exam, $this->bangla, $other, 50);
    grandTotalTestMarks($this->exam, $this->math, $other, 50);

    StudentAttendanceMark::factory()->create(['exam_id' => $this->exam->id, 'student_id' => $this->student->id, 'subject_id' => null, 'marks' => 12]);
    StudentAttendanceMark::factory()->create(['exam_id' => $this->exam->id, 'student_id' => $other->id, 'subject_id' => null, 'marks' => 40]);

    app(CalculateExamRankings::class)->execute($this->exam);

    expect(StudentMeritRanking::where('student_id', $this->student->id)->value('total_marks'))->toBe(162.0)
        ->and(StudentMeritRanking::where('student_id', $other->id)->value('attendance_marks'))->toBe(15.0);
});

it('shows the attendance marks on the marksheet summary and its own tabulation sheet column', function () {
    grandTotalTestRule($this->class, $this->examType);
    grandTotalTestAttendance($this->student, $this->class, grandTotalTestDays(4, 20));

    app(CalculateExamRankings::class)->execute($this->exam);

    $ranking = StudentMeritRanking::where('student_id', $this->student->id)->sole();
    $summary = app(BuildStudentMarksDetail::class)->handle($ranking)['summary'];
    $sheet = app(BuildExamTabulationSheetDetail::class)->handle($this->exam->fresh());

    expect($summary['attendance_marks'])->toBe(3.0)
        ->and($summary['attendance_full_marks'])->toBe(15.0)
        ->and($summary['obtained_marks'])->toBe(153.0)
        ->and($summary['obtained_full_marks'])->toBe(215.0)
        ->and($sheet['attendanceFullMarks'])->toBe(15.0)
        ->and($sheet['rows'][0]['attendance_marks'])->toBe(3.0);
});

describe('the result rule form', function () {
    beforeEach(function () {
        Filament::setCurrentPanel('admin');
        $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
        $this->undoRepeaterFake = Repeater::fake();
    });

    afterEach(function () {
        ($this->undoRepeaterFake)();
    });

    /**
     * @param  array<string, mixed>  $attendance
     * @return array<string, mixed>
     */
    function grandTotalTestFormData(object $test, array $attendance): array
    {
        return [
            'name' => 'Second Terminal with attendance',
            'classes' => [$test->class->id],
            'target_exam_type_id' => $test->examType->id,
            'full_marks' => 100,
            'rounding' => ResultRounding::Decimal->value,
            'components' => [
                ['source' => 'exam', 'exam_type_id' => $test->examType->id, 'weight_percent' => 100],
                ['source' => 'attendance', 'attendance_placement' => 'grand_total', 'attendance_method' => 'proportional', ...$attendance],
            ],
        ];
    }

    it('saves an attendance part on the grand total with its maximum marks and no share', function () {
        Livewire::test(CreateResultRule::class)
            ->fillForm(grandTotalTestFormData($this, ['max_marks' => 15, 'weight_percent' => 10, 'attendance_input' => 'manual_all']))
            ->call('create')
            ->assertHasNoFormErrors();

        $rule = ResultRule::with('components')->sole();
        $attendance = $rule->components->last();
        $snapshot = $rule->snapshot()['components'][1];

        expect($attendance->addsToGrandTotal())->toBeTrue()
            ->and($attendance->weight_percent)->toBe(0.0)
            ->and($attendance->max_marks)->toBe(15.0)
            ->and($attendance->attendance_input)->toBe(AttendanceMarksInput::ManualForAll)
            ->and($snapshot['attendance_placement'])->toBe('grand_total')
            ->and($snapshot['max_marks'])->toBe(15.0)
            ->and($rule->componentsSummary())->toBe('Second Terminal 100% + Attendance +15 marks to the grand total');
    });

    it('refuses an attendance part on the grand total without maximum marks', function () {
        Livewire::test(CreateResultRule::class)
            ->fillForm(grandTotalTestFormData($this, ['max_marks' => null]))
            ->call('create')
            ->assertHasFormErrors();

        expect(ResultRule::count())->toBe(0);
    });

    it('keeps the share for an attendance part inside every subject', function () {
        Livewire::test(CreateResultRule::class)
            ->fillForm([
                ...grandTotalTestFormData($this, []),
                'components' => [
                    ['source' => 'exam', 'exam_type_id' => $this->examType->id, 'weight_percent' => 90],
                    ['source' => 'attendance', 'attendance_placement' => 'each_subject', 'weight_percent' => 10, 'max_marks' => 15, 'attendance_method' => 'proportional'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $attendance = ResultRule::with('components')->sole()->components->last();

        expect($attendance->addsToGrandTotal())->toBeFalse()
            ->and($attendance->weight_percent)->toBe(10.0)
            ->and($attendance->max_marks)->toBeNull();
    });
});

it('never rounds the attendance marks on the grand total, whatever the rule\'s rounding', function () {
    grandTotalTestRule($this->class, $this->examType)->update(['rounding' => ResultRounding::Nearest]);
    // 19 of 20 days = 95% of 15 = 14.25
    grandTotalTestAttendance($this->student, $this->class, grandTotalTestDays(19, 20));

    app(CalculateExamRankings::class)->execute($this->exam);

    $ranking = StudentMeritRanking::where('student_id', $this->student->id)->sole();
    ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)->handle($ranking);

    expect($ranking->attendance_marks)->toBe(14.25)
        ->and($ranking->total_marks)->toBe(164.25)
        ->and(view('filament.shared.student-marks-detail', compact('rows', 'summary'))->render())->toContain('14.25 / 15');
});
