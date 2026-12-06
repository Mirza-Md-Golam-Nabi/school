<?php

use App\Actions\CalculateWeightedResults;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\ResultComponentSource;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\SchoolSettings;
use App\Filament\Resources\ResultRules\Pages\CreateResultRule;
use App\Filament\Resources\ResultRules\Pages\EditResultRule;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\SchoolSetting;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use App\Support\CommonAttendanceSteps;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const COMMON_STEPS_SESSION = 2027;

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Class 11', 'order' => 11, 'is_active' => true]);

    $this->subject = Subject::create(['name' => 'Physics', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $this->subject->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);

    $this->student = StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => 1,
        'current_class_id' => $this->class->id,
        'session_year' => COMMON_STEPS_SESSION,
        'gender' => 'male',
        'status' => 'active',
    ]);

    $this->tutorial = commonStepsExamType('Tutorial');
    $this->halfYearly = commonStepsExamType('Half Yearly');

    $this->exam = Exam::create([
        'exam_type_id' => $this->halfYearly->id,
        'class_id' => $this->class->id,
        'session_year' => COMMON_STEPS_SESSION,
        'start_date' => COMMON_STEPS_SESSION.'-06-01',
        'end_date' => COMMON_STEPS_SESSION.'-06-02',
        'is_published' => false,
    ]);

    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    StudentResult::create([
        'exam_id' => $this->exam->id,
        'subject_id' => $this->subject->id,
        'class_id' => $this->class->id,
        'student_id' => $this->student->id,
        'written_marks' => 100,
        'is_absent' => false,
    ]);
});

