<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\AdmitCards\Pages\ManageClassAdmitCards;
use App\Jobs\GenerateAdmitCardPdfJob;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\ExamPdfFileName;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeManageClassAdmitCardsTestStudent(int $classId): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => random_int(1, 100000),
        'current_class_id' => $classId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeManageClassAdmitCardsTestExam(int $classId): Exam
{
    $examType = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);

    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $classId,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'is_published' => true,
    ]);
}

it('shows a danger notification instead of a raw 404 when no admit card has been generated yet', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Download Notify Class', 'order' => 1]);
    $exam = makeManageClassAdmitCardsTestExam($class->id);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->mountAction('downloadAllAdmitCards')
        ->setActionData(['exam_id' => $exam->id])
        ->callMountedAction()
        ->assertNotified()
        ->assertNoRedirect();
});

it('redirects to the download route when at least one admit card has been generated', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Download Redirect Class', 'order' => 1]);
    $exam = makeManageClassAdmitCardsTestExam($class->id);
    $student = makeManageClassAdmitCardsTestStudent($class->id);

    AdmitCard::create([
        'student_id' => $student->id,
        'exam_id' => $exam->id,
        'is_generated' => true,
        'page_size' => 'A4',
    ]);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->mountAction('downloadAllAdmitCards')
        ->setActionData(['exam_id' => $exam->id])
        ->callMountedAction()
        ->assertRedirect(route('admit-cards.class.download', ['class' => $class->id, 'exam' => $exam->id]));
});

it('refuses routine admit cards for an exam whose exam schedule is empty, with a red notification', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Routine Class', 'order' => 1]);
    makeManageClassAdmitCardsTestStudent($class->id);
    $exam = makeManageClassAdmitCardsTestExam($class->id);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->callAction('generateAdmitCards', ['exam_id' => $exam->id, 'page_size' => 'A4', 'design' => 'with_routine'])
        ->assertNotified('এই পরীক্ষার রুটিন এখনো দেওয়া হয়নি');

    expect(AdmitCard::count())->toBe(0);
});

it('saves the routine and student info languages chosen in the generate window', function () {
    Queue::fake();
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Language Class', 'order' => 1]);
    $student = makeManageClassAdmitCardsTestStudent($class->id);
    $exam = makeManageClassAdmitCardsTestExam($class->id);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->callAction('generateAdmitCards', [
            'exam_id' => $exam->id,
            'page_size' => 'A4',
            'design' => 'compact',
            'routine_language' => 'bn',
            'student_info_language' => 'en',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Admit card generation queued');

    expect(AdmitCard::where('student_id', $student->id)->sole())
        ->routine_language->toBe('bn')
        ->student_info_language->toBe('en');
});

it('regenerates existing admit cards when the force checkbox is ticked in the generate window', function () {
    Queue::fake();
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Force Class', 'order' => 1]);
    $student = makeManageClassAdmitCardsTestStudent($class->id);
    $exam = makeManageClassAdmitCardsTestExam($class->id);

    $card = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $exam->id, 'design' => 'compact', 'is_generated' => true]);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->callAction('generateAdmitCards', [
            'exam_id' => $exam->id,
            'page_size' => 'A4',
            'design' => 'compact',
            'routine_language' => 'en',
            'student_info_language' => 'en',
            'force' => true,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Admit card generation queued');

    expect($card->fresh()->is_generated)->toBeFalse()
        ->and(AdmitCard::where('student_id', $student->id)->count())->toBe(1);

    Queue::assertPushed(GenerateAdmitCardPdfJob::class, 1);
});

it('downloads a single generated admit card PDF from the row download action', function () {
    Storage::fake('local');
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Row Download Class', 'order' => 1]);
    $exam = makeManageClassAdmitCardsTestExam($class->id);
    $student = makeManageClassAdmitCardsTestStudent($class->id);

    Storage::disk('local')->put('admit-cards/test.pdf', '%PDF-1.4 test');
    $admitCard = AdmitCard::create([
        'student_id' => $student->id,
        'exam_id' => $exam->id,
        'is_generated' => true,
        'file_path' => 'admit-cards/test.pdf',
        'page_size' => 'A4',
    ]);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->assertActionVisible(TestAction::make('download')->table($admitCard))
        ->callAction(TestAction::make('download')->table($admitCard))
        ->assertFileDownloaded(ExamPdfFileName::forStudent($admitCard));
});

it('hides the row download action when the admit card PDF is not generated', function () {
    Storage::fake('local');
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    $class = Classes::create(['name' => 'Row Hidden Class', 'order' => 1]);
    $exam = makeManageClassAdmitCardsTestExam($class->id);
    $student = makeManageClassAdmitCardsTestStudent($class->id);

    $admitCard = AdmitCard::create([
        'student_id' => $student->id,
        'exam_id' => $exam->id,
        'is_generated' => false,
        'page_size' => 'A4',
    ]);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->assertActionHidden(TestAction::make('download')->table($admitCard));
});
