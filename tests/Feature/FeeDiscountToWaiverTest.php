<?php

use App\Actions\CalculateFeeReconciliationAction;
use App\Actions\MoveExtraFeeDiscountToWaiverAction;
use App\Enums\FeeDiscountType;
use App\Enums\FeeWaiverSource;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentFeeInvoices\Pages\CreateStudentFeeInvoice;
use App\Filament\Resources\StudentFeeInvoices\Pages\EditStudentFeeInvoice;
use App\Models\Classes;
use App\Models\FeeDiscount;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function discountTestStudent(): StudentProfile
{
    $class = Classes::create(['name' => 'Class '.str()->random(4), 'order' => 1, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function assignDiscount(StudentProfile $student, FeeType $feeType, FeeDiscountType $type, float $value, ?int $year = null): void
{
    StudentFeeDiscount::create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'discount_id' => FeeDiscount::create(['name' => 'Discount '.str()->random(4), 'discount_type' => $type, 'discount_value' => $value])->id,
        'session_year' => $year ?? now()->year,
    ]);
}

function discountTestInvoice(StudentProfile $student, FeeType $feeType, float $original, float $discount, int $month = 1, ?int $year = null, InvoiceStatus $status = InvoiceStatus::Unpaid): StudentFeeInvoice
{
    return StudentFeeInvoice::create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'month' => $month,
        'year' => $year ?? now()->year,
        'original_amount' => $original,
        'discount_amount' => $discount,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $original - $discount,
        'status' => $status,
    ]);
}

function discountTestFeeType(): FeeType
{
    return FeeType::create(['name' => 'Tuition '.str()->random(4), 'is_monthly' => true, 'is_active' => true]);
}

it('works out a percent and a fixed discount the same way everywhere', function () {
    $percent = FeeDiscount::create(['name' => 'Half', 'discount_type' => FeeDiscountType::Percent, 'discount_value' => 50]);
    $fixed = FeeDiscount::create(['name' => 'Fixed', 'discount_type' => FeeDiscountType::Fixed, 'discount_value' => 800]);

    expect($percent->amountFor(500))->toBe(250.0)
        ->and($fixed->amountFor(500))->toBe(500.0)
        ->and($fixed->amountFor(1000))->toBe(800.0);
});

it('fills the read-only discount from the assigned fee discount and ignores a typed one', function () {
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    $student = discountTestStudent();
    $feeType = discountTestFeeType();
    FeeStructure::create(['class_id' => $student->current_class_id, 'fee_type_id' => $feeType->id, 'amount' => 1000, 'session_year' => now()->year, 'is_active' => true]);
    assignDiscount($student, $feeType, FeeDiscountType::Percent, 20);

    Livewire::test(CreateStudentFeeInvoice::class)
        ->fillForm([
            'class_id_filter' => $student->current_class_id,
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'month' => 3,
            'year' => now()->year,
        ])
        ->assertSchemaStateSet(['original_amount' => 1000.0, 'discount_amount' => 200.0, 'net_amount' => 800.0])
        ->assertFormFieldIsReadOnly('discount_amount')
        ->fillForm(['discount_amount' => 600, 'net_amount' => 400, 'status' => InvoiceStatus::Unpaid->value])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(StudentFeeInvoice::sole())
        ->discount_amount->toBe('200.00')
        ->net_amount->toBe('800.00');
});

it('keeps an invoice\'s discount on edit unless the amount behind it changes', function () {
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    $student = discountTestStudent();
    $feeType = discountTestFeeType();
    assignDiscount($student, $feeType, FeeDiscountType::Percent, 10);
    $invoice = discountTestInvoice($student, $feeType, 1000, 300);

    Livewire::test(EditStudentFeeInvoice::class, ['record' => $invoice->id])
        ->fillForm(['fine_amount' => 50, 'discount_amount' => 0])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($invoice->fresh())
        ->discount_amount->toBe('300.00')
        ->net_amount->toBe('750.00');

    Livewire::test(EditStudentFeeInvoice::class, ['record' => $invoice->id])
        ->fillForm(['original_amount' => 2000])
        ->assertSchemaStateSet(['discount_amount' => 200.0])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($invoice->fresh())
        ->discount_amount->toBe('200.00')
        ->net_amount->toBe('1850.00');
});

it('only lists the extra discount without --apply', function () {
    $student = discountTestStudent();
    $feeType = discountTestFeeType();
    assignDiscount($student, $feeType, FeeDiscountType::Fixed, 100);
    $invoice = discountTestInvoice($student, $feeType, 500, 300);

    $this->artisan('fees:move-extra-discount-to-waiver')
        ->expectsOutputToContain('would move from Discount to Waiver')
        ->assertSuccessful();

    expect($invoice->fresh())
        ->discount_amount->toBe('300.00')
        ->waiver_amount->toBe('0.00');
});