function commonStepsExamType(string $name): ExamType
{
    $examType = ExamType::create(['name' => $name, 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $examType->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);

    return $examType;
}

/**
 * Half Yearly (100 - attendance)% + Attendance, out of 100.
 *
 * @param  array<string, mixed>  $attendance
 */
function commonStepsRule(object $test, float $attendanceShare = 10, array $attendance = []): ResultRule
{
    $rule = ResultRule::factory()->create(['name' => 'Half Yearly rule', 'target_exam_type_id' => $test->halfYearly->id, 'full_marks' => 100]);
    $rule->classes()->attach($test->class);

    $rule->components()->create(['exam_type_id' => $test->halfYearly->id, 'weight_percent' => 100 - $attendanceShare, 'sort_order' => 0]);
    $rule->components()->create([
        'source' => ResultComponentSource::Attendance,
        'weight_percent' => $attendanceShare,
        'attendance_method' => AttendanceMarksMethod::Slab,
        'use_common_attendance_steps' => true,
        'sort_order' => 1,
        ...$attendance,
    ]);

    return $rule;
}

/**
 * $present days present out of 20 January days.
 */
function commonStepsAttendance(object $test, int $present): void
{
    foreach (range(1, 20) as $day) {
        Attendance::create([
            'attendable_type' => StudentProfile::class,
            'attendable_id' => $test->student->id,
            'class_id' => $test->class->id,
            'date' => sprintf('%d-01-%02d', COMMON_STEPS_SESSION, $day),
            'status' => $day <= $present ? AttendanceStatus::Present : AttendanceStatus::Absent,
            'source' => AttendanceSource::Manual,
        ]);
    }
}

/**
 * @return array<string, mixed>
 */
function commonStepsAttendancePart(object $test): array
{
    app(CalculateWeightedResults::class)->execute($test->exam->refresh());

    $result = StudentResult::where('exam_id', $test->exam->id)->where('student_id', $test->student->id)->sole();

    return collect($result->result_breakdown)->firstWhere('source', ResultComponentSource::Attendance->value);
}

function commonStepsSetSteps(array $steps, float $outOf = 10, float $passMarks = 4): void
{
    SchoolSetting::set(CommonAttendanceSteps::STEPS_SETTING, json_encode($steps));
    SchoolSetting::set(CommonAttendanceSteps::OUT_OF_SETTING, (string) $outOf);
    SchoolSetting::set(CommonAttendanceSteps::PASS_MARKS_SETTING, (string) $passMarks);
}

/**
 * @return array<string, mixed>
 */
function commonStepsFormData(object $test, float $attendanceShare): array
{
    return [
        'name' => 'College Half Yearly',
        'classes' => [$test->class->id],
        'target_exam_type_id' => $test->halfYearly->id,
        'full_marks' => 100,
        'components' => [
            ['source' => 'exam', 'exam_type_id' => $test->halfYearly->id, 'weight_percent' => 100 - $attendanceShare],
            [
                'source' => 'attendance',
                'weight_percent' => $attendanceShare,
                'must_pass' => true,
                'pass_marks' => 7,
                'attendance_method' => 'slab',
                'use_common_attendance_steps' => true,
                'attendance_slabs' => [['min_percent' => 50, 'marks' => 1]],
            ],
        ],
    ];
}

function commonStepsActAsAdmin(): void
{
    Filament::setCurrentPanel('admin');
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
}

it('gives attendance marks from the School Settings steps, 90% = 10 down to 40% = 4 by default', function (int $presentDays, float $expectedMarks) {
    commonStepsRule($this);
    commonStepsAttendance($this, $presentDays);

    expect((float) commonStepsAttendancePart($this)['marks'])->toBe($expectedMarks);
})->with([
    '95% present' => [19, 10.0],
    '85% present' => [17, 9.0],
    '70% present' => [14, 8.0],
    '45% present' => [9, 5.0],
    '35% present' => [7, 0.0],
]);

it('follows the steps as changed in School Settings until the result is published', function () {
    commonStepsRule($this);
    commonStepsAttendance($this, 19);

    commonStepsSetSteps([['min_percent' => 90, 'marks' => 7]]);

    expect((float) commonStepsAttendancePart($this)['marks'])->toBe(7.0);

    $this->exam->update(['is_published' => true]);
    commonStepsSetSteps([['min_percent' => 90, 'marks' => 3]]);

    expect((float) commonStepsAttendancePart($this)['marks'])->toBe(7.0)
        ->and($this->exam->refresh()->result_rule_snapshot['components'][1]['attendance_slabs'])->toBe([['min_percent' => 90, 'marks' => 7]])
        ->and($this->exam->result_rule_snapshot['components'][1]['uses_common_attendance_steps'])->toBeTrue();
});

it('scales the steps and the pass marks when attendance is worth other marks than the table', function () {
    commonStepsRule($this, attendanceShare: 5, attendance: ['must_pass' => true]);
    commonStepsAttendance($this, 17);

    // 85% = 9 of 10 → 4.5 of 5; pass marks 4 of 10 → 2 of 5.
    expect((float) commonStepsAttendancePart($this)['marks'])->toBe(4.5)
        ->and($this->exam->refresh()->result_rule_snapshot['components'][1]['pass_marks'])->toEqual(2);
});

it('fails every subject below the common pass marks when attendance must be passed', function () {
    commonStepsRule($this, attendance: ['must_pass' => true]);
    commonStepsAttendance($this, 7);

    $part = commonStepsAttendancePart($this);
    $result = StudentResult::where('exam_id', $this->exam->id)->sole();

    expect((float) $part['marks'])->toBe(0.0)
        ->and($part['passed'])->toBeFalse()
        ->and($result->failsARequiredComponent())->toBeTrue();
});

it('keeps a rule\'s own steps and pass marks when the common steps are off', function () {
    commonStepsRule($this, attendance: [
        'use_common_attendance_steps' => false,
        'attendance_slabs' => [['min_percent' => 90, 'marks' => 6]],
        'must_pass' => true,
        'pass_marks' => 5,
    ]);
    commonStepsAttendance($this, 19);

    expect((float) commonStepsAttendancePart($this)['marks'])->toBe(6.0)
        ->and($this->exam->refresh()->result_rule_snapshot['components'][1]['pass_marks'])->toEqual(5);
});

describe('result rule form', function () {
    beforeEach(function () {
        commonStepsActAsAdmin();
        $this->undoRepeaterFake = Repeater::fake();
    });

    afterEach(function () {
        ($this->undoRepeaterFake)();
    });

    it('saves an attendance part on the common steps without a table or pass marks of its own', function () {
        Livewire::test(CreateResultRule::class)
            ->fillForm(commonStepsFormData($this, 10))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotNotified(__('Check the attendance marks'));

        $attendance = ResultRule::with('components')->sole()->components->last();

        expect($attendance->use_common_attendance_steps)->toBeTrue()
            ->and($attendance->usesCommonAttendanceSteps())->toBeTrue()
            ->and($attendance->attendance_slabs)->toBeNull()
            ->and($attendance->pass_marks)->toBeNull();
    });

    it('warns the admin to change the share when attendance is not the marks the steps are written for, and saves anyway', function () {
        Livewire::test(CreateResultRule::class)
            ->fillForm(commonStepsFormData($this, 5))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(__('Check the attendance marks'));

        expect(ResultRule::sole()->commonAttendancePartMarks())->toBe(5.0);
    });

    it('warns again on edit while the share still does not fit', function () {
        $rule = commonStepsRule($this, attendanceShare: 5);

        Livewire::test(EditResultRule::class, ['record' => $rule->getRouteKey()])
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('Check the attendance marks'));
    });
});

