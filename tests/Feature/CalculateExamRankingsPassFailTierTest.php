<?php

use App\Actions\CalculateExamRankings;
use App\Enums\Gender;
use App\Enums\MeritRankOrder;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\InstituteSettings\ResultSettings;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\SchoolSetting;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeRankTierTestClass(): Classes
{
    return Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);
}

function makeRankTierTestSubject(Classes $class, string $name): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function makeRankTierTestStudent(Classes $class): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => random_int(1, 999),
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeRankTierTestExam(Classes $class): Exam
{
    $examType = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);

    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => true,
    ]);
}

/**
 * Three passing students: a 4.5 GPA with the highest total (178), and two
 * 5.0 GPAs with 170 and 160.
 *
 * @return array{highTotal: StudentProfile, topGpaHigherTotal: StudentProfile, topGpaLowerTotal: StudentProfile}
 */
function seedRankOrderTestStudents(Classes $class, Exam $exam): array
{
    $subjectOne = makeRankTierTestSubject($class, 'Bangla');
    $subjectTwo = makeRankTierTestSubject($class, 'English');

    foreach ([$subjectOne, $subjectTwo] as $subject) {
        ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    }

    $students = [];

    foreach (['highTotal' => [99, 79], 'topGpaHigherTotal' => [85, 85], 'topGpaLowerTotal' => [80, 80]] as $key => [$first, $second]) {
        $students[$key] = makeRankTierTestStudent($class);
        StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $students[$key]->id, 'written_marks' => $first]);
        StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $students[$key]->id, 'written_marks' => $second]);
    }

    return $students;
}

/**
 * @param  array<string, StudentProfile>  $students
 * @return array<string, ?int>
 */
function rankOrderTestRanks(Exam $exam, array $students): array
{
    return array_map(
        fn (StudentProfile $student): ?int => StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $student->id)->value('class_rank'),
        $students,
    );
}

it('ranks by total marks first when the institute chooses it, with GPA breaking ties', function () {
    SchoolSetting::set(MeritRankOrder::SETTING, MeritRankOrder::TotalMarksFirst->value);

    $class = makeRankTierTestClass();
    $exam = makeRankTierTestExam($class);
    $students = seedRankOrderTestStudents($class, $exam);

    app(CalculateExamRankings::class)->execute($exam);

    expect(rankOrderTestRanks($exam, $students))->toBe([
        'highTotal' => 1,
        'topGpaHigherTotal' => 2,
        'topGpaLowerTotal' => 3,
    ]);
});

it('lets a class override the institute merit position order', function () {
    SchoolSetting::set(MeritRankOrder::SETTING, MeritRankOrder::TotalMarksFirst->value);

    $class = makeRankTierTestClass();
    $class->update(['merit_rank_order' => MeritRankOrder::GpaFirst]);
    $exam = makeRankTierTestExam($class);
    $students = seedRankOrderTestStudents($class, $exam);

    app(CalculateExamRankings::class)->execute($exam);

    expect(rankOrderTestRanks($exam, $students))->toBe([
        'highTotal' => 3,
        'topGpaHigherTotal' => 1,
        'topGpaLowerTotal' => 2,
    ]);
});

it('keeps failing students below passing ones when ranking by total marks first', function () {
    $class = makeRankTierTestClass();
    $class->update(['merit_rank_order' => MeritRankOrder::TotalMarksFirst]);
    $exam = makeRankTierTestExam($class);

    $subjectOne = makeRankTierTestSubject($class, 'Bangla');
    $subjectTwo = makeRankTierTestSubject($class, 'English');

    foreach ([$subjectOne, $subjectTwo] as $subject) {
        ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    }

    // 100 total marks but fails English; the passer has only 80.
    $failer = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $failer->id, 'written_marks' => 90]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $failer->id, 'written_marks' => 10]);

    $passer = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $passer->id, 'written_marks' => 40]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $passer->id, 'written_marks' => 40]);

    app(CalculateExamRankings::class)->execute($exam);

    expect(rankOrderTestRanks($exam, ['passer' => $passer, 'failer' => $failer]))
        ->toBe(['passer' => 1, 'failer' => 2]);
});

