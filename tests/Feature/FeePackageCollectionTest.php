<?php

use App\Actions\CollectFeeCounterPackageAction;
use App\Actions\CollectPromotionFeesAction;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permissions\FeePermission;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\PromoteStudentsForClass;
use App\Filament\Resources\FeePackages\Pages\CreateFeePackage;
use App\Filament\Resources\FeePayments\Pages\CreateFeePayment;
use App\Models\Classes;
use App\Models\FeePackage;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\Permission;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function feePackageTestStudent(Classes $class, int $sessionYear): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => $sessionYear,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function feePackageTestStructure(Classes $class, int $sessionYear, string $name, bool $isMonthly, float $amount): FeeStructure
{
    return FeeStructure::create([
        'class_id' => $class->id,
        'fee_type_id' => FeeType::create(['name' => $name, 'is_monthly' => $isMonthly, 'is_active' => true])->id,
        'amount' => $amount,
        'due_day' => 10,
        'session_year' => $sessionYear,
        'is_active' => true,
    ]);
}

function feePackageTestOldDue(StudentProfile $student, float $amount, int $year, ?int $month): StudentFeeInvoice
{
    return StudentFeeInvoice::create([
        'student_id' => $student->id,
        'fee_type_id' => FeeType::create(['name' => 'Old Fee '.str()->random(4), 'is_monthly' => $month !== null, 'is_active' => true])->id,
        'month' => $month,
        'year' => $year,
        'original_amount' => $amount,
        'discount_amount' => 0,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $amount,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function feePackageTestPayment(float $amount, array $extra = []): array
{
    return [
        'amount_paid' => $amount,
        'receipt_no' => 'RCP-PKG-'.str()->random(6),
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
        ...$extra,
    ];
}

/**
 * @return array{class: Classes, year: int, student: StudentProfile, admission: FeeStructure, session: FeeStructure, tuition: FeeStructure, card: FeeStructure}
 */
function feePackageTestSetup(): array
{
    $class = Classes::create(['name' => 'Package Class 6', 'order' => 6, 'is_active' => true]);
    $year = now()->year;

    return [
        'class' => $class,
        'year' => $year,
        'student' => feePackageTestStudent($class, $year),
        'admission' => feePackageTestStructure($class, $year, 'Admission Fee', false, 1000),
        'session' => feePackageTestStructure($class, $year, 'Session Charge', false, 800),
        'tuition' => feePackageTestStructure($class, $year, 'Tuition Fee', true, 500),
        'card' => feePackageTestStructure($class, $year, 'ID Card', false, 200),
    ];
}

it('fills a part payment in the package order', function () {
    ['class' => $class, 'year' => $year, 'student' => $student, 'admission' => $admission, 'session' => $session, 'tuition' => $tuition, 'card' => $card] = feePackageTestSetup();

    app(CollectPromotionFeesAction::class)->handle(
        $student,
        $class->id,
        $year,
        [$admission->id, $session->id, $tuition->id, $card->id],
        [1],
        feePackageTestPayment(1500, ['keep_order' => true, 'with_previous_dues' => true]),
    );

    $statusOf = fn (FeeStructure $structure): InvoiceStatus => StudentFeeInvoice::where('student_id', $student->id)
        ->where('fee_type_id', $structure->fee_type_id)
        ->sole()
        ->status;

    expect($statusOf($admission))->toBe(InvoiceStatus::Paid)
        ->and($statusOf($session))->toBe(InvoiceStatus::Partial)
        ->and($statusOf($tuition))->toBe(InvoiceStatus::Unpaid)
        ->and($statusOf($card))->toBe(InvoiceStatus::Unpaid)
        ->and((float) FeePayment::sum('amount_paid'))->toBe(1500.0);
});

it('pays the old dues first, oldest first, then the package', function () {
    ['class' => $class, 'year' => $year, 'student' => $student, 'admission' => $admission, 'session' => $session] = feePackageTestSetup();
    $older = feePackageTestOldDue($student, 300, $year - 1, 11);
    $newer = feePackageTestOldDue($student, 300, $year - 1, 12);

    app(CollectPromotionFeesAction::class)->handle(
        $student,
        $class->id,
        $year,
        [$admission->id, $session->id],
        [],
        feePackageTestPayment(1100, ['keep_order' => true, 'with_previous_dues' => true]),
    );

    expect($older->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($newer->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(StudentFeeInvoice::where('fee_type_id', $admission->fee_type_id)->sole()->status)->toBe(InvoiceStatus::Partial)
        ->and(StudentFeeInvoice::where('fee_type_id', $session->fee_type_id)->sole()->status)->toBe(InvoiceStatus::Unpaid)
        ->and(FeePayment::pluck('payment_batch_id')->unique())->toHaveCount(1);
});

it('waives all the old dues and puts the whole payment on the package', function () {
    ['class' => $class, 'year' => $year, 'student' => $student, 'admission' => $admission] = feePackageTestSetup();
    $oldDue = feePackageTestOldDue($student, 600, $year - 1, 12);

    app(CollectPromotionFeesAction::class)->handle(
        $student,
        $class->id,
        $year,
        [$admission->id],
        [],
        feePackageTestPayment(1000, [
            'keep_order' => true,
            'with_previous_dues' => true,
            'waive_previous_dues' => true,
            'previous_dues_paid' => 0,
            'previous_dues_waiver_reason' => 'দরিদ্র ছাত্র',
        ]),
    );

    expect($oldDue->fresh())
        ->status->toBe(InvoiceStatus::Waived)
        ->waiver_reason->toBe('দরিদ্র ছাত্র')
        ->and(FeeWaiver::where('invoice_id', $oldDue->id)->sum('amount'))->toEqual(600)
        ->and(StudentFeeInvoice::where('fee_type_id', $admission->fee_type_id)->sole()->status)->toBe(InvoiceStatus::Paid);
});

it('takes part of the old dues, oldest first, and waives the rest', function () {
    ['class' => $class, 'year' => $year, 'student' => $student, 'admission' => $admission] = feePackageTestSetup();
    $older = feePackageTestOldDue($student, 300, $year - 1, 11);
    $newer = feePackageTestOldDue($student, 300, $year - 1, 12);

    app(CollectPromotionFeesAction::class)->handle(
        $student,
        $class->id,
        $year,
        [$admission->id],
        [],
        feePackageTestPayment(1400, [
            'keep_order' => true,
            'with_previous_dues' => true,
            'waive_previous_dues' => true,
            'previous_dues_paid' => 400,
        ]),
    );

    expect($older->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and((float) $older->fresh()->waiver_amount)->toBe(0.0)
        ->and((float) $newer->fresh()->payments()->sum('amount_paid'))->toBe(100.0)
        ->and((float) $newer->fresh()->waiver_amount)->toBe(200.0)
        ->and($newer->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(StudentFeeInvoice::where('fee_type_id', $admission->fee_type_id)->sole()->status)->toBe(InvoiceStatus::Paid);
});

it('refuses less money than is taken for the old dues', function () {
    ['class' => $class, 'year' => $year, 'student' => $student, 'admission' => $admission] = feePackageTestSetup();
    feePackageTestOldDue($student, 600, $year - 1, 12);

    app(CollectPromotionFeesAction::class)->handle(
        $student,
        $class->id,
        $year,
        [$admission->id],
        [],
        feePackageTestPayment(200, ['keep_order' => true, 'with_previous_dues' => true, 'waive_previous_dues' => true, 'previous_dues_paid' => 400]),
    );
})->throws(ValidationException::class);

it('lists the package fees in order and names the ones the class has no fee structure for', function () {
    ['class' => $class, 'year' => $year, 'card' => $card, 'admission' => $admission] = feePackageTestSetup();
    $transport = FeeType::create(['name' => 'Transport', 'is_monthly' => true, 'is_active' => true]);

    $package = FeePackage::factory()->withFeeTypes([$card->fee_type_id, $transport, $admission->fee_type_id])->create();

    expect($package->structuresFor(app(CollectPromotionFeesAction::class)->availableStructures($class->id, $year)))
        ->toBe(['structure_ids' => [$card->id, $admission->id], 'missing_fee_types' => ['Transport']]);
});

it('collects a package at the fee counter without picking invoices, on one receipt', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['student' => $student, 'year' => $year, 'admission' => $admission, 'session' => $session] = feePackageTestSetup();
    $oldDue = feePackageTestOldDue($student, 300, $year - 1, 12);
    $package = FeePackage::factory()->withFeeTypes([$session->fee_type_id, $admission->fee_type_id])->create();

    Livewire::test(CreateFeePayment::class)
        ->fillForm([
            'receipt_no' => 'RCP-PKG-COUNTER',
            'payment_date' => today()->toDateString(),
            'class_id_filter' => $student->current_class_id,
            'student_id' => $student->id,
        ])
        ->fillForm(['fee_package_id' => $package->id])
        ->assertSchemaStateSet([
            'fee_structure_ids' => [(string) $session->id, (string) $admission->id],
            'amount_paid' => '2100.00',
        ])
        ->assertSchemaComponentHidden('invoice_ids')
        ->assertSchemaComponentVisible('waive_previous_dues')
        ->fillForm(['amount_paid' => 1500, 'payment_method' => PaymentMethod::Cash->value])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($oldDue->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(StudentFeeInvoice::where('fee_type_id', $session->fee_type_id)->sole()->status)->toBe(InvoiceStatus::Paid)
        ->and(StudentFeeInvoice::where('fee_type_id', $admission->fee_type_id)->sole()->status)->toBe(InvoiceStatus::Partial)
        ->and(FeePayment::pluck('payment_batch_id')->unique())->toHaveCount(1);
});

it('keeps the amount at what is left after waiving part of the old dues at the counter', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['student' => $student, 'year' => $year, 'admission' => $admission] = feePackageTestSetup();
    feePackageTestOldDue($student, 600, $year - 1, 12);
    $package = FeePackage::factory()->withFeeTypes([$admission->fee_type_id])->create();

    Livewire::test(CreateFeePayment::class)
        ->fillForm(['class_id_filter' => $student->current_class_id, 'student_id' => $student->id])
        ->fillForm(['fee_package_id' => $package->id])
        ->assertSchemaStateSet(['amount_paid' => '1600.00'])
        ->fillForm(['waive_previous_dues' => true])
        ->assertSchemaStateSet(['amount_paid' => '1000.00'])
        ->fillForm(['previous_dues_paid' => 250])
        ->assertSchemaStateSet(['amount_paid' => '1250.00']);
});

it('hides waiving old dues from, and ignores it for, someone without the permission', function () {
    $permission = Permission::firstOrCreate(['name' => FeePermission::CREATE_FEE_PAYMENTS->value, 'guard_name' => 'web']);
    $viewPermission = Permission::firstOrCreate(['name' => FeePermission::VIEW_FEE_PAYMENTS->value, 'guard_name' => 'web']);
    $user = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $user->givePermissionTo([$permission, $viewPermission]);
    $this->actingAs($user);

    ['student' => $student, 'year' => $year, 'admission' => $admission] = feePackageTestSetup();
    feePackageTestOldDue($student, 600, $year - 1, 12);
    $package = FeePackage::factory()->withFeeTypes([$admission->fee_type_id])->create();

    Livewire::test(CreateFeePayment::class)
        ->fillForm(['class_id_filter' => $student->current_class_id, 'student_id' => $student->id])
        ->fillForm(['fee_package_id' => $package->id])
        ->assertSchemaComponentHidden('waive_previous_dues');

    expect(CollectFeeCounterPackageAction::paymentOptions(['fee_package_id' => $package->id, 'waive_previous_dues' => true]))
        ->waive_previous_dues->toBeFalse()
        ->with_previous_dues->toBeTrue();
});

it('fills the promote modal fees from a package, in package order', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $fromClass = Classes::create(['name' => 'Package Class 5', 'order' => 5, 'is_active' => true]);
    $toClass = Classes::create(['name' => 'Package Class 6', 'order' => 6, 'is_active' => true]);
    $year = now()->year;
    $student = feePackageTestStudent($fromClass, $year);
    $session = feePackageTestStructure($toClass, $year + 1, 'Session Charge', false, 800);
    $admission = feePackageTestStructure($toClass, $year + 1, 'Admission Fee', false, 1000);
    $package = FeePackage::factory()->withFeeTypes([$session->fee_type_id, $admission->fee_type_id])->create();

    Livewire::test(PromoteStudentsForClass::class, ['classId' => $fromClass->id, 'year' => $year])
        ->mountAction(TestAction::make('promote')->table($student))
        ->fillForm(['fee_package_id' => $package->id])
        ->assertSchemaStateSet([
            'fee_structure_ids' => [(string) $session->id, (string) $admission->id],
            'amount_paid' => '1800.00',
        ]);
});

it('creates a fee package with its fees in order', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $admission = FeeType::create(['name' => 'Admission Fee', 'is_monthly' => false, 'is_active' => true]);
    $tuition = FeeType::create(['name' => 'Tuition Fee', 'is_monthly' => true, 'is_active' => true]);

    Livewire::test(CreateFeePackage::class)
        ->fillForm([
            'name' => 'Admission Package',
            'is_active' => true,
            'items' => [
                ['fee_type_id' => $admission->id],
                ['fee_type_id' => $tuition->id],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(FeePackage::sole()->items->pluck('fee_type_id')->all())->toBe([$admission->id, $tuition->id]);
});
