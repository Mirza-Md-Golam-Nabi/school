<?php

use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildExamTabulationSheetPdfAction;
use App\Enums\ClassLevel;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\TabulationSheetRelationManager;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\SchoolSetting;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

function makeTabulationStudent(Classes $class, int $rollNo, ?int $groupId = null): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_group_id' => $groupId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeTabulationSubject(Classes $class, string $name, ?int $groupId, SubjectType $type): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false]);

    ClassGroupSubject::create([
        'class_id' => $class->id,
        'group_id' => $groupId,
        'subject_id' => $subject->id,
        'subject_type' => $type,
    ]);

    return $subject;
}

function recordTabulationResult(Exam $exam, Subject $subject, StudentProfile $student, float $marks): void
{
    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        'written_marks' => $marks,
        'total_marks' => $marks,
        'is_absent' => false,
    ]);
}

function recordTabulationRanking(Exam $exam, StudentProfile $student, float $totalMarks, int $rank): void
{
    StudentMeritRanking::create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'class_id' => $exam->class_id,
        'total_marks' => $totalMarks,
        'gpa' => 5.0,
        'class_rank' => $rank,
    ]);
}

function makeTabulationExam(Classes $class): Exam
{
    $examType = ExamType::create(['name' => 'Half Yearly '.$class->id]);

    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now(),
        'end_date' => now()->addDays(5),
        'is_published' => false,
    ]);
}

it('builds a flat single-table layout for a primary class', function () {
    $class = Classes::create(['name' => 'Class 2', 'level' => ClassLevel::Primary, 'order' => 2, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    $bangla = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    $english = makeTabulationSubject($class, 'English', null, SubjectType::Compulsory);

    foreach ([$bangla, $english] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 40,
        ]);
    }

    $student = makeTabulationStudent($class, 1);
    recordTabulationResult($exam, $bangla, $student, 80);
    recordTabulationResult($exam, $english, $student, 70);
    recordTabulationRanking($exam, $student, 150, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['isEmpty'])->toBeFalse()
        ->and($detail['view'])->toBe('documents.tabulation-sheet-primary')
        ->and($detail['orientation'])->toBe('P')
        ->and($detail['subjects']->pluck('name')->sort()->values()->all())->toBe(['Bangla', 'English'])
        ->and($detail['rows'])->toHaveCount(1)
        ->and($detail['rows'][0]['total_marks'])->toBe(150.0);
});

