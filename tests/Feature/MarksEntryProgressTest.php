<?php

use App\Actions\CalculateMarksEntryProgressAction;
use App\Actions\SendMarksEntryReminderAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Permissions\AcademicPermission;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\Pages\ExamsByClass;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Filament\Teacher\Widgets\TeacherMarksPendingWidget;
use App\Filament\Widgets\MarksEntryPendingWidget;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Permission;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Notifications\MarksEntryReminderNotification;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->class = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->sectionA = Section::create(['class_id' => $this->class->id, 'name' => 'A', 'is_active' => true]);
    $this->sectionB = Section::create(['class_id' => $this->class->id, 'name' => 'B', 'is_active' => true]);

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => today()->subDays(5)->toDateString(),
        'end_date' => today()->subDay()->toDateString(),
        'is_published' => false,
    ]);

    $this->bangla = marksEntrySubject($this->exam, 'Bangla', 1);
});

function marksEntrySubject(Exam $exam, string $name, int $sortOrder): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true, 'sort_order' => $sortOrder]);
    $subject->classes()->attach($exam->class_id, ['subject_type' => SubjectType::Compulsory->value]);

    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 33,
    ]);

    return $subject;
}

function marksEntryStudent(Classes $class, int $rollNo, ?Section $section = null): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_section_id' => $section?->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function marksEntryTeacher(Classes $class, Subject $subject, ?Section $section = null, string $name = 'Karim Sir'): TeacherProfile
{
    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['name' => $name, 'user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    TeacherSubject::create([
        'teacher_id' => $teacher->id,
        'subject_id' => $subject->id,
        'class_id' => $class->id,
        'section_id' => $section?->id,
        'session_year' => now()->year,
    ]);

    return $teacher;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function marksEntryResult(Exam $exam, Subject $subject, StudentProfile $student, array $attributes = ['written_marks' => 60]): void
{
    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        ...$attributes,
    ]);
}

function marksEntryAdmin(): User
{
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);

    foreach ([AcademicPermission::VIEW_ACADEMIC, AcademicPermission::EDIT_ACADEMIC] as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $admin->givePermissionTo($permission->value);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $admin;
}

it('counts a blank row as pending and an absence as entered', function () {
    $students = collect(range(1, 4))->map(fn (int $roll): StudentProfile => marksEntryStudent($this->class, $roll));

    marksEntryResult($this->exam, $this->bangla, $students[0]);
    marksEntryResult($this->exam, $this->bangla, $students[1], ['is_absent' => true]);
    // A row the Enter Marks page saved with the box left empty.
    marksEntryResult($this->exam, $this->bangla, $students[2], []);

    $progress = app(CalculateMarksEntryProgressAction::class)->handle($this->exam)->get($this->bangla->id);

    expect($progress['eligible'])->toBe(4)
        ->and($progress['entered'])->toBe(2)
        ->and($progress['pending'])->toBe(2)
        ->and($progress['pending_students']->pluck('id')->all())->toBe([$students[2]->id, $students[3]->id]);
});

it('only counts the students who take the subject', function () {
    $optional = Subject::create(['name' => 'Agriculture', 'has_written' => true, 'is_active' => true, 'sort_order' => 2]);
    $optional->classes()->attach($this->class->id, ['subject_type' => SubjectType::Optional->value]);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $optional->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);

    marksEntryStudent($this->class, 1);

    $progress = app(CalculateMarksEntryProgressAction::class)->handle($this->exam);

    expect($progress->get($this->bangla->id)['eligible'])->toBe(1)
        ->and($progress->get($optional->id)['eligible'])->toBe(0)
        ->and($progress->get($optional->id)['pending'])->toBe(0);
});

it('splits a subject\'s pending students by the sections each teacher teaches', function () {
    $inA = marksEntryStudent($this->class, 1, $this->sectionA);
    marksEntryStudent($this->class, 2, $this->sectionA);
    marksEntryStudent($this->class, 3, $this->sectionB);
    marksEntryResult($this->exam, $this->bangla, $inA);

    $teacherA = marksEntryTeacher($this->class, $this->bangla, $this->sectionA, 'Teacher A');
    $teacherB = marksEntryTeacher($this->class, $this->bangla, $this->sectionB, 'Teacher B');

    $action = app(CalculateMarksEntryProgressAction::class);
    $teachers = $action->byTeacher(
        $action->handle($this->exam)->get($this->bangla->id),
        $action->teacherAssignments($this->exam)->get($this->bangla->id),
    );

    expect($teachers->get($teacherA->id))->toMatchArray(['eligible' => 2, 'entered' => 1, 'pending' => 1, 'section_names' => ['A']])
        ->and($teachers->get($teacherB->id))->toMatchArray(['eligible' => 1, 'entered' => 0, 'pending' => 1]);
});

it('reminds a teacher how many students are left in their subject', function () {
    Notification::fake();

    $students = collect(range(1, 5))->map(fn (int $roll): StudentProfile => marksEntryStudent($this->class, $roll));
    $students->take(2)->each(fn (StudentProfile $student) => marksEntryResult($this->exam, $this->bangla, $student));
    $teacher = marksEntryTeacher($this->class, $this->bangla);

    $summary = app(SendMarksEntryReminderAction::class)->handle($this->exam);

    expect($summary)->toMatchArray(['reminders' => 1, 'teachers' => 1, 'subjects_without_teacher' => []]);

    Notification::assertSentTo($teacher->user, MarksEntryReminderNotification::class, function (MarksEntryReminderNotification $notification): bool {
        return $notification->subjectId === $this->bangla->id
            && $notification->body === 'Half Yearly - Class 8: Bangla বিষয়ে ৫ জনের মধ্যে এখনো ৩ জনের মার্কস দেওয়া বাকি।';
    });
});