it('falls back from the class to the institute and then to GPA first', function () {
    $class = makeRankTierTestClass();

    expect(MeritRankOrder::forClass($class))->toBe(MeritRankOrder::GpaFirst);

    SchoolSetting::set(MeritRankOrder::SETTING, MeritRankOrder::TotalMarksFirst->value);
    expect(MeritRankOrder::forClass($class))->toBe(MeritRankOrder::TotalMarksFirst);

    $class->update(['merit_rank_order' => MeritRankOrder::GpaFirst]);
    expect(MeritRankOrder::forClass($class->fresh()))->toBe(MeritRankOrder::GpaFirst);
});

it('saves the merit position order from Institute Settings and the class form', function () {
    Filament::setCurrentPanel('admin');
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    SchoolSetting::set('school_name', 'Test School');

    Livewire::test(ResultSettings::class)
        ->assertSet('data.'.MeritRankOrder::SETTING, MeritRankOrder::GpaFirst->value)
        ->set('data.'.MeritRankOrder::SETTING, MeritRankOrder::TotalMarksFirst->value)
        ->call('save')
        ->assertHasNoErrors();

    expect(MeritRankOrder::forClass(null))->toBe(MeritRankOrder::TotalMarksFirst);

    $class = makeRankTierTestClass();

    Livewire::test(EditClasses::class, ['record' => $class->getRouteKey()])
        ->fillForm(['merit_rank_order' => MeritRankOrder::GpaFirst->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($class->fresh()->merit_rank_order)->toBe(MeritRankOrder::GpaFirst);
});

it('ranks every passing student above every failing student, regardless of raw total marks', function () {
    $class = makeRankTierTestClass();
    $exam = makeRankTierTestExam($class);

    $subjectOne = makeRankTierTestSubject($class, 'Bangla');
    $subjectTwo = makeRankTierTestSubject($class, 'English');

    foreach ([$subjectOne, $subjectTwo] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 33,
        ]);
    }

    // High-scoring failer: 90 + 10 = 100 total, but 10/100 = 10% fails Bangla (< 33%).
    $highFailer = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $highFailer->id, 'written_marks' => 90]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $highFailer->id, 'written_marks' => 10]);

    // Modest passer: 40 + 40 = 80 total, both subjects clear the 33% pass mark.
    $modestPasser = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $modestPasser->id, 'written_marks' => 40]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $modestPasser->id, 'written_marks' => 40]);

    // Low-scoring failer: 60 + 10 = 70 total, also fails Bangla - ranks after the high failer within the fail tier.
    $lowFailer = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $lowFailer->id, 'written_marks' => 60]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $lowFailer->id, 'written_marks' => 10]);

    app(CalculateExamRankings::class)->execute($exam);

    $passerRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $modestPasser->id)->first();
    $highFailerRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $highFailer->id)->first();
    $lowFailerRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $lowFailer->id)->first();

    expect($passerRanking->total_marks)->toBe(80.0)
        ->and($highFailerRanking->total_marks)->toBe(100.0)
        ->and($lowFailerRanking->total_marks)->toBe(70.0);

    // Despite lower total marks, the passer ranks #1 - both failers rank below regardless of their totals.
    expect($passerRanking->class_rank)->toBe(1)
        ->and($highFailerRanking->class_rank)->toBe(2)
        ->and($lowFailerRanking->class_rank)->toBe(3);

    expect($passerRanking->gpa)->toBeGreaterThan(0.0)
        ->and($highFailerRanking->gpa)->toBe(0.0)
        ->and($lowFailerRanking->gpa)->toBe(0.0);
});