it('lists rows by roll number ascending, not by merit rank', function () {
    $class = Classes::create(['name' => 'Class 2', 'level' => ClassLevel::Primary, 'order' => 2, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    // Roll 3 ranks 1st, roll 1 ranks 2nd, roll 2 ranks 3rd - roll order and
    // rank order deliberately disagree so the sort key is unambiguous.
    $rollThreeStudent = makeTabulationStudent($class, 3);
    recordTabulationRanking($exam, $rollThreeStudent, 190, 1);

    $rollOneStudent = makeTabulationStudent($class, 1);
    recordTabulationRanking($exam, $rollOneStudent, 180, 2);

    $rollTwoStudent = makeTabulationStudent($class, 2);
    recordTabulationRanking($exam, $rollTwoStudent, 170, 3);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['rows']->pluck('roll_no')->all())->toBe([1, 2, 3]);
});

it('shows the on-screen relation manager table sorted by roll number ascending by default', function () {
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Class 2', 'level' => ClassLevel::Primary, 'order' => 2, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    // Roll 3 ranks 1st, roll 1 ranks 2nd, roll 2 ranks 3rd - same
    // roll/rank disagreement as the PDF-ordering test above.
    $rollThreeStudent = makeTabulationStudent($class, 3);
    $rankingThree = StudentMeritRanking::create([
        'exam_id' => $exam->id,
        'student_id' => $rollThreeStudent->id,
        'class_id' => $exam->class_id,
        'total_marks' => 190,
        'gpa' => 5.0,
        'class_rank' => 1,
    ]);

    $rollOneStudent = makeTabulationStudent($class, 1);
    $rankingOne = StudentMeritRanking::create([
        'exam_id' => $exam->id,
        'student_id' => $rollOneStudent->id,
        'class_id' => $exam->class_id,
        'total_marks' => 180,
        'gpa' => 4.5,
        'class_rank' => 2,
    ]);

    $rollTwoStudent = makeTabulationStudent($class, 2);
    $rankingTwo = StudentMeritRanking::create([
        'exam_id' => $exam->id,
        'student_id' => $rollTwoStudent->id,
        'class_id' => $exam->class_id,
        'total_marks' => 170,
        'gpa' => 4.0,
        'class_rank' => 3,
    ]);

    Livewire::test(TabulationSheetRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->assertCanSeeTableRecords([$rankingOne, $rankingTwo, $rankingThree], inOrder: true);
});

it('builds a flat landscape layout for a class 6-8 style class (no groups)', function () {
    $class = Classes::create(['name' => 'Class 7', 'level' => ClassLevel::Secondary, 'order' => 7, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    $subject = makeTabulationSubject($class, 'Mathematics', null, SubjectType::Compulsory);
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 40,
    ]);

    $student = makeTabulationStudent($class, 1);
    recordTabulationResult($exam, $subject, $student, 90);
    recordTabulationRanking($exam, $student, 90, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['view'])->toBe('documents.tabulation-sheet-secondary')
        ->and($detail['orientation'])->toBe('L');
});

it('splits class 9-10 into one block per group with only that group\'s own subjects', function () {
    $class = Classes::create(['name' => 'Class 9', 'level' => ClassLevel::Secondary, 'order' => 9, 'has_group' => true]);
    $science = Group::create(['name' => 'Science']);
    $businessStudies = Group::create(['name' => 'Business Studies']);
    $class->groups()->attach([$science->id, $businessStudies->id]);

    $exam = makeTabulationExam($class);

    $bangla = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    $physics = makeTabulationSubject($class, 'Physics', $science->id, SubjectType::Compulsory);
    $biology = makeTabulationSubject($class, 'Biology', $science->id, SubjectType::Optional);
    $accounting = makeTabulationSubject($class, 'Accounting', $businessStudies->id, SubjectType::Compulsory);

    foreach ([$bangla, $physics, $biology, $accounting] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 40,
        ]);
    }

    $scienceStudent = makeTabulationStudent($class, 1, $science->id);
    recordTabulationResult($exam, $bangla, $scienceStudent, 80);
    recordTabulationResult($exam, $physics, $scienceStudent, 75);
    // Science student did not take Biology (no StudentResult row for it).
    recordTabulationRanking($exam, $scienceStudent, 155, 1);

    $businessStudiesStudent = makeTabulationStudent($class, 2, $businessStudies->id);
    recordTabulationResult($exam, $bangla, $businessStudiesStudent, 70);
    recordTabulationResult($exam, $accounting, $businessStudiesStudent, 65);
    recordTabulationRanking($exam, $businessStudiesStudent, 135, 2);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['view'])->toBe('documents.tabulation-sheet-secondary-grouped')
        ->and($detail['orientation'])->toBe('L')
        ->and($detail['blocks'])->toHaveCount(2);

    $scienceBlock = collect($detail['blocks'])->firstWhere(fn (array $b) => $b['group']->name === 'Science');
    $businessStudiesBlock = collect($detail['blocks'])->firstWhere(fn (array $b) => $b['group']->name === 'Business Studies');

    expect($scienceBlock['subjects']->pluck('name')->sort()->values()->all())->toBe(['Bangla', 'Physics'])
        ->and($scienceBlock['rows'])->toHaveCount(1)
        ->and($businessStudiesBlock['subjects']->pluck('name')->sort()->values()->all())->toBe(['Accounting', 'Bangla'])
        ->and($businessStudiesBlock['rows'])->toHaveCount(1);
});

