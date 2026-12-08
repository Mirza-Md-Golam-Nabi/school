<?php

use App\Actions\BuildClassStudentIdCardsPdfAction;
use App\Actions\QueueStudentIdCardBundleAction;
use App\Enums\Gender;
use App\Enums\StudentIdCardTemplate;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\StudentIdCards;
use App\Jobs\GenerateStudentIdCardBundlePdfJob;
use App\Models\Classes;
use App\Models\StudentIdCardBundle;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\StudentIdCardLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeBundleTestStudent(Classes $class, int $rollNo, StudentStatus $status = StudentStatus::Active): StudentProfile
{
    $user = User::factory()->create([
        'user_type' => UserType::Student,
        'is_active' => true,
        'name' => "Bundle Student {$rollNo}",
    ]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => $status,
    ]);
}

function makeBundleTestAdmin(): User
{
    return grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
}

/**
 * Two active classes with students, plus an inactive class and an empty one
 * whose cards must be left out.
 */
function seedBundleTestClasses(): void
{
    $six = Classes::create(['name' => 'Six', 'order' => 1]);
    $seven = Classes::create(['name' => 'Seven', 'order' => 2]);
    Classes::create(['name' => 'Empty', 'order' => 3]);
    $closed = Classes::create(['name' => 'Closed', 'order' => 4, 'is_active' => false]);

    makeBundleTestStudent($six, 1);
    makeBundleTestStudent($six, 2);
    makeBundleTestStudent($six, 3, StudentStatus::Transferred);
    makeBundleTestStudent($seven, 1);
    makeBundleTestStudent($closed, 1);
}

it('builds one pdf with every active student of every active class', function () {
    seedBundleTestClasses();

    $action = app(BuildClassStudentIdCardsPdfAction::class);
    ['pdf' => $pdf, 'card_count' => $cardCount] = $action->buildAllClasses();

    expect($pdf)->toStartWith('%PDF')
        ->and($cardCount)->toBe(3)
        ->and($action->allClassesCardCount())->toBe(3);
});

it('builds no pdf when no active class has an active student', function () {
    Classes::create(['name' => 'Empty', 'order' => 1]);

    expect(app(BuildClassStudentIdCardsPdfAction::class)->buildAllClasses())
        ->toBe(['pdf' => null, 'card_count' => 0]);
});

it('queues the all classes pdf from the student id card page', function () {
    Queue::fake();
    seedBundleTestClasses();
    StudentIdCardLayout::submitDesign(StudentIdCardTemplate::Royal, null);

    $admin = makeBundleTestAdmin();
    $this->actingAs($admin);

    Livewire::test(StudentIdCards::class)
        ->assertActionVisible('generateAllClasses')
        ->assertActionHidden('downloadAllClasses')
        ->callAction('generateAllClasses')
        ->assertNotified();

    $bundle = StudentIdCardBundle::current();

    expect($bundle->isGenerating())->toBeTrue()
        ->and($bundle->requested_by_id)->toBe($admin->id);

    Queue::assertPushed(GenerateStudentIdCardBundlePdfJob::class, fn (GenerateStudentIdCardBundlePdfJob $job): bool => $job->studentIdCardBundleId === $bundle->id
        && $job->generationToken === $bundle->generation_token);
});

it('hides the generate button until the design is submitted', function () {
    seedBundleTestClasses();
    $this->actingAs(makeBundleTestAdmin());

    Livewire::test(StudentIdCards::class)
        ->assertActionHidden('generateAllClasses');
});

it('stores the pdf, marks it ready and tells the admin who asked for it', function () {
    Bus::fake([GenerateStudentIdCardBundlePdfJob::class]);
    Storage::fake('local');
    seedBundleTestClasses();

    $admin = makeBundleTestAdmin();
    $bundle = app(QueueStudentIdCardBundleAction::class)->handle($admin);

    (new GenerateStudentIdCardBundlePdfJob($bundle->id, $bundle->generation_token))
        ->handle(app(BuildClassStudentIdCardsPdfAction::class));

    $bundle->refresh();

    expect($bundle->isReady())->toBeTrue()
        ->and($bundle->card_count)->toBe(3)
        ->and($bundle->file_generated_at)->not->toBeNull()
        ->and($admin->notifications()->count())->toBe(1);

    Storage::disk('local')->assertExists(GenerateStudentIdCardBundlePdfJob::FILE_PATH);
});