describe('school settings', function () {
    beforeEach(function () {
        commonStepsActAsAdmin();
    });

    it('saves the steps highest first with their marks and pass marks', function () {
        Livewire::test(SchoolSettings::class)
            ->assertSchemaStateSet([
                CommonAttendanceSteps::OUT_OF_SETTING => 10,
                CommonAttendanceSteps::PASS_MARKS_SETTING => 4,
            ])
            ->fillForm([
                'school_name' => 'Test School',
                CommonAttendanceSteps::OUT_OF_SETTING => 20,
                CommonAttendanceSteps::PASS_MARKS_SETTING => 8,
                CommonAttendanceSteps::STEPS_SETTING => [
                    ['min_percent' => 50, 'marks' => 10],
                    ['min_percent' => 90, 'marks' => 20],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Settings saved.');

        expect(CommonAttendanceSteps::steps())->toBe([
            ['min_percent' => 90.0, 'marks' => 20.0],
            ['min_percent' => 50.0, 'marks' => 10.0],
        ])
            ->and(CommonAttendanceSteps::outOf())->toBe(20.0)
            ->and(CommonAttendanceSteps::passMarks())->toBe(8.0);
    });

    it('refuses step marks above the marks the table is written for', function () {
        Livewire::test(SchoolSettings::class)
            ->fillForm([
                'school_name' => 'Test School',
                CommonAttendanceSteps::OUT_OF_SETTING => 10,
                CommonAttendanceSteps::STEPS_SETTING => [['min_percent' => 90, 'marks' => 12]],
            ])
            ->call('save')
            ->assertHasFormErrors([CommonAttendanceSteps::STEPS_SETTING.'.0.marks' => 'max']);
    });

    it('names the rules whose attendance no longer fits the table after a save', function () {
        commonStepsRule($this, attendanceShare: 10);

        Livewire::test(SchoolSettings::class)
            ->fillForm([
                'school_name' => 'Test School',
                CommonAttendanceSteps::OUT_OF_SETTING => 20,
                CommonAttendanceSteps::PASS_MARKS_SETTING => 8,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('উপস্থিতির নম্বর মিলছে না');

        expect(CommonAttendanceSteps::rulesNotFitting()->all())->toBe([['name' => 'Half Yearly rule', 'marks' => 10.0]]);
    });
});