it('aborts with 404 when rankings have not been calculated yet', function () {
    $class = Classes::create(['name' => 'Class 3', 'level' => ClassLevel::Primary, 'order' => 3, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    expect(fn () => app(BuildExamTabulationSheetPdfAction::class)->handle($exam))
        ->toThrow(NotFoundHttpException::class);
});

it('downloads a tabulation sheet PDF for a user allowed to view exams', function () {
    $class = Classes::create(['name' => 'Class 4', 'level' => ClassLevel::Primary, 'order' => 4, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    $subject = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 40,
    ]);

    $student = makeTabulationStudent($class, 1);
    recordTabulationResult($exam, $subject, $student, 80);
    recordTabulationRanking($exam, $student, 80, 1);

    $response = $this->actingAs(grantSuperAdmin(User::factory()->create()))
        ->get(route('exams.tabulation-sheet.download', ['exam' => $exam]));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf');
});

it('defaults the download modal to A4 page size and portrait orientation for a primary class', function () {
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Class 5', 'level' => ClassLevel::Primary, 'order' => 5, 'has_group' => false]);
    $exam = makeTabulationExam($class);
    $student = makeTabulationStudent($class, 1);
    recordTabulationRanking($exam, $student, 80, 1);

    Livewire::test(TabulationSheetRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->callAction(TestAction::make('downloadTabulationSheet')->table())
        ->assertRedirect(route('exams.tabulation-sheet.download', ['exam' => $exam, 'pageSize' => 'A4', 'orientation' => 'P', 'subjectLanguage' => 'en']));
});

it('defaults the download modal to landscape orientation for a class 9-10 style class', function () {
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Class 9', 'level' => ClassLevel::Secondary, 'order' => 9, 'has_group' => true]);
    $exam = makeTabulationExam($class);
    $student = makeTabulationStudent($class, 1);
    recordTabulationRanking($exam, $student, 80, 1);

    Livewire::test(TabulationSheetRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->callAction(TestAction::make('downloadTabulationSheet')->table())
        ->assertRedirect(route('exams.tabulation-sheet.download', ['exam' => $exam, 'pageSize' => 'A4', 'orientation' => 'L', 'subjectLanguage' => 'en']));
});

it('redirects to the download route with the selected page size and orientation', function () {
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Class 5', 'level' => ClassLevel::Primary, 'order' => 5, 'has_group' => false]);
    $exam = makeTabulationExam($class);
    $student = makeTabulationStudent($class, 1);
    recordTabulationRanking($exam, $student, 80, 1);

    Livewire::test(TabulationSheetRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->callAction(TestAction::make('downloadTabulationSheet')->table(), ['pageSize' => 'Legal', 'orientation' => 'L'])
        ->assertRedirect(route('exams.tabulation-sheet.download', ['exam' => $exam, 'pageSize' => 'Legal', 'orientation' => 'L', 'subjectLanguage' => 'en']));
});

it('honors an explicit A3 landscape choice when building the PDF', function () {
    $class = Classes::create(['name' => 'Class 5', 'level' => ClassLevel::Primary, 'order' => 5, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    $subject = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 40,
    ]);

    $student = makeTabulationStudent($class, 1);
    recordTabulationResult($exam, $subject, $student, 80);
    recordTabulationRanking($exam, $student, 80, 1);

    $response = $this->actingAs(grantSuperAdmin(User::factory()->create()))
        ->get(route('exams.tabulation-sheet.download', ['exam' => $exam, 'pageSize' => 'A3', 'orientation' => 'L']));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf');
});

it('lists a flat sheet\'s subject columns in the subject order, not by name', function () {
    $class = Classes::create(['name' => 'Class 7', 'level' => ClassLevel::Secondary, 'order' => 7, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    $bangla = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    $english = makeTabulationSubject($class, 'English', null, SubjectType::Compulsory);
    $math = makeTabulationSubject($class, 'Mathematics', null, SubjectType::Compulsory);

    $math->update(['sort_order' => 1]);
    $english->update(['sort_order' => 2]);
    $bangla->update(['sort_order' => 3]);

    $student = makeTabulationStudent($class, 1);

    foreach ([$bangla, $english, $math] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 40,
        ]);
        recordTabulationResult($exam, $subject, $student, 70);
    }

    recordTabulationRanking($exam, $student, 210, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['subjects']->pluck('name')->all())->toBe(['Mathematics', 'English', 'Bangla'])
        ->and($detail['columns']->pluck('label')->all())->toBe(['Mathematics', 'English', 'Bangla']);
});

it('lists each group block\'s subject columns in the subject order', function () {
    $class = Classes::create(['name' => 'Class 9', 'level' => ClassLevel::Secondary, 'order' => 9, 'has_group' => true]);
    $science = Group::create(['name' => 'Science']);
    $class->groups()->attach([$science->id]);

    $exam = makeTabulationExam($class);

    $bangla = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    $physics = makeTabulationSubject($class, 'Physics', $science->id, SubjectType::Compulsory);
    $chemistry = makeTabulationSubject($class, 'Chemistry', $science->id, SubjectType::Compulsory);

    $physics->update(['sort_order' => 1]);
    $bangla->update(['sort_order' => 2]);
    $chemistry->update(['sort_order' => 3]);

    $student = makeTabulationStudent($class, 1, $science->id);

    foreach ([$bangla, $physics, $chemistry] as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 40,
        ]);
        recordTabulationResult($exam, $subject, $student, 70);
    }

    recordTabulationRanking($exam, $student, 210, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['blocks'][0]['subjects']->pluck('name')->all())->toBe(['Physics', 'Bangla', 'Chemistry']);
});

it('prints only a capital A, not the word Absent, in an absent student\'s mark cell', function () {
    $class = Classes::create(['name' => 'Class 3', 'level' => ClassLevel::Primary, 'order' => 3, 'has_group' => false]);
    $exam = makeTabulationExam($class);

    $subject = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 40,
    ]);

    $student = makeTabulationStudent($class, 1);
    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $class->id,
        'student_id' => $student->id,
        'total_marks' => 0,
        'is_absent' => true,
    ]);
    recordTabulationRanking($exam, $student, 0, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);
    $html = view($detail['view'], $detail)->render();

    expect($html)->toMatch('/<td class="subject-col"[^>]*>\s*A\s*<\/td>/')
        ->and($html)->not->toContain('Absent');
});

