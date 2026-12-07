<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\AdmitCards\Pages\ManageClassAdmitCards;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeClassAdmitCardsTableStudent(int $classId, int $rollNo): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => $rollNo,
        'current_class_id' => $classId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeClassAdmitCardsTableExam(int $classId, string $examTypeName): Exam
{
    $examType = ExamType::create(['name' => $examTypeName, 'is_active' => true]);

    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $classId,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
    ]);
}

beforeEach(function () {
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

it('lists exam names in the exam filter for exams that have admit cards in this class', function () {
    $class = Classes::create(['name' => 'Admit Card Filter Class', 'order' => 1]);
    $otherClass = Classes::create(['name' => 'Admit Card Filter Other Class', 'order' => 2]);

    $halfYearly = makeClassAdmitCardsTableExam($class->id, 'Half Yearly');
    $annual = makeClassAdmitCardsTableExam($class->id, 'Annual');
    $otherClassExam = makeClassAdmitCardsTableExam($otherClass->id, 'Test Exam');
    $examWithoutAdmitCards = makeClassAdmitCardsTableExam($class->id, 'Pre Test');

    $student = makeClassAdmitCardsTableStudent($class->id, 1);
    $otherStudent = makeClassAdmitCardsTableStudent($otherClass->id, 2);

    AdmitCard::create(['student_id' => $student->id, 'exam_id' => $halfYearly->id]);
    AdmitCard::create(['student_id' => $student->id, 'exam_id' => $annual->id]);
    AdmitCard::create(['student_id' => $otherStudent->id, 'exam_id' => $otherClassExam->id]);

    $options = Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->instance()
        ->getTable()
        ->getFilter('exam_id')
        ->getOptions();

    expect($options)
        ->toHaveKeys([$halfYearly->id, $annual->id])
        ->not->toHaveKey($otherClassExam->id)
        ->not->toHaveKey($examWithoutAdmitCards->id)
        ->and($options[$halfYearly->id])->toStartWith('Half Yearly - ');
});

it('filters admit cards by the selected exam', function () {
    $class = Classes::create(['name' => 'Admit Card Exam Filter Class', 'order' => 1]);
    $halfYearly = makeClassAdmitCardsTableExam($class->id, 'Half Yearly');
    $annual = makeClassAdmitCardsTableExam($class->id, 'Annual');
    $student = makeClassAdmitCardsTableStudent($class->id, 1);

    $halfYearlyAdmitCard = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $halfYearly->id]);
    $annualAdmitCard = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $annual->id]);

    Livewire::test(ManageClassAdmitCards::class, ['classId' => $class->id])
        ->filterTable('exam_id', $annual->id)
        ->assertCanSeeTableRecords([$annualAdmitCard])
        ->assertCanNotSeeTableRecords([$halfYearlyAdmitCard]);
});
