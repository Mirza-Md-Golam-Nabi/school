<?php

use App\Enums\InvoiceStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Models\Classes;
use App\Models\FeePackage;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->year = (int) now()->year;
    $this->class = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true]);
    $this->admissionFee = FeeType::create(['name' => 'Admission Fee', 'is_monthly' => false, 'is_active' => true]);
    $this->tuition = FeeType::create(['name' => 'Tuition Fee', 'is_monthly' => true, 'is_active' => true]);
    $this->admissionStructure = FeeStructure::create(['class_id' => $this->class->id, 'fee_type_id' => $this->admissionFee->id, 'amount' => 2000, 'session_year' => $this->year, 'is_active' => true]);
    $this->tuitionStructure = FeeStructure::create(['class_id' => $this->class->id, 'fee_type_id' => $this->tuition->id, 'amount' => 500, 'session_year' => $this->year, 'is_active' => true]);
});

/**
 * @return array<string, mixed>
 */
function admissionStudentData(Classes $class, string $name): array
{
    return [
        'name_bn' => 'বাংলা নাম',
        'name' => $name,
        'roll_no' => 1,
        'session_year' => now()->year,
        'current_class_id' => $class->id,
        'gender' => 'male',
        'nationality' => 'Bangladeshi',
        'status' => 'active',
    ];
}

it('makes the student, the chosen invoices and the payment in one go', function () {
    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            ...admissionStudentData($this->class, 'Paying Student'),
            'fee_structure_ids' => [(string) $this->admissionStructure->id, (string) $this->tuitionStructure->id],
            'fee_months' => ['1'],
            'amount_paid' => '2500.00',
            'payment_method' => 'cash',
            'receipt_no' => 'RCP-ADM-1',
            'payment_date' => now()->toDateString(),
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Admission fee recorded');

    $student = StudentProfile::whereHas('user', fn ($query) => $query->where('name', 'Paying Student'))->firstOrFail();
    $invoices = StudentFeeInvoice::where('student_id', $student->id)->get();

    expect($invoices)->toHaveCount(2)
        ->and($invoices->every(fn (StudentFeeInvoice $invoice): bool => $invoice->status === InvoiceStatus::Paid))->toBeTrue()
        ->and((float) FeePayment::where('student_id', $student->id)->sum('amount_paid'))->toBe(2500.0);
});

it('makes only the student when no fee is chosen', function () {
    Livewire::test(CreateStudentProfile::class)
        ->fillForm(admissionStudentData($this->class, 'No Fee Student'))
        ->call('create')
        ->assertHasNoFormErrors();

    $student = StudentProfile::whereHas('user', fn ($query) => $query->where('name', 'No Fee Student'))->firstOrFail();

    expect(StudentFeeInvoice::where('student_id', $student->id)->exists())->toBeFalse()
        ->and(FeePayment::where('student_id', $student->id)->exists())->toBeFalse();
});

it('makes the invoices without a payment when nothing is paid now', function () {
    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            ...admissionStudentData($this->class, 'Pay Later Student'),
            'fee_structure_ids' => [(string) $this->admissionStructure->id],
            'amount_paid' => '0',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $student = StudentProfile::whereHas('user', fn ($query) => $query->where('name', 'Pay Later Student'))->firstOrFail();

    expect(StudentFeeInvoice::where('student_id', $student->id)->where('status', InvoiceStatus::Unpaid)->count())->toBe(1)
        ->and(FeePayment::where('student_id', $student->id)->exists())->toBeFalse();
});

it('picks the class default admission package on reaching the fee step', function () {
    $package = FeePackage::create(['name' => 'Admission Package', 'is_active' => true]);
    $package->items()->createMany([['fee_type_id' => $this->admissionFee->id, 'sort_order' => 1], ['fee_type_id' => $this->tuition->id, 'sort_order' => 2]]);
    $this->class->update(['default_fee_package_id' => $package->id]);

    $page = Livewire::test(CreateStudentProfile::class)
        ->fillForm(admissionStudentData($this->class, 'Package Student'))
        ->goToNextWizardStep();

    expect($page->get('data.fee_package_id'))->toBe((string) $package->id)
        ->and($page->get('data.fee_structure_ids'))->toEqualCanonicalizing([(string) $this->admissionStructure->id, (string) $this->tuitionStructure->id])
        ->and($page->get('data.fee_months'))->toBe([(string) now()->month]);
});

it('has no fee step for a user who may not collect fees', function () {
    expect(CreateStudentProfile::canCollectAdmissionFee())->toBeTrue();

    $this->actingAs(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    expect(CreateStudentProfile::canCollectAdmissionFee())->toBeFalse();
});
