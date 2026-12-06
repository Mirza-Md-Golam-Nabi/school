<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\Marksheets\Pages\ManageClassMarksheets;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeClassMarksheetsTableStudent(int $classId, int $rollNo, string $name): StudentProfile
{
    $user = User::factory()->create(['name' => $name, 'user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => $rollNo,
        'current_class_id' => $classId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeClassMarksheetsTableExam(int $classId, string $examTypeName): Exam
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

it('lists exam names in the exam filter for exams that have marksheets in this class', function () {
    $class = Classes::create(['name' => 'Marksheet Filter Class', 'order' => 1]);
    $otherClass = Classes::create(['name' => 'Marksheet Filter Other Class', 'order' => 2]);

    $halfYearly = makeClassMarksheetsTableExam($class->id, 'Half Yearly');
    $annual = makeClassMarksheetsTableExam($class->id, 'Annual');
    $otherClassExam = makeClassMarksheetsTableExam($otherClass->id, 'Test Exam');
    $examWithoutMarksheets = makeClassMarksheetsTableExam($class->id, 'Pre Test');

    $student = makeClassMarksheetsTableStudent($class->id, 1, 'Rahim');
    $otherStudent = makeClassMarksheetsTableStudent($otherClass->id, 2, 'Karim');

    Marksheet::create(['student_id' => $student->id, 'exam_id' => $halfYearly->id]);
    Marksheet::create(['student_id' => $student->id, 'exam_id' => $annual->id]);
    Marksheet::create(['student_id' => $otherStudent->id, 'exam_id' => $otherClassExam->id]);

    $options = Livewire::test(ManageClassMarksheets::class, ['classId' => $class->id])
        ->instance()
        ->getTable()
        ->getFilter('exam_id')
        ->getOptions();

    expect($options)
        ->toHaveKeys([$halfYearly->id, $annual->id])
        ->not->toHaveKey($otherClassExam->id)
        ->not->toHaveKey($examWithoutMarksheets->id)
        ->and($options[$halfYearly->id])->toStartWith('Half Yearly - ');
});

it('filters marksheets by the selected exam', function () {
    $class = Classes::create(['name' => 'Marksheet Exam Filter Class', 'order' => 1]);
    $halfYearly = makeClassMarksheetsTableExam($class->id, 'Half Yearly');
    $annual = makeClassMarksheetsTableExam($class->id, 'Annual');
    $student = makeClassMarksheetsTableStudent($class->id, 1, 'Rahim');

    $halfYearlyMarksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $halfYearly->id]);
    $annualMarksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $annual->id]);

    Livewire::test(ManageClassMarksheets::class, ['classId' => $class->id])
        ->filterTable('exam_id', $annual->id)
        ->assertCanSeeTableRecords([$annualMarksheet])
        ->assertCanNotSeeTableRecords([$halfYearlyMarksheet]);
});

it('searches marksheets by student roll number as well as name', function () {
    $class = Classes::create(['name' => 'Marksheet Search Class', 'order' => 1]);
    $exam = makeClassMarksheetsTableExam($class->id, 'Half Yearly');

    $rahim = Marksheet::create(['student_id' => makeClassMarksheetsTableStudent($class->id, 7, 'Rahim')->id, 'exam_id' => $exam->id]);
    $karim = Marksheet::create(['student_id' => makeClassMarksheetsTableStudent($class->id, 23, 'Karim')->id, 'exam_id' => $exam->id]);

    Livewire::test(ManageClassMarksheets::class, ['classId' => $class->id])
        ->searchTable('23')
        ->assertCanSeeTableRecords([$karim])
        ->assertCanNotSeeTableRecords([$rahim])
        ->searchTable('Rahim')
        ->assertCanSeeTableRecords([$rahim])
        ->assertCanNotSeeTableRecords([$karim]);
});
