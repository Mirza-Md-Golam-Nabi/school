<?php

use App\Actions\GenerateAdmitCardsForExamAction;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Jobs\GenerateAdmitCardPdfJob;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function createAdmitCardTestStudent(int $classId, StudentStatus $status = StudentStatus::Active): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => random_int(1, 100000),
        'current_class_id' => $classId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => $status,
    ]);
}

function createAdmitCardTestExam(int $classId): Exam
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

it('creates an admit card for every active student in the exam class and dispatches a generation job', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class One', 'order' => 1]);
    $exam = createAdmitCardTestExam($class->id);

    $student1 = createAdmitCardTestStudent($class->id);
    $student2 = createAdmitCardTestStudent($class->id);
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam, $admin->id);

    expect($result)->toBe(['created' => 2, 'updated' => 0, 'skipped' => 0, 'without_routine' => false]);

    $card1 = AdmitCard::where('student_id', $student1->id)->where('exam_id', $exam->id)->first();

    expect($card1)->not->toBeNull()
        ->and($card1->generated_by)->toBe($admin->id)
        ->and($card1->is_generated)->toBeFalse();

    expect(AdmitCard::where('student_id', $student2->id)->where('exam_id', $exam->id)->exists())->toBeTrue();

    Queue::assertPushed(GenerateAdmitCardPdfJob::class, 2);
});

it('defaults the page size to A4 and honours a custom page size', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class Default Size', 'order' => 1]);
    $exam = createAdmitCardTestExam($class->id);
    $student = createAdmitCardTestStudent($class->id);

    app(GenerateAdmitCardsForExamAction::class)->handle($exam);

    $card = AdmitCard::where('student_id', $student->id)->where('exam_id', $exam->id)->first();

    expect($card->page_size)->toBe('A4');

    $otherClass = Classes::create(['name' => 'Class Custom Size', 'order' => 2]);
    $otherExam = createAdmitCardTestExam($otherClass->id);
    $otherStudent = createAdmitCardTestStudent($otherClass->id);

    app(GenerateAdmitCardsForExamAction::class)->handle($otherExam, pageSize: 'A5');

    $otherCard = AdmitCard::where('student_id', $otherStudent->id)->where('exam_id', $otherExam->id)->first();

    expect($otherCard->page_size)->toBe('A5');
});

it('skips students outside the exam class and inactive students', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class Two', 'order' => 2]);
    $otherClass = Classes::create(['name' => 'Class Three', 'order' => 3]);
    $exam = createAdmitCardTestExam($class->id);

    createAdmitCardTestStudent($class->id);
    createAdmitCardTestStudent($otherClass->id);
    createAdmitCardTestStudent($class->id, StudentStatus::Graduated);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam);

    expect($result)->toBe(['created' => 1, 'updated' => 0, 'skipped' => 0, 'without_routine' => false]);

    Queue::assertPushed(GenerateAdmitCardPdfJob::class, 1);
});

it('skips students who already have an admit card for the exam and does not redispatch', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class Four', 'order' => 4]);
    $exam = createAdmitCardTestExam($class->id);
    $student = createAdmitCardTestStudent($class->id);

    AdmitCard::create(['student_id' => $student->id, 'exam_id' => $exam->id]);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam);

    expect($result)->toBe(['created' => 0, 'updated' => 0, 'skipped' => 1, 'without_routine' => false])
        ->and(AdmitCard::where('student_id', $student->id)->where('exam_id', $exam->id)->count())->toBe(1);

    Queue::assertNotPushed(GenerateAdmitCardPdfJob::class);
});

it('deletes the class\'s admit cards of other exams so each student keeps only one card', function () {
    Queue::fake();
    Storage::fake('local');

    $class = Classes::create(['name' => 'Class Five', 'order' => 5]);
    $otherClass = Classes::create(['name' => 'Class Six', 'order' => 6]);
    $oldExam = createAdmitCardTestExam($class->id);
    $newExam = createAdmitCardTestExam($class->id);
    $otherClassExam = createAdmitCardTestExam($otherClass->id);

    $student = createAdmitCardTestStudent($class->id);
    $otherClassStudent = createAdmitCardTestStudent($otherClass->id);

    Storage::disk('local')->put('admit-cards/old.pdf', 'pdf');
    $oldCard = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $oldExam->id, 'file_path' => 'admit-cards/old.pdf', 'is_generated' => true]);
    $otherClassCard = AdmitCard::create(['student_id' => $otherClassStudent->id, 'exam_id' => $otherClassExam->id]);

    app(GenerateAdmitCardsForExamAction::class)->handle($newExam);

    expect(AdmitCard::find($oldCard->id))->toBeNull()
        ->and(AdmitCard::where('student_id', $student->id)->pluck('exam_id')->all())->toBe([$newExam->id])
        ->and(AdmitCard::find($otherClassCard->id))->not->toBeNull();

    Storage::disk('local')->assertMissing('admit-cards/old.pdf');
});

it('regenerates an existing admit card in place when only the page size changes', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class Page Size Switch', 'order' => 7]);
    $exam = createAdmitCardTestExam($class->id);
    $student = createAdmitCardTestStudent($class->id);

    $card = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $exam->id, 'page_size' => 'A4', 'is_generated' => true]);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam, pageSize: 'A5');

    expect($result)->toBe(['created' => 0, 'updated' => 1, 'skipped' => 0, 'without_routine' => false])
        ->and($card->fresh()->page_size)->toBe('A5')
        ->and($card->fresh()->is_generated)->toBeFalse()
        ->and(AdmitCard::where('student_id', $student->id)->count())->toBe(1);

    Queue::assertPushed(GenerateAdmitCardPdfJob::class, fn (GenerateAdmitCardPdfJob $job): bool => $job->admitCardId === $card->id);
});

it('regenerates every existing admit card in place when forced, even with unchanged settings', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class Force Regenerate', 'order' => 8]);
    $exam = createAdmitCardTestExam($class->id);
    $student = createAdmitCardTestStudent($class->id);
    $newStudent = createAdmitCardTestStudent($class->id);

    $card = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $exam->id, 'is_generated' => true]);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam, force: true);

    expect($result)->toBe(['created' => 1, 'updated' => 1, 'skipped' => 0, 'without_routine' => false])
        ->and($card->fresh()->is_generated)->toBeFalse()
        ->and(AdmitCard::where('student_id', $student->id)->count())->toBe(1)
        ->and(AdmitCard::where('student_id', $newStudent->id)->count())->toBe(1);

    Queue::assertPushed(GenerateAdmitCardPdfJob::class, 2);
});
