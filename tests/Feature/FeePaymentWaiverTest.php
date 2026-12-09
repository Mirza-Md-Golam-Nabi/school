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

function waiverTestInvoice(StudentProfile $student, float $amount, int $month, ?SchoolAccount $account = null): StudentFeeInvoice
{
    $feeType = FeeType::create(['name' => 'Tuition '.str()->random(4), 'is_monthly' => true, 'is_active' => true]);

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
 * @param  array<int, float>  $waivers  invoice id => discount
 */
function collectWithWaivers(StudentProfile $student, array $invoices, float $amount, array $waivers = [], ?string $reason = null, ?int $receivedBy = null): FeePayment
{
    return app(ProcessFeePaymentAction::class)->handle([
        'student_id' => $student->id,
        'invoice_ids' => array_map(fn (StudentFeeInvoice $invoice): int => $invoice->id, $invoices),
        'invoice_waivers' => collect($waivers)->map(fn (float $waiver, int $invoiceId): array => ['invoice_id' => $invoiceId, 'waiver' => $waiver])->values()->all(),
        'waiver_reason' => $reason,
        'amount_paid' => $amount,
        'receipt_no' => 'RCP-'.str()->random(6),
        'payment_method' => PaymentMethod::Cash->value,
        'payment_date' => today()->toDateString(),
        'received_by' => $receivedBy,
    ]);
}

it('takes the discount off its invoice and spreads the cash over what is left', function () {
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 500, 1);
    $february = waiverTestInvoice($student, 500, 2);

    collectWithWaivers($student, [$january, $february], 900, [$january->id => 100]);

    expect($january->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('100.00')
        ->net_amount->toBe('400.00')
        ->total_paid->toBe(400.0)
        ->and($february->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('0.00')
        ->total_paid->toBe(500.0);

    expect(FeePayment::where('invoice_id', $january->id)->sole())
        ->amount_paid->toBe('400.00')
        ->waiver_amount->toBe('100.00');
});

it('counts a counter discount as waived in the reconciliation summary', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    collectWithWaivers($student, [$invoice], 300, [$invoice->id => 200]);

    expect(app(CalculateFeeReconciliationAction::class)->handle())
        ->toMatchArray(['billed' => 500.0, 'collected' => 300.0, 'waived' => 200.0, 'receivable' => 0.0]);
});

it('waives the whole due without any cash and posts nothing to the account', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1, $account);

    $payment = collectWithWaivers($student, [$invoice], 0, [$invoice->id => 500]);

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

    collectWithWaivers($student, [$invoice], 300, [$invoice->id => 200]);

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Partial)
        ->outstanding_amount->toBe(500.0);
});

it('records who gave the discount and keeps the reason optional', function () {
    $receiver = User::factory()->create(['user_type' => UserType::Admin]);
    $student = waiverTestStudent();
    $withReason = waiverTestInvoice($student, 500, 1);
    $withoutReason = waiverTestInvoice($student, 500, 2);

    collectWithWaivers($student, [$withReason], 400, [$withReason->id => 100], 'অভিভাবকের অনুরোধে', $receiver->id);
    collectWithWaivers($student, [$withoutReason], 450, [$withoutReason->id => 50], null, $receiver->id);

    expect($withReason->fresh())
        ->waiver_by->toBe($receiver->id)
        ->waiver_reason->toBe('অভিভাবকের অনুরোধে')
        ->and($withoutReason->fresh())
        ->waiver_by->toBe($receiver->id)
        ->waiver_reason->toBeNull()
        ->status->toBe(InvoiceStatus::Paid);
});

it('refuses a discount larger than the invoice due and changes nothing', function () {
    $student = waiverTestStudent();
    $invoice = waiverTestInvoice($student, 500, 1);

    expect(fn () => collectWithWaivers($student, [$invoice], 0, [$invoice->id => 600]))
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

    $payment = collectWithWaivers($student, [$invoice], 0, [$invoice->id => 500], 'বন্যা');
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

    $payment = collectWithWaivers($student, [$january], 400, [$january->id => 100]);

    expect(FeePayment::slipTotals(FeePayment::where('payment_batch_id', $payment->payment_batch_id)->get()))
        ->toBe(['total_due' => 1200.0, 'waiver' => 100.0, 'paid' => 400.0, 'current_due' => 700.0]);
});

it('renders the payment slip PDF and the verify page for a receipt with a discount', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $student = waiverTestStudent();
    $january = waiverTestInvoice($student, 500, 1);
    $february = waiverTestInvoice($student, 300, 2);

    $payment = collectWithWaivers($student, [$january, $february], 500, [$february->id => 300]);

    $slip = $this->actingAs($admin)->get(route('fee-payments.slip.download', $payment->payment_batch_id));

    $slip->assertSuccessful()->assertHeader('Content-Type', 'application/pdf');
    expect($slip->getContent())->toStartWith('%PDF');

    $this->get(route('fee-receipts.verify', ['code' => $payment->verification_code]))
        ->assertSuccessful()
        ->assertSee('মোট ছাড় (Discount)');
});

it('lowers the amount on the admin form as discounts are typed and saves them', function () {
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
        ->assertSchemaStateSet(['amount_paid' => '800.00'])
        ->set("data.invoice_waivers.invoice_{$february->id}.waiver", 300)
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

it('shows a form error for a discount above the due', function () {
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
        ->set("data.invoice_waivers.invoice_{$invoice->id}.waiver", 600)
        ->call('create')
        ->assertHasFormErrors(["invoice_waivers.invoice_{$invoice->id}.waiver" => 'max']);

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
        ->set("data.invoice_waivers.invoice_{$invoice->id}.waiver", 250)
        ->assertSchemaStateSet(['amount_paid' => '750.00'])
        ->fillForm(['payment_method' => PaymentMethod::Cash->value])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($invoice->fresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->waiver_amount->toBe('250.00')
        ->waiver_by->toBe($teacher->user->id);
});