it('does not remind a teacher whose sections are done, and reports a subject without a teacher', function () {
    Notification::fake();

    $english = marksEntrySubject($this->exam, 'English', 2);
    $inA = marksEntryStudent($this->class, 1, $this->sectionA);
    marksEntryStudent($this->class, 2, $this->sectionB);
    marksEntryResult($this->exam, $this->bangla, $inA);

    $teacherA = marksEntryTeacher($this->class, $this->bangla, $this->sectionA, 'Teacher A');
    $teacherB = marksEntryTeacher($this->class, $this->bangla, $this->sectionB, 'Teacher B');

    $summary = app(SendMarksEntryReminderAction::class)->handle($this->exam);

    expect($summary)->toMatchArray(['reminders' => 1, 'teachers' => 1, 'subjects_without_teacher' => [$english->display_name]]);

    Notification::assertSentTo($teacherB->user, MarksEntryReminderNotification::class);
    Notification::assertNotSentTo($teacherA->user, MarksEntryReminderNotification::class);
});

it('stores the reminder in the teacher\'s notifications at once and shows when it was sent', function () {
    marksEntryStudent($this->class, 1);
    $teacher = marksEntryTeacher($this->class, $this->bangla);

    app(SendMarksEntryReminderAction::class)->handle($this->exam);

    $notification = $teacher->user->notifications()->sole();

    expect($notification->data['exam_id'])->toBe($this->exam->id)
        ->and($notification->data['subject_id'])->toBe($this->bangla->id)
        ->and(app(SendMarksEntryReminderAction::class)->lastRemindedAt($this->exam)->keys()->all())->toBe([$this->bangla->id]);
});

it('lets an admin remind a subject\'s teacher from the exam\'s subject list', function () {
    Notification::fake();

    marksEntryStudent($this->class, 1);
    $teacher = marksEntryTeacher($this->class, $this->bangla);
    $this->actingAs(marksEntryAdmin());

    $config = ExamSubjectConfig::query()->where('subject_id', $this->bangla->id)->sole();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->assertTableColumnStateSet('marks_entry', '0/1', $config)
        ->assertTableColumnStateSet('teachers', 'Karim Sir', $config)
        ->assertActionVisible(TestAction::make('remindAllTeachers')->table())
        ->callAction(TestAction::make('remindTeacher')->table($config))
        ->assertNotified();

    Notification::assertSentTo($teacher->user, MarksEntryReminderNotification::class);
});

it('disables the remind button of a subject without a teacher', function () {
    marksEntryStudent($this->class, 1);
    $this->actingAs(marksEntryAdmin());

    $config = ExamSubjectConfig::query()->where('subject_id', $this->bangla->id)->sole();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->assertTableColumnStateSet('teachers', 'টিচার নির্ধারিত নেই', $config)
        ->assertActionDisabled(TestAction::make('remindTeacher')->table($config));
});

it('hides the remind buttons once every student\'s marks are entered', function () {
    $student = marksEntryStudent($this->class, 1);
    marksEntryResult($this->exam, $this->bangla, $student);
    marksEntryTeacher($this->class, $this->bangla);
    $this->actingAs(marksEntryAdmin());

    $config = ExamSubjectConfig::query()->where('subject_id', $this->bangla->id)->sole();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->assertTableColumnStateSet('marks_entry', '1/1', $config)
        ->assertActionHidden(TestAction::make('remindTeacher')->table($config))
        ->assertActionHidden(TestAction::make('remindAllTeachers')->table());
});

it('shows how many subjects are left on the exam list', function () {
    $english = marksEntrySubject($this->exam, 'English', 2);
    $student = marksEntryStudent($this->class, 1);
    marksEntryResult($this->exam, $this->bangla, $student);
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Livewire::test(ExamsByClass::class, ['classId' => $this->class->id])
        ->assertTableColumnStateSet('marks_entry', '1/2 বিষয় বাকি', $this->exam);

    marksEntryResult($this->exam, $english, $student);

    Livewire::test(ExamsByClass::class, ['classId' => $this->class->id])
        ->assertTableColumnStateSet('marks_entry', 'সম্পূর্ণ', $this->exam);
});

it('lists started exams with marks left on the admin dashboard', function () {
    marksEntryStudent($this->class, 1);
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $items = (new MarksEntryPendingWidget)->getViewData()['items'];

    expect($items)->toHaveCount(1)
        ->and($items[0]['label'])->toBe('Half Yearly - Class 8')
        ->and($items[0]['subjects'])->toBe('Bangla (1)');

    $this->exam->update(['start_date' => today()->addDay()->toDateString(), 'end_date' => today()->addDays(3)->toDateString()]);

    expect((new MarksEntryPendingWidget)->getViewData()['items'])->toBe([]);
});

it('keeps a subject on the teacher\'s pending list until every student has marks', function () {
    $students = collect(range(1, 3))->map(fn (int $roll): StudentProfile => marksEntryStudent($this->class, $roll));
    $teacher = marksEntryTeacher($this->class, $this->bangla);
    marksEntryResult($this->exam, $this->bangla, $students[0]);

    $this->actingAs($teacher->user);

    $pending = (new TeacherMarksPendingWidget)->getViewData()['pending'];

    expect($pending)->toHaveCount(1)
        ->and($pending[0]['sublabel'])->toBe('Class 8 · 2 of 3 students left');

    $students->skip(1)->each(fn (StudentProfile $student) => marksEntryResult($this->exam, $this->bangla, $student));

    expect((new TeacherMarksPendingWidget)->getViewData()['pending'])->toBe([]);
});
