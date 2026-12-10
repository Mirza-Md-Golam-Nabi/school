<?php

use App\Actions\CalculateFeeReconciliationAction;
use App\Actions\ProcessFeePaymentAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\FeePayments\Pages\CreateFeePayment;
use App\Filament\Teacher\Resources\FeePayments\Pages\CreateFeePayment as TeacherCreateFeePayment;
use App\Models\AccountTransaction;
use App\Models\Classes;
use App\Models\FeePayment;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\Permission;
use App\Models\SchoolAccount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function waiverTestStudent(?Classes $class = null): StudentProfile
{
    $class ??= Classes::create(['name' => 'Class '.str()->random(4), 'order' => 1, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function waiverTestInvoice(StudentProfile $student, float $amount, ?int $month, ?SchoolAccount $account = null): StudentFeeInvoice
{
    $feeType = FeeType::create(['name' => 'Tuition '.str()->random(4), 'is_monthly' => $month !== null, 'is_active' => true]);

    if ($account) {
        $feeType->update(['school_account_id' => $account->id]);
    }

    return StudentFeeInvoice::create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'month' => $month,
        'year' => now()->year,
        'original_amount' => $amount,
        'discount_amount' => 0,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $amount,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

/**
 * @param  array<int, StudentFeeInvoice>  $invoices
 * @param  float  $waiver  the discount on the total bill
 */
function collectWithWaivers(StudentProfile $student, array $invoices, float $amount, float $waiver = 0, ?string $reason = null, ?int $receivedBy = null): FeePayment
{
    return app(ProcessFeePaymentAction::class)->handle([
        'student_id' => $student->id,
        'invoice_ids' => array_map(fn (StudentFeeInvoice $invoice): int => $invoice->id, $invoices),
        'total_waiver' => $waiver,
        'waiver_reason' => $reason,
        'amount_paid' => $amount,
        'receipt_no' => 'RCP-'.str()->random(6),
        'payment_method' => PaymentMethod::Cash->value,
        'payment_date' => today()->toDateString(),
        'received_by' => $receivedBy,
    ]);
}

it('takes the discount off the newest invoice and spreads the cash over what is left', function () {
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 500, 1);
    $february = waiverTestInvoice($student, 500, 2);

    collectWithWaivers($student, [$january, $february], 900, 100);

    expect($february->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('100.00')
        ->net_amount->toBe('400.00')
        ->total_paid->toBe(400.0)
        ->and($january->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('0.00')
        ->total_paid->toBe(500.0);

    expect(FeePayment::where('invoice_id', $february->id)->sole())
        ->amount_paid->toBe('400.00')
        ->waiver_amount->toBe('100.00');
});

it('spreads a discount larger than one invoice from the newest invoice back', function () {
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 1000, 1);
    $february = waiverTestInvoice($student, 1000, 2);
    $march = waiverTestInvoice($student, 1000, 3);

    $payment = collectWithWaivers($student, [$january, $february, $march], 1500, 1500, 'দরিদ্র পরিবার');

    expect($march->fresh())
        ->status->toBe(InvoiceStatus::Waived)
        ->waiver_amount->toBe('1000.00')
        ->total_paid->toBe(0.0)
        ->and($february->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('500.00')
        ->total_paid->toBe(500.0)
        ->and($january->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('0.00')
        ->total_paid->toBe(1000.0);

    expect(FeeWaiver::orderBy('amount')->get(['invoice_id', 'amount', 'reason'])->toArray())->toBe([
        ['invoice_id' => $february->id, 'amount' => '500.00', 'reason' => 'দরিদ্র পরিবার'],
        ['invoice_id' => $march->id, 'amount' => '1000.00', 'reason' => 'দরিদ্র পরিবার'],
    ])->and(FeePayment::slipTotals(FeePayment::where('payment_batch_id', $payment->payment_batch_id)->get()))
        ->toEqual(['total_due' => 3000.0, 'waiver' => 1500.0, 'paid' => 1500.0, 'current_due' => 0]);
});

it('keeps the discount on the newest invoices when the cash falls short', function () {
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 1000, 1);
    $february = waiverTestInvoice($student, 1000, 2);
    $march = waiverTestInvoice($student, 1000, 3);

    collectWithWaivers($student, [$january, $february, $march], 1000, 1500);

    // February's bill drops to 500 with no cash on it, so it stays Unpaid.
    expect($january->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($february->fresh())
        ->status->toBe(InvoiceStatus::Unpaid)
        ->waiver_amount->toBe('500.00')
        ->outstanding_amount->toBe(500.0)
        ->and($march->fresh()->status)->toBe(InvoiceStatus::Waived);
});

it('takes the discount off a fee without a month before the monthly fees of that year', function () {
    $student = waiverTestStudent();
    $december = waiverTestInvoice($student, 1000, 12);
    $exam = waiverTestInvoice($student, 400, null);

    collectWithWaivers($student, [$december, $exam], 1100, 300);

    expect($exam->fresh())
        ->waiver_amount->toBe('300.00')
        ->status->toBe(InvoiceStatus::Paid)
        ->and($december->fresh())
        ->waiver_amount->toBe('0.00')
        ->status->toBe(InvoiceStatus::Paid);
});

it('counts a counter discount as waived in the reconciliation summary', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    collectWithWaivers($student, [$invoice], 300, 200);

    expect(app(CalculateFeeReconciliationAction::class)->handle())
        ->toMatchArray(['billed' => 500.0, 'collected' => 300.0, 'waived' => 200.0, 'receivable' => 0.0]);
});

it('waives the whole due without any cash and posts nothing to the account', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1, $account);

    $payment = collectWithWaivers($student, [$invoice], 0, 500);

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Waived)
        ->net_amount->toBe('0.00')
        ->and($payment->amount_paid)->toBe('0.00')
        ->and($payment->waiver_amount)->toBe('500.00')
        ->and(AccountTransaction::count())->toBe(0)
        ->and((float) $account->fresh()->current_balance)->toBe(0.0);
});

it('leaves an invoice partly paid when the cash does not cover what the discount left', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 1000, 1);

    collectWithWaivers($student, [$invoice], 300, 200);

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Partial)
        ->outstanding_amount->toBe(500.0);
});

