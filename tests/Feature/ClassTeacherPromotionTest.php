<?php

use App\Enums\ClassLevel;
use App\Enums\Gender;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\BulkPromoteStudentsForClass;
use App\Filament\Pages\PromoteStudentsForClass;
use App\Filament\Teacher\Pages\PromoteIntoMyClass;
use App\Filament\Teacher\Pages\TeacherBulkPromoteStudentsForClass;
use App\Filament\Teacher\Pages\TeacherPromoteStudentsForClass;
use App\Models\Classes;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\Permission;
use App\Models\Section;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\ClassTeacherPromotion;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');

    $this->year = (int) now()->year;
    $this->class7 = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true]);
    $this->class8 = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->class9 = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
});

function promotionTestTeacher(array $permissions = ['class_teacher_promote_students']): TeacherProfile
{
    return createInvoiceTestTeacher('Class Nine Teacher', $permissions);
}

function promotionTestStudent(Classes $class, int $roll, int $sessionYear, ?Section $section = null): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student])->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'current_section_id' => $section?->id,
        'session_year' => $sessionYear,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

it('gives the class teacher of class 9 the class right below as the class to promote from', function () {
    $teacher = promotionTestTeacher();
    $this->class9->update(['class_teacher_id' => $teacher->id]);

    $targets = ClassTeacherPromotion::targetsFor($teacher->user);

    expect($targets)->toHaveCount(1)
        ->and($targets->first()['source']->id)->toBe($this->class8->id)
        ->and($targets->first()['target']->id)->toBe($this->class9->id)
        ->and($targets->first()['section_ids'])->toBeNull();
});

it('gives nothing without the permission, to the lowest class, or across into college', function () {
    $teacher = promotionTestTeacher([]);
    $this->class9->update(['class_teacher_id' => $teacher->id]);

    expect(ClassTeacherPromotion::targetsFor($teacher->user))->toBeEmpty();

    $lowestTeacher = createInvoiceTestTeacher('Lowest', ['class_teacher_promote_students']);
    $this->class7->update(['class_teacher_id' => $lowestTeacher->id]);

    expect(ClassTeacherPromotion::targetsFor($lowestTeacher->user))->toBeEmpty();

    $collegeTeacher = createInvoiceTestTeacher('College', ['class_teacher_promote_students']);
    Classes::create(['name' => 'Class 11', 'order' => 11, 'is_active' => true, 'level' => ClassLevel::College, 'class_teacher_id' => $collegeTeacher->id]);

    expect(ClassTeacherPromotion::targetsFor($collegeTeacher->user))->toBeEmpty();
});

it('limits a section class teacher to their own section', function () {
    $teacher = promotionTestTeacher();
    $sectionA = Section::create(['class_id' => $this->class9->id, 'name' => 'A', 'class_teacher_id' => $teacher->id, 'is_active' => true]);
    Section::create(['class_id' => $this->class9->id, 'name' => 'B', 'is_active' => true]);

    $target = ClassTeacherPromotion::targetsFor($teacher->user)->first();

    expect($target['source']->id)->toBe($this->class8->id)
        ->and($target['section_ids'])->toBe([$sectionA->id]);
});

it('shows the promote menu only to a class teacher with the permission', function () {
    $teacher = promotionTestTeacher();
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    $this->actingAs($teacher->user);

    expect(PromoteIntoMyClass::canAccess())->toBeTrue();

    $other = promotionTestTeacher([]);
    $this->class8->update(['class_teacher_id' => $other->id]);
    $this->actingAs($other->user);

    expect(PromoteIntoMyClass::canAccess())->toBeFalse();
});

it('lets the class 9 teacher promote a class 8 student into class 9 only', function () {
    $teacher = promotionTestTeacher();
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    $student = promotionTestStudent($this->class8, 4, $this->year);
    $this->actingAs($teacher->user);

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->assertCanSeeTableRecords([$student])
        ->callAction(TestAction::make('promote')->table($student), [
            'status' => PromotionStatus::Promoted->value,
            'class_id' => $this->class9->id,
            'roll_no' => 2,
        ])
        ->assertHasNoActionErrors();

    expect($student->fresh()->current_class_id)->toBe($this->class9->id)
        ->and($student->fresh()->session_year)->toBe($this->year + 1);
});

it('refuses a tampered promotion into another class', function () {
    $teacher = promotionTestTeacher();
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    $student = promotionTestStudent($this->class8, 4, $this->year);
    $this->actingAs($teacher->user);

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->callAction(TestAction::make('promote')->table($student), [
            'status' => PromotionStatus::Repeated->value,
            'class_id' => $this->class8->id,
            'roll_no' => 2,
        ]);

    expect($student->fresh()->current_class_id)->toBe($this->class8->id)
        ->and($student->fresh()->session_year)->toBe($this->year);
});

it('does not open another class page for the teacher', function () {
    $teacher = promotionTestTeacher();
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    $this->actingAs($teacher->user);

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class7->id, 'year' => $this->year])
        ->assertForbidden();
});

