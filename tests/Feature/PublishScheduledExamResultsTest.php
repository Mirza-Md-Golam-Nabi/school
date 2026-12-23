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
use App\Models\SchoolSetting;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use App\Support\DocumentLocale;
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

it('records the selected publish date when the scheduler publishes the result', function (): void {
    $publishAt = now()->addDays(2)->setTime(10, 0);
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true, attributes: ['scheduled_publish_at' => $publishAt]);

    $this->travelTo($publishAt->copy()->addDay());
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($exam->fresh()->result_published_on->toDateString())->toBe($publishAt->toDateString());
});

it('keeps a publish date given before the scheduler publishes the result', function (): void {
    $publishAt = now()->addDays(2)->setTime(10, 0);
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true, attributes: [
        'scheduled_publish_at' => $publishAt,
        'result_published_on' => $publishAt->copy()->addDays(3)->toDateString(),
    ]);

    $this->travelTo($publishAt->copy()->addDay());
    app(PublishScheduledExamResultsAction::class)->handle();

    expect($exam->fresh()->is_published)->toBeTrue()
        ->and($exam->fresh()->result_published_on->toDateString())->toBe($publishAt->copy()->addDays(3)->toDateString());
});

it('records the day of a manual publish, also before its scheduled date or after it was held back, and keeps it on a republish', function (): void {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['exam' => $early] = makeScheduledPublishExam('Class Six', withMarks: true, attributes: ['scheduled_publish_at' => now()->addDays(5)]);
    ['exam' => $heldBack] = makeScheduledPublishExam('Class Seven', withMarks: false, attributes: ['scheduled_publish_at' => now()->addHour()]);

    $this->travel(2)->hours();
    app(PublishScheduledExamResultsAction::class)->handle();
    expect($heldBack->fresh()->is_published)->toBeFalse();

    $this->travel(1)->days();
    $publishedDay = now()->toDateString();

    Livewire::test(EditExam::class, ['record' => $early->id])
        ->fillForm(['is_published' => true])
        ->call('save')
        ->assertHasNoFormErrors();
    $heldBack->update(['is_published' => true]);

    expect($early->fresh()->result_published_on->toDateString())->toBe($publishedDay)
        ->and($heldBack->fresh()->result_published_on->toDateString())->toBe($publishedDay);

    $heldBack->update(['is_published' => false]);
    $this->travel(3)->days();
    $heldBack->update(['is_published' => true]);

    expect($heldBack->fresh()->result_published_on->toDateString())->toBe($publishedDay);
});

it('keeps a publish date the admin gave before publishing by hand', function (): void {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);

    Livewire::test(EditExam::class, ['record' => $exam->id])
        ->assertFormFieldVisible('result_published_on')
        ->fillForm(['result_published_on' => '2026-12-30'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($exam->fresh()->resultPublishedLabel())->toBe('Result Published: 30 December 2026');

    Livewire::test(EditExam::class, ['record' => $exam->id])
        ->fillForm(['is_published' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($exam->fresh()->result_published_on->toDateString())->toBe('2026-12-30');
});

it('lets the admin change the result publish date of a published exam to a past date', function (): void {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);

    $exam->update(['is_published' => true]);

    Livewire::test(EditExam::class, ['record' => $exam->id])
        ->assertFormFieldVisible('result_published_on')
        ->assertSchemaStateSet(['result_published_on' => now()->toDateString()])
        ->fillForm(['result_published_on' => '2026-01-15'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($exam->fresh()->result_published_on->toDateString())->toBe('2026-01-15')
        ->and($exam->fresh()->resultPublishedLabel())->toBe('Result Published: 15 January 2026');
});

it('prints the scheduled publish date while unpublished and without a date of its own', function (): void {
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);

    expect($exam->resultPublishedLabel())->toBeNull();

    $commonAt = now()->addDays(10)->setTime(10, 0);
    ResultPublishSchedule::create(['exam_type_id' => $this->examType->id, 'session_year' => now()->year, 'publish_at' => $commonAt]);
    expect($exam->fresh()->resultPublishedLabel())->toBe('Result Published: '.$commonAt->format('j F Y'));

    $ownAt = now()->addDays(12)->setTime(10, 0);
    $exam->update(['scheduled_publish_at' => $ownAt]);
    expect($exam->fresh()->resultPublishedLabel())->toBe('Result Published: '.$ownAt->format('j F Y'));

    $exam->update(['result_published_on' => '2027-01-15']);
    expect($exam->fresh()->resultPublishedLabel())->toBe('Result Published: 15 January 2027');
});

it('prints the exam\'s own publish date, nothing without one once published or with the school setting off, and in Bengali for a Bengali document', function (): void {
    ['exam' => $exam] = makeScheduledPublishExam('Class Six', withMarks: true);

    $exam->update(['result_published_on' => '2026-12-23']);
    expect($exam->fresh()->resultPublishedLabel())->toBe('Result Published: 23 December 2026');

    $exam->update(['is_published' => true]);

    expect($exam->fresh()->resultPublishedLabel())->toBe('Result Published: 23 December 2026')
        ->and(DocumentLocale::using('bn', fn (): ?string => $exam->fresh()->resultPublishedLabel()))->toBe('ফল প্রকাশের তারিখ: ২৩ ডিসেম্বর ২০২৬');

    SchoolSetting::set(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING, '0');
    expect($exam->fresh()->resultPublishedLabel())->toBeNull();

    SchoolSetting::set(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING, '1');
    $exam->update(['result_published_on' => null]);
    expect($exam->fresh()->resultPublishedLabel())->toBeNull();
});
