<?php

use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildStudentMarksDetail;
use App\Actions\BuildSubjectExemptionListPdfAction;
use App\Actions\CalculateExamRankings;
use App\Actions\ResolveEligibleStudentsForSubject;
use App\Actions\SaveStudentSubjectExemptionsAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\OptionalSubjectRole;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Concerns\ListsSubjectExemptStudents;
use App\Filament\Pages\SubjectExemptions as AdminSubjectExemptions;
use App\Filament\Teacher\Pages\SubjectExemptions as TeacherSubjectExemptions;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\Marksheet;
use App\Models\StudentMeritRanking;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\StudentSubjectExemption;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeExemptionClass(array $attributes = []): Classes
{
    return Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true, ...$attributes]);
}

function makeExemptionSubject(Classes $class, string $name, SubjectType $type = SubjectType::Compulsory, ?Group $group = null): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => $group?->id, 'subject_type' => $type->value]);

    return $subject;
}

function makeExemptionStudent(Classes $class, int $roll, ?Group $group = null): StudentProfile
{
    return StudentProfile::create([
        'user_id' => makeStudent(['name' => "Student {$roll}"])->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'current_group_id' => $group?->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

/**
 * @param  list<Subject>  $subjects
 */
function makeExemptionExam(Classes $class, array $subjects, bool $isPublished = false, string $type = 'Half Yearly'): Exam
{
    $exam = Exam::create([
        'exam_type_id' => ExamType::firstOrCreate(['name' => $type], ['is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => $isPublished,
    ]);

    foreach ($subjects as $subject) {
        ExamSubjectConfig::create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'written_total' => 100,
            'total_marks' => 100,
            'pass_mark' => 33,
        ]);
    }

    return $exam;
}

function enterExemptionMarks(Exam $exam, StudentProfile $student, Subject $subject, float $marks): StudentResult
{
    return StudentResult::create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'class_id' => $exam->class_id,
        'subject_id' => $subject->id,
        'written_marks' => $marks,
        'total_marks' => $marks,
        'is_absent' => false,
    ]);
}

function exemptStudent(StudentProfile $student, Subject $subject, ?Exam $exam = null): StudentSubjectExemption
{
    return StudentSubjectExemption::factory()->create([
        'student_id' => $student->id,
        'class_id' => $student->current_class_id,
        'subject_id' => $subject->id,
        'exam_id' => $exam?->id,
    ]);
}

it('divides an exempted student\'s GPA by the subjects they sat, and everyone else\'s by all subjects', function () {
    $class = makeExemptionClass();
    $bangla = makeExemptionSubject($class, 'Bangla');
    $math = makeExemptionSubject($class, 'Math');
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $exam = makeExemptionExam($class, [$bangla, $math, $agriculture]);

    $exempted = makeExemptionStudent($class, 1);
    $regular = makeExemptionStudent($class, 2);
    exemptStudent($exempted, $agriculture);

    // 80+ = 5.00, 70-79 = 4.00, 60-69 = 3.50
    enterExemptionMarks($exam, $exempted, $bangla, 85);
    enterExemptionMarks($exam, $exempted, $math, 75);
    enterExemptionMarks($exam, $regular, $bangla, 85);
    enterExemptionMarks($exam, $regular, $math, 75);
    enterExemptionMarks($exam, $regular, $agriculture, 65);

    app(CalculateExamRankings::class)->execute($exam);

    $exemptedRanking = StudentMeritRanking::where('student_id', $exempted->id)->first();
    $regularRanking = StudentMeritRanking::where('student_id', $regular->id)->first();

    expect((float) $exemptedRanking->gpa)->toBe(4.5)
        ->and((float) $exemptedRanking->total_marks)->toBe(160.0)
        ->and((float) $regularRanking->gpa)->toBe(round((5 + 4 + 3.5) / 3, 2))
        ->and($exemptedRanking->class_rank)->toBe(1);
});

it('leaves exempted students off the subject\'s marks sheet - whole-year exemptions in every exam, one-exam ones only there', function () {
    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $halfYearly = makeExemptionExam($class, [$agriculture]);
    $annual = makeExemptionExam($class, [$agriculture], type: 'Annual');

    $wholeYear = makeExemptionStudent($class, 1);
    $oneExam = makeExemptionStudent($class, 2);
    $regular = makeExemptionStudent($class, 3);
    exemptStudent($wholeYear, $agriculture);
    exemptStudent($oneExam, $agriculture, $halfYearly);

    $resolver = app(ResolveEligibleStudentsForSubject::class);

    expect($resolver->execute($class->id, $agriculture->id, now()->year, $halfYearly->id)->pluck('id')->all())->toBe([$regular->id])
        ->and($resolver->execute($class->id, $agriculture->id, now()->year, $annual->id)->pluck('id')->all())->toBe([$oneExam->id, $regular->id]);
});

it('lists only active exempted students in the marks page\'s exempt note', function (StudentStatus $status) {
    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $exam = makeExemptionExam($class, [$agriculture]);

    $active = makeExemptionStudent($class, 1);
    $left = makeExemptionStudent($class, 2);
    $left->update(['status' => $status]);
    exemptStudent($active, $agriculture);
    exemptStudent($left, $agriculture);

    $page = new class
    {
        use ListsSubjectExemptStudents;

        public ?int $examId = null;

        public ?int $subjectId = null;
    };
    $page->examId = $exam->id;
    $page->subjectId = $agriculture->id;

    expect($page->getExemptStudentLabels()->all())->toBe(["1 - {$active->user->name}"]);
})->with([StudentStatus::Inactive, StudentStatus::Transferred, StudentStatus::Dropped]);

it('exempts both papers of a subject through its main subject', function () {
    $class = makeExemptionClass();
    $bangla = makeExemptionSubject($class, 'Bangla');
    $firstPaper = Subject::create(['name' => 'Bangla 1st Paper', 'parent_subject_id' => $bangla->id, 'has_written' => true, 'is_active' => true]);
    $exam = makeExemptionExam($class, [$firstPaper]);

    $student = makeExemptionStudent($class, 1);
    exemptStudent($student, $bangla);

    expect(app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $firstPaper->id, now()->year, $exam->id))->toBeEmpty();
});

