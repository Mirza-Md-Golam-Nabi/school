<?php

use App\Actions\WaiveFeeInvoiceAction;
use App\Enums\FeeDiscountType;
use App\Enums\InvoiceStatus;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use App\Filament\Teacher\Resources\FeeStructures\Pages\CreateFeeStructure;
use App\Filament\Teacher\Resources\FeeStructures\Pages\ManageClassFeeStructures;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages\CreateStudentFeeDiscount;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use App\Filament\Teacher\Resources\StudentFeeInvoices\Pages\ManageClassStudentFeeInvoices;
use App\Models\FeeDiscount;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\Permission;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');
    $this->year = (int) now()->year;
    $this->tuition = FeeType::create(['name' => 'Tuition Fee', 'is_monthly' => true, 'is_active' => true]);
});

function feeTestInvoice(int $studentId, int $feeTypeId, float $amount, int $month = 1): StudentFeeInvoice
{
    return StudentFeeInvoice::create([
        'student_id' => $studentId,
        'fee_type_id' => $feeTypeId,
        'month' => $month,
        'year' => (int) now()->year,
        'original_amount' => $amount,
        'discount_amount' => 0,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $amount,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

it('shows a class teacher only the fee structures of their own class', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher', ['view_fee_structures']);
    $ownClass = createInvoiceTestClass($teacher);
    $otherClass = createInvoiceTestClass();
    $own = FeeStructure::create(['class_id' => $ownClass->id, 'fee_type_id' => $this->tuition->id, 'amount' => 500, 'session_year' => $this->year, 'is_active' => true]);
    $other = FeeStructure::create(['class_id' => $otherClass->id, 'fee_type_id' => $this->tuition->id, 'amount' => 700, 'session_year' => $this->year, 'is_active' => true]);
    $this->actingAs($teacher->user);

    expect(FeeStructureResource::canViewAny())->toBeTrue()
        ->and(FeeStructureResource::getEloquentQuery()->pluck('id')->all())->toBe([$own->id]);

    Livewire::withQueryParams(['class' => $ownClass->id])
        ->test(ManageClassFeeStructures::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other]);

    Livewire::withQueryParams(['class' => $otherClass->id])
        ->test(ManageClassFeeStructures::class)
        ->assertForbidden();
});

it('hides the fee structures menu without the permission', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher');
    createInvoiceTestClass($teacher);
    $this->actingAs($teacher->user);

    expect(FeeStructureResource::canViewAny())->toBeFalse();
});

it('does not let a teacher create a fee structure for another class', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher', ['view_fee_structures', 'create_fee_structures']);
    $ownClass = createInvoiceTestClass($teacher);
    $otherClass = createInvoiceTestClass();
    $this->actingAs($teacher->user);

    Livewire::test(CreateFeeStructure::class)
        ->fillForm(['class_id' => $otherClass->id, 'fee_type_id' => $this->tuition->id, 'amount' => 600, 'session_year' => $this->year, 'is_active' => true])
        ->call('create');

    expect(FeeStructure::where('class_id', $otherClass->id)->exists())->toBeFalse();

    Livewire::test(CreateFeeStructure::class)
        ->fillForm(['class_id' => $ownClass->id, 'fee_type_id' => $this->tuition->id, 'amount' => 600, 'session_year' => $this->year, 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(FeeStructure::where('class_id', $ownClass->id)->exists())->toBeTrue();
});

it('generates monthly invoices only for the teacher own class and only with the permission', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher', ['view_fee_structures']);
    $ownClass = createInvoiceTestClass($teacher);
    $otherClass = createInvoiceTestClass();
    $ownStudent = createInvoiceTestStudent($ownClass, 1);
    $otherStudent = createInvoiceTestStudent($otherClass, 1);
    FeeStructure::create(['class_id' => $ownClass->id, 'fee_type_id' => $this->tuition->id, 'amount' => 500, 'session_year' => $this->year, 'is_active' => true]);
    FeeStructure::create(['class_id' => $otherClass->id, 'fee_type_id' => $this->tuition->id, 'amount' => 700, 'session_year' => $this->year, 'is_active' => true]);
    $this->actingAs($teacher->user);

    Livewire::withQueryParams(['class' => $ownClass->id])
        ->test(ManageClassStudentFeeInvoices::class)
        ->assertActionHidden('generateInvoices');

    $teacher->user->givePermissionTo(Permission::firstOrCreate(['name' => 'generate_fee_invoices', 'guard_name' => 'web']));

    Livewire::withQueryParams(['class' => $ownClass->id])
        ->test(ManageClassStudentFeeInvoices::class)
        ->callAction('generateInvoices', ['invoice_type' => 'monthly', 'month' => 3, 'year' => $this->year])
        ->assertNotified('Monthly invoices generated');

    expect(StudentFeeInvoice::where('student_id', $ownStudent->id)->where('month', 3)->exists())->toBeTrue()
        ->and(StudentFeeInvoice::where('student_id', $otherStudent->id)->exists())->toBeFalse();
});