it('records who gave the discount and keeps the reason optional', function () {
    $receiver = User::factory()->create(['user_type' => UserType::Admin]);
    $student = waiverTestStudent();
    $withReason = waiverTestInvoice($student, 500, 1);
    $withoutReason = waiverTestInvoice($student, 500, 2);

    collectWithWaivers($student, [$withReason], 400, 100, 'অভিভাবকের অনুরোধে', $receiver->id);
    collectWithWaivers($student, [$withoutReason], 450, 50, null, $receiver->id);

    expect($withReason->fresh())
        ->waiver_by->toBe($receiver->id)
        ->waiver_reason->toBe('অভিভাবকের অনুরোধে')
        ->and($withoutReason->fresh())
        ->waiver_by->toBe($receiver->id)
        ->waiver_reason->toBeNull()
        ->status->toBe(InvoiceStatus::Paid);
});

it('refuses a discount larger than the total due and changes nothing', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    expect(fn () => collectWithWaivers($student, [$invoice], 0, 600))
        ->toThrow(ValidationException::class);

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Unpaid)
        ->waiver_amount->toBe('0.00')
        ->and(FeePayment::count())->toBe(0);
});

it('refuses a payment with neither cash nor a discount', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    expect(fn () => collectWithWaivers($student, [$invoice], 0))
        ->toThrow(ValidationException::class);
});

it('gives the discount back to the invoice when its payment is deleted', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    $payment = collectWithWaivers($student, [$invoice], 0, 500, 'বন্যা');
    $payment->delete();

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Unpaid)
        ->waiver_amount->toBe('0.00')
        ->net_amount->toBe('500.00')
        ->waiver_by->toBeNull()
        ->waiver_reason->toBeNull();
});

