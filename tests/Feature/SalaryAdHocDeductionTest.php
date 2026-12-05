<?php

use App\Actions\Salary\AddSalaryDeductionAction;
use App\Actions\Salary\RemoveSalaryDeductionAction;
use App\Actions\Salary\SummarizeSalaryMonthAbsenceAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\LeaveApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permissions\SalaryPermission;
use App\Enums\SalaryComponentType;
use App\Enums\SalaryDeductionReason;
use App\Enums\UserType;
use App\Filament\Resources\SalaryInvoices\Pages\ListSalaryInvoices;
use App\Filament\Teacher\Pages\MySalary;
use App\Models\Attendance;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\SalaryInvoice;
use App\Models\SalaryPayment;
use App\Models\SchoolAccount;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    $this->teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $this->teacher = TeacherProfile::create([
        'user_id' => $this->teacherUser->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    $this->invoice = SalaryInvoice::create([
        'invoice_no' => 'SAL-2026-10-0001',
        'profileable_type' => TeacherProfile::class,
        'profileable_id' => $this->teacher->id,
        'month' => 10,
        'year' => 2026,
        'gross_amount' => 20000,
        'deduction_amount' => 1000,
        'net_amount' => 19000,
        'status' => InvoiceStatus::Unpaid,
        'is_manual' => false,
    ]);

    // A recurring provident fund cut copied from the salary structure.
    $this->invoice->components()->create([
        'name' => 'Provident Fund',
        'type' => SalaryComponentType::Deduction,
        'amount' => 1000,
    ]);
});

function addDeduction(SalaryInvoice $invoice, User $by, SalaryDeductionReason $reason, float $amount, ?string $note = null): void
{
    app(AddSalaryDeductionAction::class)->handle($invoice, $reason, $amount, $note, $by);
}

it('adds a one-off deduction on top of the structure deductions and logs it', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::AdvanceRecovery, 2500, 'September advance');

    $invoice = $this->invoice->fresh();

    expect((float) $invoice->deduction_amount)->toBe(3500.0)
        ->and((float) $invoice->net_amount)->toBe(16500.0)
        ->and($invoice->deductions()->sole()->reason_type)->toBe(SalaryDeductionReason::AdvanceRecovery)
        ->and($invoice->deductions()->sole()->created_by)->toBe($this->admin->id);

    $activity = Activity::where('log_name', 'salary_deduction')->sole();
    expect($activity->causer_id)->toBe($this->admin->id)
        ->and($activity->description)->toContain('SAL-2026-10-0001');
});

it('keeps the structure deductions when a one-off deduction is removed', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::Fine, 500);

    app(RemoveSalaryDeductionAction::class)->handle($this->invoice->deductions()->sole(), $this->admin);

    $invoice = $this->invoice->fresh();

    expect((float) $invoice->deduction_amount)->toBe(1000.0)
        ->and((float) $invoice->net_amount)->toBe(19000.0)
        ->and(Activity::where('log_name', 'salary_deduction')->where('event', 'deleted')->exists())->toBeTrue();
});

it('refuses a deduction larger than the payable salary', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::Damage, 19000.01);
})->throws(ValidationException::class);

it('needs a written reason for an "other" deduction', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::Other, 100);
})->throws(ValidationException::class);

it('refuses to change deductions once a payment was made', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::Fine, 500);

    SalaryPayment::create([
        'salary_invoice_id' => $this->invoice->id,
        'amount_paid' => 1000,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
        'school_account_id' => SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 100000])->id,
    ]);

    expect(fn () => addDeduction($this->invoice->fresh(), $this->admin, SalaryDeductionReason::Fine, 100))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(RemoveSalaryDeductionAction::class)->handle($this->invoice->deductions()->sole(), $this->admin))
        ->toThrow(ValidationException::class);
});

it('adds a deduction from the salary invoice list', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListSalaryInvoices::class)
        ->callAction(TestAction::make('addDeduction')->table($this->invoice), [
            'reason_type' => SalaryDeductionReason::UnpaidLeave->value,
            'amount' => 1200,
            'reason' => '2 days over the limit',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect((float) $this->invoice->fresh()->net_amount)->toBe(17800.0);
});

it('shows the deduction buttons only to users with the deduction permission', function () {
    Permission::firstOrCreate(['name' => SalaryPermission::VIEW_SALARY_INVOICES->value, 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => SalaryPermission::MANAGE_SALARY_DEDUCTIONS->value, 'guard_name' => 'web']);

    $viewer = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $viewer->givePermissionTo(SalaryPermission::VIEW_SALARY_INVOICES->value);
    $this->actingAs($viewer);

    Livewire::test(ListSalaryInvoices::class)
        ->assertActionHidden(TestAction::make('addDeduction')->table($this->invoice));

    $viewer->givePermissionTo(SalaryPermission::MANAGE_SALARY_DEDUCTIONS->value);

    Livewire::test(ListSalaryInvoices::class)
        ->assertActionVisible(TestAction::make('addDeduction')->table($this->invoice));
});

it('summarises absent days and leave days past the yearly limit for the month', function () {
    foreach (['2026-10-05', '2026-10-06'] as $date) {
        Attendance::create([
            'attendable_type' => TeacherProfile::class,
            'attendable_id' => $this->teacher->id,
            'date' => $date,
            'status' => AttendanceStatus::Absent,
            'source' => AttendanceSource::Manual,
        ]);
    }

    $leaveType = LeaveType::factory()->create(['allowed_days_per_year' => 5]);

    foreach ([['2026-03-01', 4], ['2026-10-12', 3]] as [$from, $days]) {
        LeaveApplication::factory()->create([
            'applicant_type' => TeacherProfile::class,
            'applicant_id' => $this->teacher->id,
            'leave_type_id' => $leaveType->id,
            'from_date' => $from,
            'to_date' => $from,
            'total_days' => $days,
            'status' => LeaveApplicationStatus::Approved,
        ]);
    }

    expect(app(SummarizeSalaryMonthAbsenceAction::class)->handle($this->teacher, 10, 2026))
        ->toBe(['absent_days' => 2, 'over_limit_leave_days' => 2]);
});

it('shows the teacher each deduction and its reason on My Salary', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::AdvanceRecovery, 2500, 'September advance');

    $this->actingAs($this->teacherUser);
    Filament::setCurrentPanel('teacher');

    Livewire::test(MySalary::class)
        ->assertSee(SalaryDeductionReason::AdvanceRecovery->getLabel())
        ->assertSee('September advance');
});

it('opens the invoice details with its deductions', function () {
    addDeduction($this->invoice, $this->admin, SalaryDeductionReason::Fine, 300, 'Late thrice');
    $this->actingAs($this->admin);

    Livewire::test(ListSalaryInvoices::class)
        ->mountAction(TestAction::make('view')->table($this->invoice))
        ->assertHasNoErrors()
        ->assertSchemaComponentVisible('deductions', 'mountedActionSchema0');
});