it('saves exemptions, clears marks from unpublished exams only and refuses an additional subject', function () {
    $class = makeExemptionClass(['has_group' => true]);
    $group = Group::create(['name' => 'Science', 'is_active' => true]);
    $class->groups()->attach($group->id);
    $agriculture = makeExemptionSubject($class, 'Agriculture', SubjectType::Optional, $group);
    $draft = makeExemptionExam($class, [$agriculture]);
    $published = makeExemptionExam($class, [$agriculture], isPublished: true, type: 'Annual');

    $mainOptional = makeExemptionStudent($class, 1, $group);
    $additional = makeExemptionStudent($class, 2, $group);

    foreach ([[$mainOptional, OptionalSubjectRole::MainOptional], [$additional, OptionalSubjectRole::ExtraOptional]] as [$student, $role]) {
        StudentOptionalSubject::create(['student_id' => $student->id, 'class_id' => $class->id, 'group_id' => $group->id, 'subject_id' => $agriculture->id, 'role' => $role]);
    }

    enterExemptionMarks($draft, $mainOptional, $agriculture, 50);
    enterExemptionMarks($published, $mainOptional, $agriculture, 60);

    $outcome = app(SaveStudentSubjectExemptionsAction::class)->handle(
        $class->id, now()->year, $agriculture->id, [$mainOptional->id, $additional->id], reason: 'Board rule',
    );

    expect($outcome['created'])->toBe(1)
        ->and($outcome['refused'])->toBe(['Student 2 (Roll 2)'])
        ->and($outcome['cleared_results'])->toBe(1)
        ->and(StudentResult::where('exam_id', $draft->id)->exists())->toBeFalse()
        ->and(StudentResult::where('exam_id', $published->id)->exists())->toBeTrue()
        ->and(StudentSubjectExemption::where('student_id', $mainOptional->id)->value('reason'))->toBe('Board rule');

    $again = app(SaveStudentSubjectExemptionsAction::class)->handle($class->id, now()->year, $agriculture->id, [$mainOptional->id], $draft->id);

    expect($again['created'])->toBe(0)
        ->and($again['already_exempted'])->toBe(['Student 1 (Roll 1)']);
});

