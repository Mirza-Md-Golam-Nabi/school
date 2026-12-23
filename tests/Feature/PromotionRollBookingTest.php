<?php

use App\Enums\BookedRollAction;
use App\Enums\ExamConfigType;
use App\Enums\Gender;
use App\Enums\PromotionRollPolicy;
use App\Enums\PromotionRollScope;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\BulkPromoteStudentsForClass;
use App\Filament\Pages\PromoteStudentsForClass;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\Group;
use App\Models\Section;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

/**
 * @param  array<string, mixed>  $settings
 */
function rollBookingClass(string $name, int $order, array $settings = []): Classes
{
    return Classes::create(['name' => $name, 'order' => $order, 'is_active' => true, ...$settings]);
}

function rollBookingStudent(Classes $class, int $rollNo, int $sessionYear, string $name, ?Section $section = null): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['name' => $name, 'user_type' => UserType::Student])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_section_id' => $section?->id,
        'session_year' => $sessionYear,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

/**
 * Saves the class's Main exam ranking: each row is [student, class rank, gpa, section rank]
 * (a GPA of 0 is a fail).
 *
 * @param  list<array{0: StudentProfile, 1: int, 2: float, 3?: int}>  $rows
 */
function rollBookingRank(Classes $class, int $sessionYear, array $rows): void
{
    $examType = ExamType::create(['name' => 'Final '.str()->random(4), 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $examType->id, 'type' => ExamConfigType::Main]);

    $exam = Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => $sessionYear,
        'start_date' => "{$sessionYear}-11-01",
        'end_date' => "{$sessionYear}-11-10",
    ]);

    foreach ($rows as $row) {
        StudentMeritRanking::create([
            'exam_id' => $exam->id,
            'student_id' => $row[0]->id,
            'class_id' => $class->id,
            'section_id' => $row[0]->current_section_id,
            'gpa' => $row[2],
            'class_rank' => $row[1],
            'section_rank' => $row[3] ?? null,
        ]);
    }
}

/**
 * Class 8 (merit then serial) with two passed and two failed students, and Class 9.
 *
 * @param  array<string, mixed>  $settings
 * @return array{from: Classes, to: Classes, passed1: StudentProfile, passed2: StudentProfile, failed1: StudentProfile, failed2: StudentProfile}
 */
function rollBookingSetup(array $settings = []): array
{
    $from = rollBookingClass('Class 8', 8, ['promotion_roll_policy' => PromotionRollPolicy::MeritThenSerial, ...$settings]);
    $to = rollBookingClass('Class 9', 9);

    $passed1 = rollBookingStudent($from, 1, 2026, 'Rahim');
    $passed2 = rollBookingStudent($from, 2, 2026, 'Karim');
    $failed1 = rollBookingStudent($from, 3, 2026, 'Salam');
    $failed2 = rollBookingStudent($from, 4, 2026, 'Jamal');

    rollBookingRank($from, 2026, [[$passed1, 1, 5.0], [$passed2, 2, 4.5], [$failed1, 3, 0.0], [$failed2, 4, 0.0]]);

    return compact('from', 'to', 'passed1', 'passed2', 'failed1', 'failed2');
}

it('locks a passed student to the merit rank and keeps it even if another roll is sent', function () {
    ['from' => $from, 'to' => $to, 'passed2' => $passed2] = rollBookingSetup();

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($passed2))
        ->assertSchemaStateSet(['roll_no' => 2])
        ->assertMountedActionModalSee('Pass · GPA 4.50 · Class rank 2')
        ->setActionData(['roll_no' => 9])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($passed2->fresh())
        ->current_class_id->toBe($to->id)
        ->roll_no->toBe(2);
});

it('gives failed students the next free roll after the rolls kept for passed students, in the order they come', function () {
    ['from' => $from, 'to' => $to, 'failed1' => $failed1, 'failed2' => $failed2] = rollBookingSetup();

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($failed2))
        ->assertSchemaStateSet(['roll_no' => 3])
        ->assertMountedActionModalSee('2 পর্যন্ত বুক হয়েছে → পরের রোল: 3')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($failed1))
        ->assertSchemaStateSet(['roll_no' => 4])
        ->assertMountedActionModalSee('3 পর্যন্ত বুক হয়েছে → পরের রোল: 4');

    expect($failed2->fresh()->roll_no)->toBe(3)
        ->and($failed2->fresh()->current_class_id)->toBe($to->id);
});

