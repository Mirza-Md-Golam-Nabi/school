<?php

use App\Actions\BuildFeeWaiverReportAction;
use App\Actions\MoveExtraFeeDiscountToWaiverAction;
use App\Actions\ProcessFeePaymentAction;
use App\Enums\FeeWaiverSource;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\FeeWaiverReport;
use App\Filament\Resources\StudentFeeInvoices\Widgets\FeeReconciliationWidget;
use App\Models\Classes;
use App\Models\FeePayment;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\StudentClassHistory;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The students and dates below are for session 2026.
    $this->travelTo('2026-06-15 10:00:00');

    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($this->admin);

    $this->classSix = Classes::create(['name' => 'Class Six', 'order' => 6, 'is_active' => true]);
    $this->classSeven = Classes::create(['name' => 'Class Seven', 'order' => 7, 'is_active' => true]);
    $this->tuition = FeeType::create(['name' => 'Tuition', 'is_monthly' => true, 'is_active' => true]);
    $this->exam = FeeType::create(['name' => 'Exam Fee', 'is_monthly' => false, 'is_active' => true]);
});

function waiverReportStudent(Classes $class, int $roll = 1): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'session_year' => 2026,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function waiverReportInvoice(StudentProfile $student, FeeType $feeType, float $amount, int $year = 2026, ?int $month = 1, float $discount = 0): StudentFeeInvoice
{
    return StudentFeeInvoice::create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'month' => $month,
        'year' => $year,
        'original_amount' => $amount + $discount,
        'discount_amount' => $discount,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $amount,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

function waiverReportCollect(StudentProfile $student, StudentFeeInvoice $invoice, float $cash, float $waiver, string $date, ?int $receivedBy, ?string $reason = null): FeePayment
{
    return app(ProcessFeePaymentAction::class)->handle([
        'student_id' => $student->id,
        'invoice_ids' => [$invoice->id],
        'total_waiver' => $waiver,
        'waiver_reason' => $reason,
        'amount_paid' => $cash,
        'receipt_no' => 'RCP-'.str()->random(6),
        'payment_method' => PaymentMethod::Cash->value,
        'payment_date' => $date,
        'received_by' => $receivedBy,
    ]);
}

it('records a counter waiver once, with the payment\'s date, receiver and reason', function () {
    $student = waiverReportStudent($this->classSix);
    $invoice = waiverReportInvoice($student, $this->tuition, 500);
    $teacher = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);

    $payment = waiverReportCollect($student, $invoice, 400, 100, '2026-03-05', $teacher->id, 'Poor family');

    $waiver = FeeWaiver::sole();

    expect((float) $waiver->amount)->toBe(100.0)
        ->and($waiver->source)->toBe(FeeWaiverSource::Counter)
        ->and($waiver->fee_payment_id)->toBe($payment->id)
        ->and($waiver->given_by)->toBe($teacher->id)
        ->and($waiver->given_at->toDateString())->toBe('2026-03-05')
        ->and($waiver->reason)->toBe('Poor family');

    $payment->delete();

    expect(FeeWaiver::count())->toBe(0)
        ->and((float) $invoice->fresh()->waiver_amount)->toBe(0.0);
});

it('records invoice waiver edits as changes that add up to the invoice\'s waiver', function () {
    $student = waiverReportStudent($this->classSix);
    $invoice = waiverReportInvoice($student, $this->tuition, 500);

    $invoice->update(['waiver_amount' => 200, 'waiver_by' => $this->admin->id, 'waiver_reason' => 'Sibling']);
    $invoice->update(['waiver_amount' => 150]);

    $rows = FeeWaiver::orderBy('id')->get();

    expect($rows->pluck('amount')->map(fn ($amount): float => (float) $amount)->all())->toBe([200.0, -50.0])
        ->and($rows->first()->source)->toBe(FeeWaiverSource::Invoice)
        ->and($rows->first()->reason)->toBe('Sibling')
        ->and((float) $rows->sum('amount'))->toBe((float) $invoice->fresh()->waiver_amount);
});

it('marks waivers moved from an old discount', function () {
    $student = waiverReportStudent($this->classSix);
    $invoice = waiverReportInvoice($student, $this->tuition, 500);

    $invoice->waiverSource = FeeWaiverSource::OldDiscount;
    $invoice->update(['waiver_amount' => 80]);

    expect(FeeWaiver::sole()->source)->toBe(FeeWaiverSource::OldDiscount);
});

it('rebuilds the rows of waivers given before the report existed', function () {
    $student = waiverReportStudent($this->classSix);
    $invoice = waiverReportInvoice($student, $this->tuition, 500);
    $payment = waiverReportCollect($student, $invoice, 300, 100, '2026-02-10', $this->admin->id);

    // Old data: the rows did not exist, and part of the waiver was typed on the invoice.
    FeeWaiver::query()->delete();
    $invoice->refresh()->forceFill(['waiver_amount' => 150, 'waiver_by' => $this->admin->id, 'waiver_reason' => 'Old note'])->saveQuietly();

    $this->artisan('fees:backfill-waivers')->expectsOutputToContain('--apply')->assertSuccessful();
    expect(FeeWaiver::count())->toBe(0);

    $this->artisan('fees:backfill-waivers --apply')->assertSuccessful();

    $counter = FeeWaiver::where('fee_payment_id', $payment->id)->sole();
    $estimated = FeeWaiver::where('is_estimated', true)->sole();

    expect((float) $counter->amount)->toBe(100.0)
        ->and($counter->given_at->toDateString())->toBe('2026-02-10')
        ->and($counter->is_estimated)->toBeFalse()
        ->and((float) $estimated->amount)->toBe(50.0)
        ->and($estimated->reason)->toBe('Old note');

    $this->artisan('fees:backfill-waivers')->expectsOutputToContain('nothing to do')->assertSuccessful();
});