it('replaces one-exam exemptions with a whole-year one', function () {
    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $exam = makeExemptionExam($class, [$agriculture]);
    $student = makeExemptionStudent($class, 1);
    exemptStudent($student, $agriculture, $exam);

    app(SaveStudentSubjectExemptionsAction::class)->handle($class->id, now()->year, $agriculture->id, [$student->id]);

    expect(StudentSubjectExemption::where('student_id', $student->id)->pluck('exam_id')->all())->toBe([null]);
});

it('prints Exempted on the marksheet and tabulation sheet and leaves the subject out of the full marks', function () {
    $class = makeExemptionClass();
    $bangla = makeExemptionSubject($class, 'Bangla');
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $exam = makeExemptionExam($class, [$bangla, $agriculture]);

    $student = makeExemptionStudent($class, 1);
    exemptStudent($student, $agriculture);
    enterExemptionMarks($exam, $student, $bangla, 85);

    app(CalculateExamRankings::class)->execute($exam);

    ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)
        ->handle(StudentMeritRanking::where('student_id', $student->id)->first());

    expect($rows->pluck('subject_name')->all())->toBe(['Bangla', 'Agriculture'])
        ->and($rows->pluck('is_exempt')->all())->toBe([false, true])
        ->and((float) $summary['obtained_full_marks'])->toBe(100.0)
        ->and($summary['gpa'])->toBe('5.00');

    $marksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $exam->id]);
    $html = view('documents.marksheet', compact('marksheet', 'rows', 'summary'))->render();

    expect($html)->toMatch('/Agriculture<\/td>\s*<td[^>]*colspan="\d+"[^>]*>Exempted<\/td>/');

    $sheet = app(BuildExamTabulationSheetDetail::class)->handle($exam);

    expect($sheet['rows'][0]['marks'][$agriculture->id]['is_exempt'])->toBeTrue()
        ->and($sheet['rows'][0]['marks'][$bangla->id]['is_exempt'])->toBeFalse();
});