it('gives each subject a column per marks part it is examined in, headed C, M and P', function () {
    $class = Classes::create(['name' => 'Class 7', 'level' => ClassLevel::Secondary, 'order' => 7, 'has_group' => false]);
    $exam = makeTabulationExam($class);
    $student = makeTabulationStudent($class, 1);

    $english = makeTabulationSubject($class, 'English', null, SubjectType::Compulsory);
    $math = makeTabulationSubject($class, 'Mathematics', null, SubjectType::Compulsory);
    $science = makeTabulationSubject($class, 'Science', null, SubjectType::Compulsory);

    foreach ([
        [$english, ['written_total' => 100], ['written_marks' => 71]],
        [$math, ['written_total' => 70, 'mcq_total' => 30], ['written_marks' => 52, 'mcq_marks' => 23]],
        [$science, ['written_total' => 50, 'mcq_total' => 25, 'practical_total' => 25], ['written_marks' => 41, 'mcq_marks' => 17, 'is_practical_absent' => true]],
    ] as [$subject, $totals, $marks]) {
        ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'total_marks' => 100, 'pass_mark' => 33, ...$totals]);
        StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'class_id' => $class->id, 'student_id' => $student->id, ...$marks]);
    }

    recordTabulationRanking($exam, $student, 204, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($detail['columns']->pluck('mark_parts')->all())->toBe([
        [$english->id => ['written']],
        [$math->id => ['written', 'mcq']],
        [$science->id => ['written', 'mcq', 'practical']],
    ])
        ->and($detail['partLegend'])->toBe('C = CQ, M = MCQ, P = Practical')
        ->and($detail['rows'][0]['marks'][$science->id]['mark_parts'])->toBe(['written' => 41.0, 'mcq' => 17.0, 'practical' => 'A']);

    $html = view($detail['view'], $detail)->render();
    preg_match_all('/<th class="subject-col"[^>]*>([CMP])<\/th>/', $html, $letters);
    preg_match_all('/<td class="subject-col"[^>]*>(\w+)<\/td>/', $html, $marks);

    expect($letters[1])->toBe(['C', 'C', 'M', 'C', 'M', 'P'])
        ->and($marks[1])->toBe(['71', '52', '23', '41', '17', 'A']);
});

