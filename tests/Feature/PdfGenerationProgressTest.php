<?php

use App\Actions\GenerateAdmitCardsForExamAction;
use App\Actions\GenerateMarksheetsForExamAction;
use App\Actions\MarkExamDocumentsOutdatedAction;
use App\Actions\NotifyPdfGenerationFinishedAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\AdmitCards\Pages\ListAdmitCards;
use App\Filament\Resources\AdmitCards\Pages\ManageClassAdmitCards;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\MarksheetsRelationManager;
use App\Filament\Resources\Marksheets\Pages\ListMarksheets;
use App\Filament\Resources\Marksheets\Pages\ManageClassMarksheets;
use App\Jobs\GenerateAdmitCardBundlePdfJob;
use App\Jobs\GenerateAdmitCardPdfJob;
use App\Jobs\GenerateMarksheetBundlePdfJob;
use App\Jobs\GenerateMarksheetPdfJob;
use App\Models\AdmitCard;
use App\Models\AdmitCardBundle;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * An exam of a new class with two ranked active students.
 */
function pdfProgressExam(string $className = 'Progress Class'): Exam
{
    $class = Classes::create(['name' => $className, 'order' => 1, 'is_active' => true]);

    $exam = Exam::create([
        'exam_type_id' => ExamType::firstOrCreate(['name' => 'Half Yearly'], ['is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
    ]);

    foreach ([1, 2] as $rollNo) {
        $student = StudentProfile::create([
            'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
            'roll_no' => $rollNo,
            'current_class_id' => $class->id,
            'session_year' => now()->year,
            'gender' => Gender::Male,
            'status' => StudentStatus::Active,
        ]);

        StudentMeritRanking::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'class_id' => $class->id, 'total_marks' => 80, 'gpa' => 4.0, 'class_rank' => $rollNo]);
    }

    return $exam;
}

function finishPdfProgressDocuments(string $modelClass, Exam $exam): void
{
    $modelClass::where('exam_id', $exam->id)->get()->each->update($modelClass::generatedAttributes());
}

beforeEach(function () {
    Storage::fake('local');
    // শুধু PDF job - database notification নিজেও queue দিয়ে যায়
    Queue::fake([GenerateMarksheetPdfJob::class, GenerateMarksheetBundlePdfJob::class, GenerateAdmitCardPdfJob::class, GenerateAdmitCardBundlePdfJob::class]);

    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($this->admin);
});

dataset('documents', [
    'marksheets' => [Marksheet::class, MarksheetBundle::class, GenerateMarksheetsForExamAction::class, ManageClassMarksheets::class, ListMarksheets::class, GenerateMarksheetPdfJob::class],
    'admit cards' => [AdmitCard::class, AdmitCardBundle::class, GenerateAdmitCardsForExamAction::class, ManageClassAdmitCards::class, ListAdmitCards::class, GenerateAdmitCardPdfJob::class],
]);

it('polls with progress until every pdf is built, then says so and stops', function (string $documentClass, string $bundleClass, string $generateAction, string $classPage, string $listPage) {
    $exam = pdfProgressExam();

    Livewire::test($classPage, ['classId' => $exam->class_id])->assertDontSeeHtml('wire:poll.5s');

    app($generateAction)->handle($exam, $this->admin->id);

    $page = Livewire::test($classPage, ['classId' => $exam->class_id])
        ->assertSeeHtml('wire:poll.5s')
        ->assertSee('0/2');
    Livewire::test($listPage)->assertSeeHtml('wire:poll.5s')->assertSee('0/2');

    $documentClass::where('exam_id', $exam->id)->first()->update($documentClass::generatedAttributes());
    $page->call('$refresh')->assertSeeHtml('wire:poll.5s')->assertSee('1/2');

    finishPdfProgressDocuments($documentClass, $exam);
    $page->call('$refresh')->assertSeeHtml('wire:poll.5s')->assertSee('একত্রিত PDF তৈরি হচ্ছে');

    finishPdfProgressDocuments($bundleClass, $exam);
    $page->call('$refresh')->assertDontSeeHtml('wire:poll.5s')->assertSee('তৈরি হয়েছে - এখন ডাউনলোড করা যাবে');
    Livewire::test($listPage)->assertDontSeeHtml('wire:poll.5s');
})->with('documents');

it('keeps polling when the table filter hides every row', function () {
    $exam = pdfProgressExam();
    app(GenerateMarksheetsForExamAction::class)->handle($exam, $this->admin->id);

    Livewire::test(ManageClassMarksheets::class, ['classId' => $exam->class_id])
        ->filterTable('is_generated', true)
        ->assertCountTableRecords(0)
        ->assertSeeHtml('wire:poll.5s');
});

it('shows the progress on the exam\'s Marksheets tab', function () {
    $exam = pdfProgressExam();
    app(GenerateMarksheetsForExamAction::class)->handle($exam, $this->admin->id);

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->assertSeeHtml('wire:poll.5s')
        ->assertSee('0/2');
});