it('refuses a roll kept for passed students or already given, when booked rolls are blocked', function () {
    ['from' => $from, 'failed1' => $failed1, 'failed2' => $failed2] = rollBookingSetup();

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->callAction(TestAction::make('promote')->table($failed1), ['roll_no' => 1])
        ->assertHasActionErrors(['roll_no']);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->callAction(TestAction::make('promote')->table($failed1), ['roll_no' => 3])
        ->assertHasNoActionErrors();

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->callAction(TestAction::make('promote')->table($failed2), ['roll_no' => 3])
        ->assertHasActionErrors(['roll_no']);

    expect($failed2->fresh()->current_class_id)->toBe($from->id);
});

it('only warns about a booked roll when the class is set to warn', function () {
    ['from' => $from, 'to' => $to, 'failed1' => $failed1] = rollBookingSetup(['promotion_booked_roll_action' => BookedRollAction::Warn]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->callAction(TestAction::make('promote')->table($failed1), ['roll_no' => 1])
        ->assertHasNoActionErrors()
        ->assertNotified('বুক করা রোল দেওয়া হয়েছে');

    expect($failed1->fresh())
        ->current_class_id->toBe($to->id)
        ->roll_no->toBe(1);
});

it('lets a passed student roll be changed when the class allows it', function () {
    ['from' => $from, 'passed1' => $passed1] = rollBookingSetup(['promotion_passed_roll_editable' => true]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->callAction(TestAction::make('promote')->table($passed1), ['roll_no' => 7])
        ->assertHasNoActionErrors();

    expect($passed1->fresh()->roll_no)->toBe(7);
});

it('leaves a repeating student roll empty when the class does not give it the next free roll', function () {
    ['from' => $from, 'failed1' => $failed1] = rollBookingSetup(['promotion_repeat_next_roll' => false]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($failed1))
        ->fillForm(['status' => PromotionStatus::Repeated->value])
        ->assertSchemaStateSet(['class_id' => $from->id, 'roll_no' => null]);
});

it('counts rolls per section when the new class numbers them per section', function () {
    $from = rollBookingClass('Class 7', 7, ['promotion_roll_policy' => PromotionRollPolicy::MeritThenSerial, 'promotion_roll_scope' => PromotionRollScope::Section, 'has_section' => true]);
    $to = rollBookingClass('Class 8', 8, ['has_section' => true]);
    $fromA = Section::create(['class_id' => $from->id, 'name' => 'A', 'is_active' => true]);
    $fromB = Section::create(['class_id' => $from->id, 'name' => 'B', 'is_active' => true]);
    $toA = Section::create(['class_id' => $to->id, 'name' => 'A', 'is_active' => true]);
    Section::create(['class_id' => $to->id, 'name' => 'B', 'is_active' => true]);

    $passedA = rollBookingStudent($from, 1, 2026, 'Rahim', $fromA);
    $passedB = rollBookingStudent($from, 1, 2026, 'Karim', $fromB);
    $failedA = rollBookingStudent($from, 2, 2026, 'Salam', $fromA);

    rollBookingRank($from, 2026, [[$passedA, 2, 4.0, 1], [$passedB, 1, 5.0, 1], [$failedA, 3, 0.0, 2]]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($passedA))
        ->assertSchemaStateSet(['section_id' => $toA->id, 'roll_no' => 1]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($failedA))
        ->assertSchemaStateSet(['section_id' => $toA->id, 'roll_no' => 2]);
});

it('counts the whole class when the new class has no sections', function () {
    $from = rollBookingClass('Class 8', 8, ['promotion_roll_policy' => PromotionRollPolicy::MeritThenSerial, 'promotion_roll_scope' => PromotionRollScope::Section, 'has_section' => true]);
    rollBookingClass('Class 9', 9);
    $fromA = Section::create(['class_id' => $from->id, 'name' => 'A', 'is_active' => true]);
    $fromB = Section::create(['class_id' => $from->id, 'name' => 'B', 'is_active' => true]);

    $passedA = rollBookingStudent($from, 1, 2026, 'Rahim', $fromA);
    $passedB = rollBookingStudent($from, 1, 2026, 'Karim', $fromB);
    rollBookingRank($from, 2026, [[$passedA, 2, 4.0, 1], [$passedB, 1, 5.0, 1]]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->mountAction(TestAction::make('promote')->table($passedA))
        ->assertSchemaStateSet(['roll_no' => 2]);
});

it('renumbers each group of the new class: passed students by merit, then the rest in roll order', function () {
    $from = rollBookingClass('Class 8', 8, ['promotion_roll_policy' => PromotionRollPolicy::MeritThenSerial, 'promotion_roll_scope' => PromotionRollScope::Group]);
    $to = rollBookingClass('Class 9', 9, ['has_group' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $arts = Group::create(['name' => 'Arts', 'is_active' => true]);

    $passed1 = rollBookingStudent($from, 1, 2026, 'Rahim');
    $passed2 = rollBookingStudent($from, 2, 2026, 'Karim');
    $passed3 = rollBookingStudent($from, 3, 2026, 'Salma');
    $failed = rollBookingStudent($from, 4, 2026, 'Jamal');
    rollBookingRank($from, 2026, [[$passed1, 1, 5.0], [$passed2, 2, 4.8], [$passed3, 3, 4.0], [$failed, 4, 0.0]]);

    // Promoted with provisional class-wide rolls.
    $passed1->update(['current_class_id' => $to->id, 'session_year' => 2027, 'current_group_id' => $arts->id, 'roll_no' => 1]);
    $passed2->update(['current_class_id' => $to->id, 'session_year' => 2027, 'current_group_id' => $science->id, 'roll_no' => 2]);
    $passed3->update(['current_class_id' => $to->id, 'session_year' => 2027, 'current_group_id' => $science->id, 'roll_no' => 3]);
    $failed->update(['current_class_id' => $to->id, 'session_year' => 2027, 'current_group_id' => $science->id, 'roll_no' => 5]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->callAction('renumberRollsByGroup')
        ->assertNotified();

    expect($passed1->fresh()->roll_no)->toBe(1)
        ->and($passed2->fresh()->roll_no)->toBe(1)
        ->and($passed3->fresh()->roll_no)->toBe(2)
        ->and($failed->fresh()->roll_no)->toBe(3);
});

it('fills bulk promote with merit rolls for passed students and the next free rolls for the rest', function () {
    ['from' => $from, 'to' => $to, 'passed1' => $passed1, 'passed2' => $passed2, 'failed1' => $failed1, 'failed2' => $failed2] = rollBookingSetup();
    rollBookingStudent($to, 3, 2027, 'Already In Class 9');

    Livewire::test(BulkPromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->assertSet('booksRolls', true)
        ->assertSet("promotions.{$passed1->id}.roll_no", 1)
        ->assertSet("promotions.{$passed2->id}.roll_no", 2)
        ->assertSet("promotions.{$failed1->id}.roll_no", 4)
        ->assertSet("promotions.{$failed2->id}.roll_no", 5)
        ->assertSet("lockedRolls.{$passed1->id}", 1)
        ->set("promotions.{$passed1->id}.roll_no", 8)
        ->call('promote')
        ->assertNotNotified('বুক করা রোল দেওয়া যাবে না');

    expect($passed1->fresh()->roll_no)->toBe(1)
        ->and($failed2->fresh()->roll_no)->toBe(5);
});

it('stops bulk promote when two students are given the same booked roll', function () {
    ['from' => $from, 'failed1' => $failed1, 'failed2' => $failed2] = rollBookingSetup();

    Livewire::test(BulkPromoteStudentsForClass::class, ['classId' => $from->id, 'year' => 2026])
        ->set("promotions.{$failed2->id}.roll_no", 3)
        ->call('promote')
        ->assertNotified('বুক করা রোল দেওয়া যাবে না');

    expect($failed1->fresh()->current_class_id)->toBe($from->id);
});