it('drops the result of a job from an older run', function () {
    Bus::fake([GenerateStudentIdCardBundlePdfJob::class]);
    Storage::fake('local');
    seedBundleTestClasses();

    $admin = makeBundleTestAdmin();
    $oldToken = app(QueueStudentIdCardBundleAction::class)->handle($admin)->generation_token;
    $bundle = app(QueueStudentIdCardBundleAction::class)->handle($admin);

    (new GenerateStudentIdCardBundlePdfJob($bundle->id, $oldToken))
        ->handle(app(BuildClassStudentIdCardsPdfAction::class));

    expect($bundle->refresh()->isGenerating())->toBeTrue()
        ->and(StudentIdCardBundle::count())->toBe(1);

    Storage::disk('local')->assertMissing(GenerateStudentIdCardBundlePdfJob::FILE_PATH);
});

it('marks the run failed and tells the admin when the job fails', function () {
    Bus::fake([GenerateStudentIdCardBundlePdfJob::class]);

    $admin = makeBundleTestAdmin();
    $bundle = app(QueueStudentIdCardBundleAction::class)->handle($admin);

    (new GenerateStudentIdCardBundlePdfJob($bundle->id, $bundle->generation_token))
        ->failed(new RuntimeException('out of memory'));

    $bundle->refresh();

    expect($bundle->failed_at)->not->toBeNull()
        ->and($bundle->isGenerating())->toBeFalse()
        ->and($admin->notifications()->count())->toBe(1);
});

it('downloads the stored pdf once it is ready', function () {
    Storage::fake('local');
    Storage::disk('local')->put(GenerateStudentIdCardBundlePdfJob::FILE_PATH, '%PDF-test');

    StudentIdCardBundle::create([
        'file_path' => GenerateStudentIdCardBundlePdfJob::FILE_PATH,
        'card_count' => 3,
        'is_generated' => true,
        'file_generated_at' => '2026-12-08 10:00:00',
    ]);

    $this->actingAs(makeBundleTestAdmin())
        ->get(route('student-id-cards.all.download'))
        ->assertSuccessful()
        ->assertDownload('student-id-cards-all-classes-2026-12-08.pdf');
});

it('refuses to download before the pdf is built', function () {
    $admin = makeBundleTestAdmin();

    $this->actingAs($admin)->get(route('student-id-cards.all.download'))->assertNotFound();

    StudentIdCardBundle::create(['is_generated' => false, 'generation_token' => 'abc']);

    $this->actingAs($admin)->get(route('student-id-cards.all.download'))->assertNotFound();
});

it('keeps the all classes pdf away from users without student profile access', function () {
    $teacher = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);

    $this->actingAs($teacher)->get(route('student-id-cards.all.download'))->assertForbidden();
});

it('shows the ready pdf and its download button on the page', function () {
    Storage::fake('local');
    Storage::disk('local')->put(GenerateStudentIdCardBundlePdfJob::FILE_PATH, '%PDF-test');
    seedBundleTestClasses();
    StudentIdCardLayout::submitDesign(StudentIdCardTemplate::Royal, null);

    StudentIdCardBundle::create([
        'file_path' => GenerateStudentIdCardBundlePdfJob::FILE_PATH,
        'card_count' => 3,
        'is_generated' => true,
        'file_generated_at' => now(),
    ]);

    $this->actingAs(makeBundleTestAdmin());

    Livewire::test(StudentIdCards::class)
        ->assertActionVisible('downloadAllClasses')
        ->assertActionHasUrl('downloadAllClasses', route('student-id-cards.all.download'))
        ->assertSee('3টি কার্ড');
});
