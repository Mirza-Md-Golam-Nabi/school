<?php

use App\Enums\AdmitCardDesign;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Jobs\GenerateAdmitCardPdfJob;
use App\Models\AdmitCard;
use App\Models\AdmitCardBundle;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function moveSimpleAdmitCardsMigration(): Migration
{
    return require database_path('migrations/2026_12_06_210117_move_simple_admit_cards_to_compact.php');
}

function makeMoveSimpleAdmitCardsTestExam(Classes $class): Exam
{
    $examType = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);

    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
    ]);
}

function makeMoveSimpleAdmitCardsTestStudent(Classes $class): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => random_int(1, 100000),
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeMoveSimpleAdmitCardsTestCard(Classes $class, Exam $exam, string $design): AdmitCard
{
    $admitCard = AdmitCard::create(['student_id' => makeMoveSimpleAdmitCardsTestStudent($class)->id, 'exam_id' => $exam->id, 'is_generated' => true]);

    // Raw update: 'simple' is no longer an AdmitCardDesign case, so it cannot go through the enum cast.
    AdmitCard::whereKey($admitCard->id)->update(['design' => $design]);

    return $admitCard;
}

it('moves simple admit cards to compact and queues them to be generated again', function () {
    Queue::fake();

    $class = Classes::create(['name' => 'Class Simple Move', 'order' => 1]);
    $simpleExam = makeMoveSimpleAdmitCardsTestExam($class);
    $otherExam = makeMoveSimpleAdmitCardsTestExam($class);

    $simpleCard = makeMoveSimpleAdmitCardsTestCard($class, $simpleExam, 'simple');
    $routineCard = makeMoveSimpleAdmitCardsTestCard($class, $otherExam, 'with_routine');

    $simpleExamBundle = AdmitCardBundle::create(['exam_id' => $simpleExam->id, 'card_count' => 1, 'is_generated' => true]);
    $otherExamBundle = AdmitCardBundle::create(['exam_id' => $otherExam->id, 'card_count' => 1, 'is_generated' => true]);

    moveSimpleAdmitCardsMigration()->up();

    expect($simpleCard->fresh())
        ->design->toBe(AdmitCardDesign::Compact)
        ->is_generated->toBeFalse()
        ->and($routineCard->fresh())
        ->design->toBe(AdmitCardDesign::WithRoutine)
        ->is_generated->toBeTrue()
        ->and($simpleExamBundle->fresh()->is_generated)->toBeFalse()
        ->and($otherExamBundle->fresh()->is_generated)->toBeTrue();

    Queue::assertPushed(GenerateAdmitCardPdfJob::class, 1);
    Queue::assertPushed(GenerateAdmitCardPdfJob::class, fn (GenerateAdmitCardPdfJob $job): bool => $job->admitCardId === $simpleCard->id);
});

it('gives new admit cards the compact design by default', function () {
    $class = Classes::create(['name' => 'Class Default Design', 'order' => 1]);
    $exam = makeMoveSimpleAdmitCardsTestExam($class);

    $newCard = AdmitCard::create(['student_id' => makeMoveSimpleAdmitCardsTestStudent($class)->id, 'exam_id' => $exam->id]);

    expect($newCard->fresh()->design)->toBe(AdmitCardDesign::Compact);
});