it('lets an admin exempt students from the Subject Exemptions page', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $student = makeExemptionStudent($class, 1);

    Livewire::withQueryParams(['classId' => $class->id])->test(AdminSubjectExemptions::class)
        ->callAction(TestAction::make('exemptStudents')->table(), [
            'session_year' => now()->year,
            'subject_ids' => [$agriculture->id],
            'student_ids' => [$student->id],
            'reason' => 'Board rule',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(StudentSubjectExemption::where('student_id', $student->id)->where('subject_id', $agriculture->id)->whereNull('exam_id')->exists())->toBeTrue();
});

it('shows a class teacher only their own classes\' exemptions and lets them add one', function () {
    Filament::setCurrentPanel('teacher');

    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher = TeacherProfile::create(['user_id' => $teacherUser->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    $ownClass = makeExemptionClass(['class_teacher_id' => $teacher->id]);
    $otherClass = makeExemptionClass(['name' => 'Class 7', 'order' => 7]);
    $ownSubject = makeExemptionSubject($ownClass, 'Agriculture');
    $otherSubject = makeExemptionSubject($otherClass, 'Home Science');
    $ownStudent = makeExemptionStudent($ownClass, 1);
    $otherStudent = makeExemptionStudent($otherClass, 2);
    exemptStudent($otherStudent, $otherSubject);

    $this->actingAs($teacherUser);

    Livewire::withQueryParams(['classId' => $ownClass->id])->test(TeacherSubjectExemptions::class)
        ->assertCanNotSeeTableRecords([$otherStudent])
        ->callAction(TestAction::make('exemptStudents')->table(), [
            'session_year' => now()->year,
            'subject_ids' => [$ownSubject->id],
            'student_ids' => [$ownStudent->id],
        ])
        ->assertHasNoFormErrors();

    expect(StudentSubjectExemption::where('student_id', $ownStudent->id)->exists())->toBeTrue();
});

it('keeps teachers who are not class teachers out of the page', function () {
    Filament::setCurrentPanel('teacher');

    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    TeacherProfile::create(['user_id' => $teacherUser->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    $this->actingAs($teacherUser);

    expect(TeacherSubjectExemptions::canAccess())->toBeFalse();
});

it('lists one-exam exemptions and the session\'s exams in the form without lazy loading', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    // Several exams and exemptions: lazy loading is only refused for models loaded together.
    $exam = makeExemptionExam($class, [$agriculture]);
    $annual = makeExemptionExam($class, [$agriculture], type: 'Annual');
    $student = makeExemptionStudent($class, 1);
    exemptStudent($student, $agriculture, $exam);
    $annualStudent = makeExemptionStudent($class, 2);
    exemptStudent($annualStudent, $agriculture, $annual);
    $newStudent = makeExemptionStudent($class, 3);

    Livewire::withQueryParams(['classId' => $class->id])->test(AdminSubjectExemptions::class)
        ->assertCanSeeTableRecords([$student, $annualStudent])
        ->assertTableColumnStateSet('exempted_subjects', $agriculture->display_name.' ('.$exam->load(['examType', 'class'])->displayLabel().')', $student)
        ->mountAction(TestAction::make('exemptStudents')->table())
        ->fillForm(['session_year' => now()->year, 'subject_ids' => [$agriculture->id], 'exam_id' => $exam->id, 'student_ids' => [$newStudent->id]])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(StudentSubjectExemption::where('student_id', $newStudent->id)->value('exam_id'))->toBe($exam->id);
});

it('exempts students from several subjects at once, skipping a subject a student does not take', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass(['has_group' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $humanities = Group::create(['name' => 'Humanities', 'is_active' => true]);
    $class->groups()->attach([$science->id, $humanities->id]);

    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $physics = makeExemptionSubject($class, 'Physics', SubjectType::Compulsory, $science);
    $scienceStudent = makeExemptionStudent($class, 1, $science);
    $humanitiesStudent = makeExemptionStudent($class, 2, $humanities);

    Livewire::withQueryParams(['classId' => $class->id])->test(AdminSubjectExemptions::class)
        ->mountAction(TestAction::make('exemptStudents')->table())
        ->fillForm(['session_year' => now()->year, 'subject_ids' => [$agriculture->id, $physics->id]])
        // Either subject's students are listed - the Humanities student takes Agriculture only.
        ->assertFormFieldExists('student_ids', fn ($field): bool => array_keys($field->getOptions()) === [$scienceStudent->id, $humanitiesStudent->id])
        ->fillForm(['student_ids' => [$scienceStudent->id, $humanitiesStudent->id]])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('2 জন ছাত্রকে মোট 3টা অব্যাহতি দেওয়া হয়েছে');

    expect(StudentSubjectExemption::where('student_id', $scienceStudent->id)->pluck('subject_id')->sort()->values()->all())->toBe([$agriculture->id, $physics->id])
        ->and(StudentSubjectExemption::where('student_id', $humanitiesStudent->id)->pluck('subject_id')->all())->toBe([$agriculture->id]);
});

it('saves none of several subjects when one is not taught in the class', function () {
    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $elsewhere = Subject::create(['name' => 'Elsewhere', 'has_written' => true, 'is_active' => true]);
    $student = makeExemptionStudent($class, 1);

    expect(fn () => app(SaveStudentSubjectExemptionsAction::class)->handleForSubjects($class->id, now()->year, [$agriculture->id, $elsewhere->id], [$student->id]))
        ->toThrow(ValidationException::class);

    expect(StudentSubjectExemption::count())->toBe(0);
});

it('shows a card per class first, and the class\'s exemptions with the class already chosen once one is opened', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $classEight = makeExemptionClass();
    $classSeven = makeExemptionClass(['name' => 'Class 7', 'order' => 7]);
    $agriculture = makeExemptionSubject($classEight, 'Agriculture');
    $homeScience = makeExemptionSubject($classSeven, 'Home Science');
    $eightStudent = makeExemptionStudent($classEight, 1);
    $sevenStudent = makeExemptionStudent($classSeven, 2);
    exemptStudent($eightStudent, $agriculture);
    exemptStudent($sevenStudent, $homeScience);

    Livewire::test(AdminSubjectExemptions::class)
        ->assertSee(['Class 7', 'Class 8'])
        ->assertSee(AdminSubjectExemptions::getUrl(['classId' => $classEight->id]), escape: false)
        ->assertActionHidden(TestAction::make('exemptStudents')->table());

    Livewire::withQueryParams(['classId' => $classEight->id])
        ->test(AdminSubjectExemptions::class)
        ->assertSee('Subject Exemptions - Class 8')
        ->assertCanSeeTableRecords([$eightStudent])
        ->assertCanNotSeeTableRecords([$sevenStudent])
        ->assertTableColumnDoesNotExist('schoolClass.name')
        ->mountAction(TestAction::make('exemptStudents')->table())
        ->assertSchemaStateSet(['class_id' => $classEight->id], 'mountedActionSchema0');
});

it('refuses a class teacher another class\'s exemptions', function () {
    Filament::setCurrentPanel('teacher');

    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher = TeacherProfile::create(['user_id' => $teacherUser->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);
    $ownClass = makeExemptionClass(['class_teacher_id' => $teacher->id]);
    $otherClass = makeExemptionClass(['name' => 'Class 7', 'order' => 7]);

    $this->actingAs($teacherUser);

    Livewire::test(TeacherSubjectExemptions::class)
        ->assertSee('Class 8')
        ->assertDontSee('Class 7');

    Livewire::withQueryParams(['classId' => $otherClass->id])
        ->test(TeacherSubjectExemptions::class)
        ->assertNotFound();
});

it('lists a class session\'s exempted students by roll, one row each with all their subjects, for a pdf', function () {
    $class = makeExemptionClass();
    $otherClass = makeExemptionClass(['name' => 'Class 7', 'order' => 7]);
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $ict = makeExemptionSubject($class, 'ICT');
    $exam = makeExemptionExam($class, [$agriculture, $ict]);

    $rollTwo = makeExemptionStudent($class, 2);
    $rollOne = makeExemptionStudent($class, 1);
    exemptStudent($rollTwo, $ict, $exam);
    exemptStudent($rollTwo, $agriculture);
    exemptStudent($rollOne, $ict);
    exemptStudent($rollOne, $ict, $exam);
    exemptStudent(makeExemptionStudent($otherClass, 3), makeExemptionSubject($otherClass, 'Home Science'));
    StudentSubjectExemption::factory()->create([
        'student_id' => makeExemptionStudent($class, 4)->id,
        'class_id' => $class->id,
        'subject_id' => $agriculture->id,
        'session_year' => now()->year - 1,
    ]);

    $builder = app(BuildSubjectExemptionListPdfAction::class);
    $students = $builder->students($class, now()->year);

    expect($students->pluck('roll')->all())->toBe(['01', '02'])
        ->and($students[0]['subjects'])->toBe(['ICT'])
        ->and($students[1]['subjects'])->toBe([$agriculture->display_name, $ict->display_name])
        ->and($builder->students($class, now()->year - 1)->pluck('roll')->all())->toBe(['04'])
        ->and($builder->handle($class, now()->year))->toStartWith('%PDF');
});

it('lists and exempts only in the class\'s current session', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $student = makeExemptionStudent($class, 1);
    $pastStudent = makeExemptionStudent($class, 2);
    exemptStudent($student, $agriculture);
    StudentSubjectExemption::factory()->create([
        'student_id' => $pastStudent->id,
        'class_id' => $class->id,
        'subject_id' => $agriculture->id,
        'session_year' => now()->year - 1,
    ]);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(AdminSubjectExemptions::class)
        ->assertCanSeeTableRecords([$student])
        ->assertCanNotSeeTableRecords([$pastStudent])
        ->mountAction(TestAction::make('exemptStudents')->table())
        ->assertFormFieldDisabled('session_year');
});

it('lets an admin pick the session of the exempted students pdf, or says there is none', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    exemptStudent(makeExemptionStudent($class, 1), $agriculture);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(AdminSubjectExemptions::class)
        ->callAction(TestAction::make('downloadExemptionListPdf')->table(), ['session_year' => now()->year])
        ->assertFileDownloaded('subject-exemptions-class-8-'.now()->year.'.pdf');

    $emptyClass = makeExemptionClass(['name' => 'Class 7', 'order' => 7]);

    Livewire::withQueryParams(['classId' => $emptyClass->id])
        ->test(AdminSubjectExemptions::class)
        ->callAction(TestAction::make('downloadExemptionListPdf')->table(), ['session_year' => now()->year])
        ->assertNotified('এই সেশনে কোনো ছাত্রকে অব্যাহতি দেওয়া হয়নি')
        ->assertNoFileDownloaded();
});

it('downloads a class teacher\'s current-session exempted students pdf without asking anything', function () {
    Filament::setCurrentPanel('teacher');

    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher = TeacherProfile::create(['user_id' => $teacherUser->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);
    $class = makeExemptionClass(['class_teacher_id' => $teacher->id]);
    exemptStudent(makeExemptionStudent($class, 1), makeExemptionSubject($class, 'Agriculture'));

    $this->actingAs($teacherUser);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(TeacherSubjectExemptions::class)
        ->mountAction(TestAction::make('downloadExemptionListPdf')->table())
        ->assertFileDownloaded('subject-exemptions-class-8-'.now()->year.'.pdf');
});

it('lists each exempted student once with all their subjects', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $ict = makeExemptionSubject($class, 'ICT');
    $student = makeExemptionStudent($class, 1);
    exemptStudent($student, $agriculture);
    exemptStudent($student, $ict);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(AdminSubjectExemptions::class)
        ->assertCountTableRecords(1)
        ->assertTableColumnStateSet('exempted_subjects', $agriculture->display_name.', '.$ict->display_name, $student);
});

it('edits a student\'s whole-session subjects and reason, leaving one-exam exemptions alone', function () {
    Filament::setCurrentPanel('teacher');

    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher = TeacherProfile::create(['user_id' => $teacherUser->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);
    $class = makeExemptionClass(['class_teacher_id' => $teacher->id]);
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $ict = makeExemptionSubject($class, 'ICT');
    $physics = makeExemptionSubject($class, 'Physics');
    $exam = makeExemptionExam($class, [$agriculture, $ict, $physics]);
    $student = makeExemptionStudent($class, 1);
    exemptStudent($student, $agriculture);
    exemptStudent($student, $physics, $exam);
    enterExemptionMarks($exam, $student, $ict, 70);

    $this->actingAs($teacherUser);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(TeacherSubjectExemptions::class)
        ->mountAction(TestAction::make('editExemptions')->table($student))
        ->assertSchemaStateSet(['subject_ids' => [$agriculture->id]], 'mountedActionSchema0')
        ->fillForm(['subject_ids' => [$ict->id], 'reason' => 'Medical'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('অব্যাহতি আপডেট হয়েছে');

    $exemptions = StudentSubjectExemption::where('student_id', $student->id)->get();

    expect($exemptions->whereNull('exam_id')->pluck('subject_id')->all())->toBe([$ict->id])
        ->and($exemptions->whereNull('exam_id')->first()->reason)->toBe('Medical')
        ->and($exemptions->where('exam_id', $exam->id)->pluck('subject_id')->all())->toBe([$physics->id])
        ->and(StudentResult::where('student_id', $student->id)->where('subject_id', $ict->id)->exists())->toBeFalse();
});

it('removes a student\'s current-session exemptions with the delete icon, keeping the student and past sessions', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    $class = makeExemptionClass();
    $agriculture = makeExemptionSubject($class, 'Agriculture');
    $ict = makeExemptionSubject($class, 'ICT');
    $student = makeExemptionStudent($class, 1);
    $other = makeExemptionStudent($class, 2);
    exemptStudent($student, $agriculture);
    exemptStudent($student, $ict);
    exemptStudent($other, $ict);
    StudentSubjectExemption::factory()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'subject_id' => $agriculture->id,
        'session_year' => now()->year - 1,
    ]);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(AdminSubjectExemptions::class)
        ->callAction(TestAction::make('deleteExemptions')->table($student))
        ->assertCanNotSeeTableRecords([$student])
        ->assertCanSeeTableRecords([$other]);

    expect(StudentProfile::whereKey($student->id)->exists())->toBeTrue()
        ->and(StudentSubjectExemption::where('student_id', $student->id)->pluck('session_year')->all())->toBe([now()->year - 1])
        ->and(StudentSubjectExemption::where('student_id', $other->id)->count())->toBe(1);
});