it('dates a waiver moved from an old discount by its first payment when rebuilding the rows', function () {
    $student = waiverReportStudent($this->classSix);
    $invoice = waiverReportInvoice($student, $this->exam, 3500, month: null);
    waiverReportCollect($student, $invoice, 3500, 0, '2026-11-29', $this->admin->id);

    // Old data: the discount was moved to waiver before fee_waivers existed.
    $invoice->refresh()->forceFill([
        'waiver_amount' => 500,
        'waiver_reason' => MoveExtraFeeDiscountToWaiverAction::WAIVER_REASON.' (৳500.00)',
    ])->saveQuietly();
    FeeWaiver::query()->delete();

    $this->artisan('fees:backfill-waivers --apply')->assertSuccessful();

    $waiver = FeeWaiver::sole();

    expect((float) $waiver->amount)->toBe(500.0)
        ->and($waiver->source)->toBe(FeeWaiverSource::OldDiscount)
        ->and($waiver->given_at->toDateString())->toBe('2026-11-29')
        ->and($waiver->given_by)->toBe($this->admin->id)
        ->and($waiver->is_estimated)->toBeTrue()
        ->and(app(BuildFeeWaiverReportAction::class)->summary(['year' => 2026])['waiver'])->toBe(500.0);
});

it('adds up discount, waiver and default by the class of the invoice\'s session, fee type and giver', function () {
    $promoted = waiverReportStudent($this->classSeven);
    StudentClassHistory::create(['student_id' => $promoted->id, 'class_id' => $this->classSix->id, 'roll_no' => 4, 'session_year' => 2025, 'status' => 'promoted']);

    $lastYear = waiverReportInvoice($promoted, $this->tuition, 400, 2025, 12, discount: 100);
    $thisYear = waiverReportInvoice($promoted, $this->exam, 300, 2026, null);
    waiverReportCollect($promoted, $lastYear, 0, 400, '2026-01-02', $this->admin->id);
    $thisYear->update(['status' => InvoiceStatus::Defaulted, 'default_amount' => 300, 'defaulted_at' => '2026-02-01']);

    $report = app(BuildFeeWaiverReportAction::class);

    expect($report->summary([]))->toBe(['discount' => 100.0, 'waiver' => 400.0, 'default' => 300.0, 'total' => 800.0])
        ->and($report->byClass([])->all())->toBe([
            ['label' => 'Class Six', 'discount' => 100.0, 'waiver' => 400.0, 'default' => 0.0, 'total' => 500.0],
            ['label' => 'Class Seven', 'discount' => 0.0, 'waiver' => 0.0, 'default' => 300.0, 'total' => 300.0],
        ])
        ->and($report->byFeeType(['year' => 2025])->pluck('total', 'label')->all())->toBe(['Tuition' => 500.0])
        ->and($report->byGiver([])->all())->toBe([['label' => $this->admin->name, 'count' => 1, 'waiver' => 400.0]])
        ->and($report->summary(['class_id' => $this->classSeven->id])['total'])->toBe(300.0);
});

it('narrows waivers by the day they were given and by who gave them', function () {
    $student = waiverReportStudent($this->classSix);
    $teacher = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);

    waiverReportCollect($student, waiverReportInvoice($student, $this->tuition, 500, month: 1), 0, 100, '2026-01-10', $this->admin->id);
    waiverReportCollect($student, waiverReportInvoice($student, $this->tuition, 500, month: 2), 0, 70, '2026-02-10', $teacher->id);

    $report = app(BuildFeeWaiverReportAction::class);

    expect($report->summary(['from' => Carbon::parse('2026-02-01'), 'until' => Carbon::parse('2026-02-28')])['waiver'])->toBe(70.0)
        ->and($report->summary(['given_by' => $this->admin->id])['waiver'])->toBe(100.0);
});

it('lists the waivers on the report page and downloads it', function () {
    $student = waiverReportStudent($this->classSix);
    waiverReportCollect($student, waiverReportInvoice($student, $this->tuition, 500), 0, 100, '2026-01-10', $this->admin->id, 'Poor family');

    $this->get(FeeWaiverReport::getUrl())->assertSuccessful()->assertSee('Poor family');

    Livewire::test(FeeWaiverReport::class)
        ->filterTable('year', 2026)
        ->assertCanSeeTableRecords(FeeWaiver::all())
        ->assertViewHas('summary', fn (array $summary): bool => $summary['waiver'] === 100.0)
        ->filterTable('class_id', $this->classSeven->id)
        ->assertCountTableRecords(0)
        ->callAction('downloadExcel')
        ->assertFileDownloaded()
        ->callAction('downloadPdf')
        ->assertFileDownloaded();
});

it('lets the fee summary card show one year', function () {
    $student = waiverReportStudent($this->classSix);
    waiverReportInvoice($student, $this->tuition, 500, 2025);
    waiverReportInvoice($student, $this->tuition, 300, 2026);

    Livewire::test(FeeReconciliationWidget::class)
        ->assertSee('Fee হিসাব (সব সময়ের)')
        ->set('year', 2025)
        ->assertSee('2025 সালের invoice');
});