it('gives a student absent in every subject one table row, with no empty second line', function () {
    $class = Classes::create(['name' => 'Class 7', 'level' => ClassLevel::Secondary, 'order' => 7, 'has_group' => false]);
    $exam = makeTabulationExam($class);
    $math = makeTabulationSubject($class, 'Mathematics', null, SubjectType::Compulsory);
    ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $math->id, 'written_total' => 70, 'mcq_total' => 30, 'total_marks' => 100, 'pass_mark' => 33]);

    $absentStudent = makeTabulationStudent($class, 1);
    $presentStudent = makeTabulationStudent($class, 2);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $math->id, 'class_id' => $class->id, 'student_id' => $absentStudent->id, 'is_absent' => true]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $math->id, 'class_id' => $class->id, 'student_id' => $presentStudent->id, 'written_marks' => 50, 'mcq_marks' => 20]);
    recordTabulationRanking($exam, $absentStudent, 0, 2);
    recordTabulationRanking($exam, $presentStudent, 70, 1);

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);
    $body = str(view($detail['view'], $detail)->render())->between('<tbody>', '</tbody>');

    // One row for the absent student, two (marks, then the total) for the other.
    expect($body->substrCount('<tr>'))->toBe(3)
        ->and($body->toString())->not->toMatch('/<tr>\s*<\/tr>/');
});

it('prints the result publish date on the right of the part legend line under the title', function () {
    $class = Classes::create(['name' => 'Class 2', 'level' => ClassLevel::Primary, 'order' => 2, 'has_group' => false]);
    $exam = makeTabulationExam($class);
    $bangla = makeTabulationSubject($class, 'Bangla', null, SubjectType::Compulsory);
    ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $bangla->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 40]);
    $student = makeTabulationStudent($class, 1);
    recordTabulationResult($exam, $bangla, $student, 80);
    recordTabulationRanking($exam, $student, 80, 1);

    $render = function (?string $partLegend = null) use ($exam): string {
        $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam->fresh());

        return view($detail['view'], [...$detail, 'partLegend' => $partLegend])->render();
    };

    expect($render())->not->toContain('Result Published')
        ->not->toContain('legend-line');

    $exam->update(['result_published_on' => '2026-12-23']);

    expect($render())->toMatch('/<div class="subtitle">[^<]*<\/div>\s*<table class="legend-line"[^>]*>\s*<tr>\s*<td[^>]*><\/td>\s*<td[^>]*>\s*<\/td>\s*<td[^>]*text-align: right;[^>]*>\s*<span class="result-published"[^>]*>Result Published: 23 December 2026<\/span>/');

    // The C / M / P legend sits in the centre cell of the same line, the date on its right.
    expect($render('C = CQ, M = MCQ, P = Practical'))->toMatch('/<table class="legend-line"[^>]*>\s*<tr>\s*<td[^>]*><\/td>\s*<td[^>]*text-align: center;[^>]*>\s*<span class="part-legend">C = CQ, M = MCQ, P = Practical<\/span>\s*<\/td>\s*<td[^>]*text-align: right;[^>]*>\s*<span class="result-published"[^>]*>Result Published: 23 December 2026<\/span>/');

    SchoolSetting::set(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING, '0');

    expect($render('C = CQ, M = MCQ, P = Practical'))->toContain('<span class="part-legend">C = CQ, M = MCQ, P = Practical</span>')
        ->not->toContain('Result Published');
});