it('keeps student discounts to the teacher own students', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher', ['view_student_fee_discounts', 'create_student_fee_discounts']);
    $ownClass = createInvoiceTestClass($teacher);
    $otherClass = createInvoiceTestClass();
    $ownStudent = createInvoiceTestStudent($ownClass, 1);
    $otherStudent = createInvoiceTestStudent($otherClass, 1);
    $discount = FeeDiscount::create(['name' => 'Half', 'discount_type' => FeeDiscountType::Percent, 'discount_value' => 50]);
    $this->actingAs($teacher->user);

    expect(StudentFeeDiscountResource::canViewAny())->toBeTrue();

    Livewire::test(CreateStudentFeeDiscount::class)
        ->fillForm(['student_id' => $otherStudent->id, 'fee_type_id' => $this->tuition->id, 'discount_id' => $discount->id, 'session_year' => $this->year])
        ->call('create');

    expect(StudentFeeDiscount::where('student_id', $otherStudent->id)->exists())->toBeFalse();

    Livewire::test(CreateStudentFeeDiscount::class)
        ->fillForm(['class_id_filter' => $ownClass->id, 'student_id' => $ownStudent->id, 'fee_type_id' => $this->tuition->id, 'discount_id' => $discount->id, 'session_year' => $this->year])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(StudentFeeDiscount::where('student_id', $ownStudent->id)->exists())->toBeTrue();
});

it('waives part of an invoice and records the waiver', function () {
    $class = createInvoiceTestClass();
    $student = createInvoiceTestStudent($class, 1);
    $invoice = feeTestInvoice($student->id, $this->tuition->id, 500);

    app(WaiveFeeInvoiceAction::class)->handle($invoice, 200, null, 'Poor family');

    $invoice->refresh();

    expect((float) $invoice->waiver_amount)->toBe(200.0)
        ->and((float) $invoice->net_amount)->toBe(300.0)
        ->and(FeeWaiver::where('invoice_id', $invoice->id)->exists())->toBeTrue();

    app(WaiveFeeInvoiceAction::class)->handle($invoice, 300, null, 'Rest');

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Waived);

    expect(fn () => app(WaiveFeeInvoiceAction::class)->handle($invoice->fresh(), 50, null, 'Too much'))
        ->toThrow(ValidationException::class);
});

it('lets a class teacher with the waiver permission waive a fee from the class invoices page', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher');
    $class = createInvoiceTestClass($teacher);
    $student = createInvoiceTestStudent($class, 1);
    $invoice = feeTestInvoice($student->id, $this->tuition->id, 500);
    $this->actingAs($teacher->user);

    Livewire::withQueryParams(['class' => $class->id])
        ->test(ManageClassStudentFeeInvoices::class)
        ->assertActionHidden(TestAction::make('waiveInvoice')->table($student));

    $teacher->user->givePermissionTo(Permission::firstOrCreate(['name' => 'waive_fee_invoices', 'guard_name' => 'web']));

    Livewire::withQueryParams(['class' => $class->id])
        ->test(ManageClassStudentFeeInvoices::class)
        ->callAction(TestAction::make('waiveInvoice')->table($student), [
            'invoice_id' => $invoice->id,
            'amount' => 150,
            'reason' => 'Sibling',
        ])
        ->assertHasNoActionErrors();

    expect((float) $invoice->fresh()->waiver_amount)->toBe(150.0);
});

it('generates a one-time fee only for the teacher own class', function () {
    $teacher = createInvoiceTestTeacher('Own Teacher', ['generate_fee_invoices']);
    $ownClass = createInvoiceTestClass($teacher);
    $otherClass = createInvoiceTestClass();
    $ownStudent = createInvoiceTestStudent($ownClass, 1);
    $otherStudent = createInvoiceTestStudent($otherClass, 1);
    $sessionFee = FeeType::create(['name' => 'Session Fee', 'is_monthly' => false, 'is_active' => true]);
    FeeStructure::create(['class_id' => $ownClass->id, 'fee_type_id' => $sessionFee->id, 'amount' => 900, 'session_year' => $this->year, 'is_active' => true]);
    FeeStructure::create(['class_id' => $otherClass->id, 'fee_type_id' => $sessionFee->id, 'amount' => 900, 'session_year' => $this->year, 'is_active' => true]);
    $this->actingAs($teacher->user);

    Livewire::withQueryParams(['class' => $ownClass->id])
        ->test(ManageClassStudentFeeInvoices::class)
        ->callAction('generateInvoices', ['invoice_type' => 'one_time', 'fee_type_id' => $sessionFee->id, 'year' => $this->year])
        ->assertNotified('One-time invoices generated');

    expect(StudentFeeInvoice::where('student_id', $ownStudent->id)->where('fee_type_id', $sessionFee->id)->exists())->toBeTrue()
        ->and(StudentFeeInvoice::where('student_id', $otherStudent->id)->exists())->toBeFalse();
});
