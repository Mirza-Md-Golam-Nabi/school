<?php

use App\Actions\PublishScheduledExamResultsAction;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ResultPublishSchedule;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->examType = ExamType::create(['name' => 'Annual', 'is_active' => true]);
    $this->subject = Subject::create(['name' => 'Mathematics', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
});

/**
 * A class with one student and its Annual exam on Mathematics, the student's
 * marks entered or not.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{exam: Exam, student: StudentProfile}
 */
function makeScheduledPublishExam(string $className, bool $withMarks, array $attributes = []): array
{
    $class = Classes::create(['name' => $className, 'order' => Classes::count() + 1, 'is_active' => true]);
    test()->subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    $student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);

    $exam = Exam::create([
        'exam_type_id' => test()->examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
        ...$attributes,
    ]);

    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => test()->subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 33,
    ]);

    if ($withMarks) {
        StudentResult::create([
            'exam_id' => $exam->id,
            'subject_id' => test()->subject->id,
            'class_id' => $class->id,
            'student_id' => $student->id,
            'written_marks' => 72,
        ]);
    }

    return ['exam' => $exam, 'student' => $student];
}

function makeScheduledPublishAdmin(): User
{
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $admin->assignRole('admin');

    return $admin;
}

function scheduleCommonPublish(string $publishAt): ResultPublishSchedule
{
    return ResultPublishSchedule::create([
        'exam_type_id' => test()->examType->id,
        'session_year' => now()->year,
        'publish_at' => $publishAt,
    ]);
}

it('publishes each class at the common time and holds back only the class with marks missing', function (): void {
    Notification::fake();
    $admin = makeScheduledPublishAdmin();

    ['exam' => $ready] = makeScheduledPublishExam('Class Six', withMarks: true);
    ['exam' => $pending] = makeScheduledPublishExam('Class Seven', withMarks: false);
    scheduleCommonPublish(now()->addHour()->toDateTimeString());

    $this->travel(2)->hours();

    $result = app(PublishScheduledExamResultsAction::class)->handle();

    expect($result)->toBe(['published' => [$ready->id], 'blocked' => [$pending->id]])
        ->and($ready->fresh()->is_published)->toBeTrue()
        ->and($pending->fresh()->is_published)->toBeFalse()
        ->and($pending->fresh()->isScheduledPublishBlocked())->toBeTrue()
        ->and(StudentMeritRanking::where('exam_id', $ready->id)->exists())->toBeTrue();

    Notification::assertSentTo($admin, DatabaseNotification::class, fn (DatabaseNotification $notification): bool => str_contains($notification->data['title'], 'Class Seven'));
});

it('does nothing before the scheduled time', function (): void {
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);
    scheduleCommonPublish(now()->addHour()->toDateTimeString());

    $this->travel(30)->minutes();

    app(PublishScheduledExamResultsAction::class)->handle();

    expect($exam->fresh()->is_published)->toBeFalse();
});

it("follows a class exam's own time instead of the common one", function (): void {
    ['exam' => $ownTime] = makeScheduledPublishExam('Class Six', withMarks: true, attributes: ['scheduled_publish_at' => now()->addHours(5)]);
    ['exam' => $common] = makeScheduledPublishExam('Class Seven', withMarks: true);
    scheduleCommonPublish(now()->addHour()->toDateTimeString());

    $this->travel(2)->hours();
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($common->fresh()->is_published)->toBeTrue()
        ->and($ownTime->fresh()->is_published)->toBeFalse();

    $this->travel(4)->hours();
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($ownTime->fresh()->is_published)->toBeTrue();
});

it('publishes an exam on its own time even without a common schedule', function (): void {
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true, attributes: ['scheduled_publish_at' => now()->addHour()]);

    $this->travel(2)->hours();
    $this->artisan('exams:publish-scheduled')->assertSuccessful();

    expect($exam->fresh()->is_published)->toBeTrue();
});

it('keeps a held-back class unpublished once its marks are in, until it gets a new time', function (): void {
    Notification::fake();

    ['exam' => $exam, 'student' => $student] = makeScheduledPublishExam('Class Six', withMarks: false);
    scheduleCommonPublish(now()->addHour()->toDateTimeString());

    $this->travel(2)->hours();
    app(PublishScheduledExamResultsAction::class)->handle();

    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $this->subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        'written_marks' => 55,
    ]);

    $this->travel(10)->minutes();
    $result = app(PublishScheduledExamResultsAction::class)->handle();

    expect($result)->toBe(['published' => [], 'blocked' => []])
        ->and($exam->fresh()->is_published)->toBeFalse()
        ->and($exam->fresh()->isScheduledPublishBlocked())->toBeTrue();

    $exam->update(['scheduled_publish_at' => now()->addMinutes(5)]);

    expect($exam->fresh()->isScheduledPublishBlocked())->toBeFalse();

    $this->travel(10)->minutes();
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($exam->fresh()->is_published)->toBeTrue();
});

it('does not publish again a result the admin unpublished after its time', function (): void {
    Notification::fake();
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true, attributes: ['scheduled_publish_at' => now()->addHour()]);

    $this->travel(2)->hours();
    app(PublishScheduledExamResultsAction::class)->handle();
    expect($exam->fresh()->is_published)->toBeTrue();

    Livewire::test(EditExam::class, ['record' => $exam->id])
        ->fillForm(['is_published' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->travel(5)->minutes();
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($exam->fresh()->is_published)->toBeFalse();
});

it('leaves out an exam created after the common time had passed', function (): void {
    scheduleCommonPublish(now()->addHour()->toDateTimeString());

    $this->travel(2)->hours();
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);

    $this->travel(5)->minutes();
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($exam->fresh()->is_published)->toBeFalse()
        ->and($exam->fresh()->effectiveScheduledPublishAt())->toBeNull();
});

it("saves a class exam's own publish time from the exam form and rejects a past one", function (): void {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);

    Livewire::test(EditExam::class, ['record' => $exam->id])
        ->fillForm(['scheduled_publish_at' => now()->subHour()->format('Y-m-d H:i:s')])
        ->call('save')
        ->assertHasFormErrors(['scheduled_publish_at']);

    $publishAt = now()->addDay()->setTime(10, 0);

    Livewire::test(EditExam::class, ['record' => $exam->id])
        ->fillForm(['scheduled_publish_at' => $publishAt->format('Y-m-d H:i:s')])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($exam->fresh()->scheduled_publish_at->eq($publishAt))->toBeTrue();
});