it('shows a failed pdf and stops waiting for it', function (string $documentClass, string $bundleClass, string $generateAction, string $classPage, string $listPage, string $jobClass) {
    $exam = pdfProgressExam();
    app($generateAction)->handle($exam, $this->admin->id);

    [$first, $second] = $documentClass::where('exam_id', $exam->id)->get()->all();
    $second->update($documentClass::generatedAttributes());
    finishPdfProgressDocuments($bundleClass, $exam);

    (new $jobClass($first->id))->failed(new RuntimeException('mPDF error'));

    expect($first->refresh()->hasGenerationFailed())->toBeTrue()
        ->and($this->admin->notifications()->count())->toBe(1)
        ->and($this->admin->notifications()->first()->data['title'])->toContain('তৈরি করা যায়নি');

    Livewire::test($classPage, ['classId' => $exam->class_id])
        ->assertDontSeeHtml('wire:poll.5s')
        ->assertSee('Regenerate');

    app($generateAction)->handle($exam, $this->admin->id);

    if ($documentClass === Marksheet::class) {
        expect($first->refresh()->isGenerating())->toBeTrue();
    }
})->with('documents');

it('marks only the current run\'s combined pdf as failed', function () {
    $exam = pdfProgressExam();
    app(GenerateMarksheetsForExamAction::class)->handle($exam, $this->admin->id);
    app(GenerateAdmitCardsForExamAction::class)->handle($exam, $this->admin->id);

    foreach ([[MarksheetBundle::class, GenerateMarksheetBundlePdfJob::class], [AdmitCardBundle::class, GenerateAdmitCardBundlePdfJob::class]] as [$bundleClass, $jobClass]) {
        $bundle = $bundleClass::where('exam_id', $exam->id)->first();

        (new $jobClass($bundle->id, 'older-token'))->failed(null);
        expect($bundle->refresh()->isGenerating())->toBeTrue();

        (new $jobClass($bundle->id, $bundle->generation_token))->failed(null);
        expect($bundle->refresh()->hasGenerationFailed())->toBeTrue();
    }
});

it('regenerates a failed admit card even when its settings are unchanged', function () {
    $exam = pdfProgressExam();
    app(GenerateAdmitCardsForExamAction::class)->handle($exam, $this->admin->id);

    $failed = AdmitCard::where('exam_id', $exam->id)->first();
    finishPdfProgressDocuments(AdmitCard::class, $exam);
    $failed->refresh()->update(['is_generated' => false, 'failed_at' => now()]);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam, $this->admin->id);

    expect($result)->toMatchArray(['updated' => 1, 'skipped' => 1])
        ->and($failed->refresh()->isGenerating())->toBeTrue();
});

it('does not take an outdated pdf for one being built', function () {
    $exam = pdfProgressExam();
    app(GenerateMarksheetsForExamAction::class)->handle($exam, $this->admin->id);
    finishPdfProgressDocuments(Marksheet::class, $exam);
    finishPdfProgressDocuments(MarksheetBundle::class, $exam);

    app(MarkExamDocumentsOutdatedAction::class)->handle($exam);

    expect(Marksheet::generating()->count())->toBe(0)
        ->and(Marksheet::generationFailed()->count())->toBe(0)
        ->and(MarksheetBundle::generating()->count())->toBe(0);
});

it('counts a pdf whose job was lost as failed after the stale limit', function () {
    $exam = pdfProgressExam();
    app(GenerateMarksheetsForExamAction::class)->handle($exam, $this->admin->id);

    $this->travel(Marksheet::GENERATION_STALE_HOURS + 1)->hours();

    expect(Marksheet::generating()->count())->toBe(0)
        ->and(Marksheet::generationFailed()->count())->toBe(2)
        ->and(Marksheet::first()->hasGenerationFailed())->toBeTrue();
});

it('sends one notification when everything the admin generated is done', function (string $documentClass, string $bundleClass, string $generateAction) {
    $firstExam = pdfProgressExam('Progress Six');
    $secondExam = pdfProgressExam('Progress Seven');
    app($generateAction)->handle($firstExam, $this->admin->id);
    app($generateAction)->handle($secondExam, $this->admin->id);

    $notify = app(NotifyPdfGenerationFinishedAction::class);

    finishPdfProgressDocuments($documentClass, $firstExam);
    finishPdfProgressDocuments($bundleClass, $firstExam);
    $notify->handle($bundleClass, $firstExam->id);
    expect($this->admin->notifications()->count())->toBe(0);

    finishPdfProgressDocuments($documentClass, $secondExam);
    finishPdfProgressDocuments($bundleClass, $secondExam);
    $notify->handle($bundleClass, $secondExam->id);
    $notify->handle($bundleClass, $firstExam->id);

    expect($this->admin->notifications()->count())->toBe(1)
        ->and($this->admin->notifications()->first()->data['body'])->toContain('4টি');
})->with('documents');

it('sends a class teacher to the exam on the teacher panel', function () {
    $exam = pdfProgressExam();
    $teacher = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher->assignRole(UserType::Teacher->roleName());
    TeacherProfile::create(['user_id' => $teacher->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    app(GenerateMarksheetsForExamAction::class)->handle($exam, $teacher->id);
    finishPdfProgressDocuments(Marksheet::class, $exam);
    finishPdfProgressDocuments(MarksheetBundle::class, $exam);
    app(NotifyPdfGenerationFinishedAction::class)->handle(MarksheetBundle::class, $exam->id);

    expect($teacher->notifications()->first()->data['actions'][0]['url'])->toContain("/teacher/exams/{$exam->id}");
});