it('moves only the extra discount to waiver with --apply and leaves the money as it was', function () {
    $student = discountTestStudent();
    $feeType = discountTestFeeType();
    assignDiscount($student, $feeType, FeeDiscountType::Percent, 20);
    $extra = discountTestInvoice($student, $feeType, 500, 300, month: 1, status: InvoiceStatus::Paid);
    $exact = discountTestInvoice($student, $feeType, 500, 100, month: 2);

    $receivableBefore = app(CalculateFeeReconciliationAction::class)->handle()['receivable'];

    $this->artisan('fees:move-extra-discount-to-waiver --apply')
        ->expectsOutputToContain('Moved ৳200.00 from Discount to Waiver on 1 invoice(s).')
        ->assertSuccessful();

    expect($extra->fresh())
        ->discount_amount->toBe('100.00')
        ->waiver_amount->toBe('200.00')
        ->net_amount->toBe('200.00')
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_reason->toContain(MoveExtraFeeDiscountToWaiverAction::WAIVER_REASON)
        ->and($exact->fresh())
        ->discount_amount->toBe('100.00')
        ->waiver_amount->toBe('0.00');

    expect(app(CalculateFeeReconciliationAction::class)->handle())
        ->waived->toBe(200.0)
        ->receivable->toBe($receivableBefore);
});

it('puts a moved discount in the waiver report on the day it was first paid, given by the receiver', function () {
    $receiver = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $student = discountTestStudent();
    $paid = discountTestInvoice($student, discountTestFeeType(), 4000, 500, status: InvoiceStatus::Paid);
    $unpaid = discountTestInvoice($student, discountTestFeeType(), 4000, 200);

    foreach (['2026-11-29', '2026-11-18'] as $date) {
        FeePayment::create([
            'receipt_no' => 'RCP-'.str()->random(6),
            'student_id' => $student->id,
            'invoice_id' => $paid->id,
            'amount_paid' => 1750,
            'payment_method' => PaymentMethod::Cash,
            'payment_date' => $date,
            'received_by' => $receiver->id,
        ]);
    }

    $this->artisan('fees:move-extra-discount-to-waiver --apply')->assertSuccessful();

    $paidWaiver = FeeWaiver::where('invoice_id', $paid->id)->sole();
    $unpaidWaiver = FeeWaiver::where('invoice_id', $unpaid->id)->sole();

    expect((float) $paidWaiver->amount)->toBe(500.0)
        ->and($paidWaiver->source)->toBe(FeeWaiverSource::OldDiscount)
        ->and($paidWaiver->given_at->toDateString())->toBe('2026-11-18')
        ->and($paidWaiver->given_by)->toBe($receiver->id)
        ->and($paidWaiver->is_estimated)->toBeTrue()
        ->and((float) $unpaidWaiver->amount)->toBe(200.0)
        ->and($unpaidWaiver->given_at->toDateString())->toBe($unpaid->created_at->toDateString())
        ->and($unpaidWaiver->given_by)->toBeNull();

    $this->artisan('fees:backfill-waivers')->expectsOutputToContain('nothing to do')->assertSuccessful();
});

it('moves the whole discount when none is assigned and flags it in the list', function () {
    $student = discountTestStudent();
    $invoice = discountTestInvoice($student, discountTestFeeType(), 500, 150);

    $this->artisan('fees:move-extra-discount-to-waiver')
        ->expectsOutputToContain('No assigned discount - check')
        ->assertSuccessful();

    $this->artisan('fees:move-extra-discount-to-waiver --apply')->assertSuccessful();

    expect($invoice->fresh())
        ->discount_amount->toBe('0.00')
        ->waiver_amount->toBe('150.00')
        ->net_amount->toBe('350.00');
});

it('takes the largest of several assignments so a real discount is never moved', function () {
    $student = discountTestStudent();
    $feeType = discountTestFeeType();
    assignDiscount($student, $feeType, FeeDiscountType::Fixed, 50);
    assignDiscount($student, $feeType, FeeDiscountType::Fixed, 200);
    $invoice = discountTestInvoice($student, $feeType, 500, 200);

    expect(app(MoveExtraFeeDiscountToWaiverAction::class)->findExtraDiscounts())->toBeEmpty()
        ->and($invoice->fresh()->discount_amount)->toBe('200.00');
});

it('limits the list to one year with --year', function () {
    $student = discountTestStudent();
    $feeType = discountTestFeeType();
    $lastYear = discountTestInvoice($student, $feeType, 500, 100, year: now()->year - 1);
    $thisYear = discountTestInvoice($student, $feeType, 500, 100);

    $this->artisan('fees:move-extra-discount-to-waiver --apply --year='.now()->year)->assertSuccessful();

    expect($thisYear->fresh()->waiver_amount)->toBe('100.00')
        ->and($lastYear->fresh()->waiver_amount)->toBe('0.00');
});