it('prints the discount on the slip totals and lowers the current due by it', function () {
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 500, 1);
    waiverTestInvoice($student, 700, 2);

    $payment = collectWithWaivers($student, [$january], 400, 100);

    expect(FeePayment::slipTotals(FeePayment::where('payment_batch_id', $payment->payment_batch_id)->get()))
        ->toBe(['total_due' => 1200.0, 'waiver' => 100.0, 'paid' => 400.0, 'current_due' => 700.0]);
});

it('renders the payment slip PDF and the verify page for a receipt with a discount', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 500, 1);
    $february = waiverTestInvoice($student, 300, 2);

    $payment = collectWithWaivers($student, [$january, $february], 500, 300);

    $slip = $this->actingAs($admin)->get(route('fee-payments.slip.download', $payment->payment_batch_id));

    $slip->assertSuccessful()->assertHeader('Content-Type', 'application/pdf');
    expect($slip->getContent())->toStartWith('%PDF');

    $this->get(route('fee-receipts.verify', ['code' => $payment->verification_code]))
        ->assertSuccessful()
        ->assertSee('মোট ছাড় (Discount)');
});

it('shows the total bill on the admin form and lowers the amount by the discount', function () {
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 500, 1);
    $february = waiverTestInvoice($student, 300, 2);

    Livewire::test(CreateFeePayment::class)
        ->fillForm([
            'receipt_no' => 'RCP-WAIVER-1',
            'payment_date' => today()->toDateString(),
            'class_id_filter' => $student->current_class_id,
            'student_id' => $student->id,
            'invoice_ids' => [$january->id, $february->id],
        ])
        ->assertSchemaStateSet(['invoices_due' => '800.00', 'amount_paid' => '800.00'])
        ->assertSee('Total Bill')
        ->set('data.total_waiver', 300)
        ->assertSchemaStateSet(['amount_paid' => '500.00'])
        ->fillForm(['payment_method' => PaymentMethod::Cash->value, 'waiver_reason' => 'ভাই-বোন'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($january->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($february->fresh())
        ->status->toBe(InvoiceStatus::Waived)
        ->waiver_amount->toBe('300.00')
        ->waiver_reason->toBe('ভাই-বোন');
});

it('shows a form error for a discount above the total bill', function () {
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    Livewire::test(CreateFeePayment::class)
        ->fillForm([
            'receipt_no' => 'RCP-WAIVER-2',
            'payment_date' => today()->toDateString(),
            'class_id_filter' => $student->current_class_id,
            'student_id' => $student->id,
            'invoice_ids' => [$invoice->id],
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->set('data.total_waiver', 600)
        ->call('create')
        ->assertHasFormErrors(['total_waiver' => 'max']);

    expect(FeePayment::count())->toBe(0);
});

it('lets a class teacher who collects fees give a discount', function () {
    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);
    Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);
    foreach (['view_fee_payments', 'create_fee_payments'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }
    $teacher->user->assignRole('teacher');
    $teacher->user->givePermissionTo(['view_fee_payments', 'create_fee_payments']);

    $class = Classes::create(['name' => 'Class '.str()->random(4), 'order' => 1, 'is_active' => true, 'class_teacher_id' => $teacher->id]);
    $student = waiverTestStudent($class);
    $invoice = waiverTestInvoice($student, 1000, 1);

    test()->actingAs($teacher->user);

    Livewire::test(TeacherCreateFeePayment::class)
        ->fillForm([
            'receipt_no' => 'RCP-WAIVER-3',
            'payment_date' => today()->toDateString(),
            'student_id' => $student->id,
            'invoice_ids' => [$invoice->id],
        ])
        ->set('data.total_waiver', 250)
        ->assertSchemaStateSet(['amount_paid' => '750.00'])
        ->fillForm(['payment_method' => PaymentMethod::Cash->value])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('250.00')
        ->waiver_by->toBe($teacher->user->id);
});