it('makes a section teacher pick their own section', function () {
    $teacher = promotionTestTeacher();
    $sectionA = Section::create(['class_id' => $this->class9->id, 'name' => 'A', 'class_teacher_id' => $teacher->id, 'is_active' => true]);
    $sectionB = Section::create(['class_id' => $this->class9->id, 'name' => 'B', 'is_active' => true]);
    $student = promotionTestStudent($this->class8, 4, $this->year);
    $this->actingAs($teacher->user);

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->callAction(TestAction::make('promote')->table($student), [
            'status' => PromotionStatus::Promoted->value,
            'class_id' => $this->class9->id,
            'section_id' => $sectionB->id,
            'roll_no' => 2,
        ]);

    expect($student->fresh()->current_class_id)->toBe($this->class8->id);

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->callAction(TestAction::make('promote')->table($student), [
            'status' => PromotionStatus::Promoted->value,
            'class_id' => $this->class9->id,
            'section_id' => $sectionA->id,
            'roll_no' => 2,
        ])
        ->assertHasNoActionErrors();

    expect($student->fresh()->current_section_id)->toBe($sectionA->id);
});

it('hides the fee part from a teacher who may not collect fees', function () {
    $teacher = promotionTestTeacher();
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    $student = promotionTestStudent($this->class8, 4, $this->year);
    $sessionFee = FeeType::create(['name' => 'Session Fee', 'is_monthly' => false, 'is_active' => true]);
    FeeStructure::create(['class_id' => $this->class9->id, 'fee_type_id' => $sessionFee->id, 'amount' => 900, 'session_year' => $this->year + 1, 'is_active' => true]);
    $this->actingAs($teacher->user);

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->mountAction(TestAction::make('promote')->table($student))
        ->assertSchemaComponentHidden('fee_structure_ids');

    $teacher->user->givePermissionTo(Permission::firstOrCreate(['name' => 'create_fee_payments', 'guard_name' => 'web']));

    Livewire::test(TeacherPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->mountAction(TestAction::make('promote')->table($student))
        ->assertSchemaComponentVisible('fee_structure_ids');
});

it('bulk promotes only the ticked students for a section teacher', function () {
    $teacher = promotionTestTeacher();
    $sectionA = Section::create(['class_id' => $this->class9->id, 'name' => 'A', 'class_teacher_id' => $teacher->id, 'is_active' => true]);
    Section::create(['class_id' => $this->class9->id, 'name' => 'B', 'is_active' => true]);
    $ticked = promotionTestStudent($this->class8, 1, $this->year);
    $left = promotionTestStudent($this->class8, 2, $this->year);
    $this->actingAs($teacher->user);

    $page = Livewire::test(TeacherBulkPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year]);

    expect($page->get('promotions')[$ticked->id]['status'])->toBe(BulkPromoteStudentsForClass::SKIP_STATUS)
        ->and($page->get('promotions')[$ticked->id]['section_id'])->toBe($sectionA->id);

    $page->set("promotions.{$ticked->id}.status", PromotionStatus::Promoted->value)
        ->set("promotions.{$ticked->id}.roll_no", 1)
        ->call('promote');

    expect($ticked->fresh()->current_class_id)->toBe($this->class9->id)
        ->and($ticked->fresh()->current_section_id)->toBe($sectionA->id)
        ->and($left->fresh()->current_class_id)->toBe($this->class8->id);
});

it('makes the chosen invoices for every student promoted in bulk', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    Filament::setCurrentPanel('admin');

    $first = promotionTestStudent($this->class8, 1, $this->year);
    $second = promotionTestStudent($this->class8, 2, $this->year);
    $sessionFee = FeeType::create(['name' => 'Session Fee', 'is_monthly' => false, 'is_active' => true]);
    $tuition = FeeType::create(['name' => 'Tuition Fee', 'is_monthly' => true, 'is_active' => true]);
    $sessionStructure = FeeStructure::create(['class_id' => $this->class9->id, 'fee_type_id' => $sessionFee->id, 'amount' => 900, 'session_year' => $this->year + 1, 'is_active' => true]);
    $tuitionStructure = FeeStructure::create(['class_id' => $this->class9->id, 'fee_type_id' => $tuition->id, 'amount' => 500, 'session_year' => $this->year + 1, 'is_active' => true]);

    Livewire::test(BulkPromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->set("promotions.{$first->id}.roll_no", 1)
        ->set("promotions.{$second->id}.roll_no", 2)
        ->set('invoiceStructureIds', [(string) $sessionStructure->id, (string) $tuitionStructure->id])
        ->set('invoiceMonths', ['1'])
        ->call('promote');

    foreach ([$first, $second] as $student) {
        $invoices = StudentFeeInvoice::where('student_id', $student->id)->get();

        expect($invoices)->toHaveCount(2)
            ->and($invoices->pluck('year')->unique()->all())->toBe([$this->year + 1])
            ->and($invoices->firstWhere('fee_type_id', $tuition->id)->month)->toBe(1)
            ->and($student->fresh()->current_class_id)->toBe($this->class9->id);
    }
});

it('warns on the promote page when the new class has no fee structure for the new session', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    Filament::setCurrentPanel('admin');
    promotionTestStudent($this->class8, 1, $this->year);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->assertSee('সেশনের কোনো active Fee Structure নেই');

    $sessionFee = FeeType::create(['name' => 'Session Fee', 'is_monthly' => false, 'is_active' => true]);
    FeeStructure::create(['class_id' => $this->class9->id, 'fee_type_id' => $sessionFee->id, 'amount' => 900, 'session_year' => $this->year + 1, 'is_active' => true]);

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $this->class8->id, 'year' => $this->year])
        ->assertDontSee('সেশনের কোনো active Fee Structure নেই');
});