it('ranks the higher GPA first when total marks are equal, and shares rank when both are equal', function () {
    $class = makeRankTierTestClass();
    $exam = makeRankTierTestExam($class);

    $subjectOne = makeRankTierTestSubject($class, 'Bangla');
    $subjectTwo = makeRankTierTestSubject($class, 'English');

    foreach ([$subjectOne, $subjectTwo] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 33,
        ]);
    }

    // 140 total marks, GPA (5.0 + 3.5) / 2 = 4.25 - highest GPA among equal-marks students.
    $highGpa = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $highGpa->id, 'written_marks' => 80]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $highGpa->id, 'written_marks' => 60]);

    // 140 total marks, GPA (4.0 + 4.0) / 2 = 4.0 - tied with $tieB below.
    $tieA = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $tieA->id, 'written_marks' => 70]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $tieA->id, 'written_marks' => 70]);

    // 140 total marks, GPA (5.0 + 3.0) / 2 = 4.0 - tied with $tieA above.
    $tieB = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $tieB->id, 'written_marks' => 90]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $tieB->id, 'written_marks' => 50]);

    app(CalculateExamRankings::class)->execute($exam);

    $highGpaRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $highGpa->id)->first();
    $tieARanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $tieA->id)->first();
    $tieBRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $tieB->id)->first();

    expect($highGpaRanking->total_marks)->toBe(140.0)
        ->and($tieARanking->total_marks)->toBe(140.0)
        ->and($tieBRanking->total_marks)->toBe(140.0);

    expect($highGpaRanking->gpa)->toBe(4.25)
        ->and($tieARanking->gpa)->toBe(4.0)
        ->and($tieBRanking->gpa)->toBe(4.0);

    // Same total marks, higher GPA ranks first.
    expect($highGpaRanking->class_rank)->toBe(1);

    // Same total marks AND same GPA → share the same rank.
    expect($tieARanking->class_rank)->toBe($tieBRanking->class_rank)
        ->and($tieARanking->class_rank)->toBe(2);
});

it('ranks by GPA first, and uses total marks only to break GPA ties', function () {
    $class = makeRankTierTestClass();
    $exam = makeRankTierTestExam($class);

    $subjectOne = makeRankTierTestSubject($class, 'Bangla');
    $subjectTwo = makeRankTierTestSubject($class, 'English');

    foreach ([$subjectOne, $subjectTwo] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 33,
        ]);
    }

    // 178 total marks, GPA (5.0 + 4.0) / 2 = 4.5 - highest total but lower GPA.
    $highTotal = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $highTotal->id, 'written_marks' => 99]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $highTotal->id, 'written_marks' => 79]);

    // 170 total marks, GPA 5.0.
    $topGpaHigherTotal = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $topGpaHigherTotal->id, 'written_marks' => 85]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $topGpaHigherTotal->id, 'written_marks' => 85]);

    // 160 total marks, GPA 5.0.
    $topGpaLowerTotal = makeRankTierTestStudent($class);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectOne->id, 'class_id' => $class->id, 'student_id' => $topGpaLowerTotal->id, 'written_marks' => 80]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjectTwo->id, 'class_id' => $class->id, 'student_id' => $topGpaLowerTotal->id, 'written_marks' => 80]);

    app(CalculateExamRankings::class)->execute($exam);

    $highTotalRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $highTotal->id)->first();
    $topGpaHigherTotalRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $topGpaHigherTotal->id)->first();
    $topGpaLowerTotalRanking = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $topGpaLowerTotal->id)->first();

    expect($highTotalRanking->gpa)->toBe(4.5)
        ->and($topGpaHigherTotalRanking->gpa)->toBe(5.0)
        ->and($topGpaLowerTotalRanking->gpa)->toBe(5.0);

    // Equal GPA → higher total marks ranks first; the lower-GPA student ranks last despite the highest total.
    expect($topGpaHigherTotalRanking->class_rank)->toBe(1)
        ->and($topGpaLowerTotalRanking->class_rank)->toBe(2)
        ->and($highTotalRanking->class_rank)->toBe(3);
});
