<?php

use App\Actions\ProcessFeePaymentAction;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\InstituteSettings\PrintDocumentSettings;
use App\Filament\Plugins\FeePaymentSlipPlugin;
use App\Filament\Resources\FeePayments\Pages\ManageClassFeePayments;
use App\Filament\Student\Resources\FeeInvoices\Pages\ListFeeInvoices;
use App\Models\Classes;
use App\Models\FeePayment;
use App\Models\FeeType;
use App\Models\SchoolSetting;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

uses(RefreshDatabase::class);

function createSlipTestStudent(): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => 1,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function createSlipTestInvoice(StudentProfile $student, float $netAmount, ?int $month = null): StudentFeeInvoice
{
    $feeType = FeeType::create(['name' => 'Fee '.str()->random(4), 'is_monthly' => $month !== null, 'is_active' => true]);

    return StudentFeeInvoice::create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'month' => $month,
        'year' => now()->year,
        'original_amount' => $netAmount,
        'discount_amount' => 0,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $netAmount,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

it('assigns the same payment_batch_id to every payment created from one multi-invoice submission', function () {
    $student = createSlipTestStudent();
    $invoiceOne = createSlipTestInvoice($student, 300, month: 1);
    $invoiceTwo = createSlipTestInvoice($student, 200, month: 2);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoiceOne->id, $invoiceTwo->id],
        'amount_paid' => 500,
        'receipt_no' => 'RCP-BATCH1',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    $batchPayments = FeePayment::where('payment_batch_id', $firstPayment->payment_batch_id)->get();

    expect($firstPayment->payment_batch_id)->not->toBeNull()
        ->and($batchPayments)->toHaveCount(2)
        ->and($batchPayments->pluck('invoice_id')->sort()->values()->all())
        ->toEqual([$invoiceOne->id, $invoiceTwo->id]);
});

it('downloads a combined payment slip pdf listing every invoice in the batch', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    $student = createSlipTestStudent();
    $invoiceOne = createSlipTestInvoice($student, 300, month: 1);
    $invoiceTwo = createSlipTestInvoice($student, 200, month: 2);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoiceOne->id, $invoiceTwo->id],
        'amount_paid' => 500,
        'receipt_no' => 'RCP-BATCH2',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    $response = $this->actingAs($admin)->get(route('fee-payments.slip.download', $firstPayment->payment_batch_id));

    $response->assertStatus(Response::HTTP_OK);
    $response->assertHeader('Content-Type', 'application/pdf');

    $pdf = $response->getContent();
    expect($pdf)->toStartWith('%PDF');

    // A5 portrait media box is ~419.5 x 595.3 pt.
    preg_match('/\/MediaBox\s*\[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $mediaBox);
    expect((float) $mediaBox[1])->toBeGreaterThan(400.0)->toBeLessThan(440.0);
});

it('spells out the total paid amount in words on the slip', function () {
    $student = createSlipTestStudent();
    $invoiceOne = createSlipTestInvoice($student, 300, month: 1);
    $invoiceTwo = createSlipTestInvoice($student, 200, month: 2);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoiceOne->id, $invoiceTwo->id],
        'amount_paid' => 500,
        'receipt_no' => 'RCP-BATCH3',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    $payments = FeePayment::with(['student.user', 'student.class', 'student.section', 'student.group', 'invoice.feeType', 'receivedBy'])->where('payment_batch_id', $firstPayment->payment_batch_id)->get();

    $html = view('documents.fee-payment-slip', ['payments' => $payments])->render();

    expect($html)->toContain('In Words:')
        ->toContain('Five Hundred Taka Only');
});

it('aborts with 404 for an unknown payment batch id', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    $response = $this->actingAs($admin)->get(route('fee-payments.slip.download', 'non-existent-batch'));

    $response->assertStatus(Response::HTTP_NOT_FOUND);
});

it("prints the receiver's name above the Received By signature line", function () {
    $receiver = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true, 'name' => 'Slip Receiver Karim']);
    $student = createSlipTestStudent();
    $invoice = createSlipTestInvoice($student, 300, month: 1);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoice->id],
        'amount_paid' => 300,
        'receipt_no' => 'RCP-SIGNER',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
        'received_by' => $receiver->id,
    ]);

    $payments = FeePayment::with(['student.user', 'student.class', 'student.section', 'student.group', 'invoice.feeType', 'receivedBy'])
        ->where('payment_batch_id', $firstPayment->payment_batch_id)
        ->get();

    $html = view('documents.fee-payment-slip', ['payments' => $payments])->render();

    expect($html)->toContain('<div class="signer-name">Slip Receiver Karim</div>');
});

/**
 * Render the slip of the batch the given payment belongs to.
 */
function renderSlipHtml(FeePayment $firstPayment): string
{
    $payments = FeePayment::with(['student.user', 'student.class', 'student.section', 'student.group', 'invoice.feeType', 'receivedBy.teacherProfile'])
        ->where('payment_batch_id', $firstPayment->payment_batch_id)
        ->orderBy('id')
        ->get();

    return view('documents.fee-payment-slip', ['payments' => $payments])->render();
}

it("snapshots the student's whole outstanding balance before the payment on every slip line", function () {
    $student = createSlipTestStudent();
    $january = createSlipTestInvoice($student, 300, month: 1);
    $february = createSlipTestInvoice($student, 200, month: 2);
    createSlipTestInvoice($student, 400, month: 3);
    $partlyPaid = createSlipTestInvoice($student, 100, month: 4);

    app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$partlyPaid->id],
        'amount_paid' => 40,
        'receipt_no' => 'RCP-EARLIER',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    // Another student's dues never count.
    createSlipTestInvoice(createSlipTestStudent(), 999, month: 1);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$january->id, $february->id],
        'amount_paid' => 500,
        'receipt_no' => 'RCP-DUE',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    $batch = FeePayment::where('payment_batch_id', $firstPayment->payment_batch_id)->get();

    // 300 + 200 + 400 + (100 - 40) = 960
    expect($batch->pluck('total_due_before')->map(fn ($due): float => (float) $due)->unique()->all())->toBe([960.0])
        ->and(FeePayment::slipTotals($batch))->toBe(['total_due' => 960.0, 'waiver' => 0.0, 'paid' => 500.0, 'current_due' => 460.0]);
});

it('prints the total due first, then the paid lines, then the current due', function () {
    $student = createSlipTestStudent();
    $january = createSlipTestInvoice($student, 300, month: 1);
    createSlipTestInvoice($student, 200, month: 2);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$january->id],
        'amount_paid' => 300,
        'receipt_no' => 'RCP-ORDER',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    $html = renderSlipHtml($firstPayment);

    expect($html)->toMatch('/Total Due<\/td>\s*<td class="amount">৳ 500\.00<\/td>.*Paid Amount<\/th>.*Total Paid<\/td>\s*<td class="amount">৳ 300\.00<\/td>.*Current Due<\/td>\s*<td class="amount">৳ 200\.00<\/td>/s')
        ->toContain('Paid Amount In Words: Three Hundred Taka Only');
});

it('prints the student id beside the student name and the receipt number below it', function () {
    $student = createSlipTestStudent();
    $invoice = createSlipTestInvoice($student, 300, month: 1);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoice->id],
        'amount_paid' => 300,
        'receipt_no' => 'RCP-BESIDE',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    expect(renderSlipHtml($firstPayment))
        ->toMatch('/<tr>\s*<td class="label">Student Name<\/td>\s*<td>[^<]*<\/td>\s*<td class="label">Student ID<\/td>\s*<td>[^<]*<\/td>\s*<\/tr>\s*<tr>\s*<td class="label">Receipt No\.<\/td>\s*<td>RCP-BESIDE<\/td>/');
});

it('prints the student details two per row in a fixed order, leaving out the empty ones', function () {
    $student = createSlipTestStudent();
    $student->update(['guardian_phone' => '01712345678']);
    $invoice = createSlipTestInvoice($student, 300, month: 1);

    $payWith = fn (string $receiptNo): FeePayment => app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoice->id],
        'amount_paid' => 150,
        'receipt_no' => $receiptNo,
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    // No class, group, section or receiver: the rest close up, so Roll No and
    // Guardian Mobile share a row and Payment By is left alone on the last one.
    $html = renderSlipHtml($payWith('RCP-MOBILE'));

    expect($html)
        ->toMatch('/<td class="label">Receipt No\.<\/td>\s*<td>RCP-MOBILE<\/td>\s*<td class="label">Date<\/td>/')
        ->toMatch('/<tr>\s*<td class="label">Roll No<\/td>\s*<td>01<\/td>\s*<td class="label">Guardian Mobile<\/td>\s*<td>01712345678<\/td>\s*<\/tr>/')
        ->toMatch('/<tr>\s*<td class="label">Payment By<\/td>\s*<td colspan="3">Cash<\/td>\s*<\/tr>/')
        ->not->toContain('<td class="label">Class</td>')
        ->not->toContain('<td class="label">Group</td>')
        ->not->toContain('<td class="label">Section</td>')
        ->not->toContain('<td class="label">Received By</td>');

    $student->update(['guardian_phone' => null]);

    expect(renderSlipHtml($payWith('RCP-NO-MOBILE')))
        ->not->toContain('Guardian Mobile')
        ->toMatch('/<tr>\s*<td class="label">Roll No<\/td>\s*<td>01<\/td>\s*<td class="label">Payment By<\/td>\s*<td>Cash<\/td>\s*<\/tr>/');
});

it('leaves out the due rows on a slip paid before the due was recorded', function () {
    $student = createSlipTestStudent();
    $invoice = createSlipTestInvoice($student, 300, month: 1);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoice->id],
        'amount_paid' => 300,
        'receipt_no' => 'RCP-OLD',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);

    $firstPayment->update(['total_due_before' => null]);

    expect(renderSlipHtml($firstPayment))->toContain('Total Paid')
        ->not->toContain('Total Due')
        ->not->toContain('Current Due');
});

it("prints the school logo, the head's signature and the receiver's own signature in the footer", function () {
    Storage::fake('public');
    Storage::fake('local');

    $image = fn (): string => UploadedFile::fake()->image('image.png', 300, 100)->getContent();
    Storage::disk('public')->put('school/logo.png', $image());
    Storage::disk('public')->put('school/head-signature.png', $image());
    Storage::disk('public')->put('signatures/receiver.png', $image());
    SchoolSetting::set('school_logo', 'school/logo.png');
    SchoolSetting::set('principal_signature', 'school/head-signature.png');
    SchoolSetting::set(SchoolSetting::HEAD_TITLE_SETTING, 'Head Teacher');

    $receiver = User::factory()->create(['user_type' => UserType::Admin, 'signature' => 'signatures/receiver.png']);
    $student = createSlipTestStudent();
    $invoice = createSlipTestInvoice($student, 300, month: 1);

    $firstPayment = app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [$invoice->id],
        'amount_paid' => 300,
        'receipt_no' => 'RCP-SIGNED',
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
        'received_by' => $receiver->id,
    ]);

    $html = renderSlipHtml($firstPayment);

    expect($html)->toContain('<htmlpagefooter name="feeSlipFooter">')
        ->toContain('footer: html_feeSlipFooter')
        ->toContain('alt="Logo"')
        ->toContain('alt="Receiver Signature"')
        ->toContain('alt="Authorized Signature"')
        ->toContain('Head Teacher')
        ->toMatch('/<div class="powered-by">Powered by: NextFusion<\/div>\s*<\/htmlpagefooter>/');
});

it("uses a teacher receiver's profile signature, and an admin's or staff member's own", function () {
    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'signature' => 'signatures/unused.png']);
    TeacherProfile::factory()->create(['user_id' => $teacherUser->id, 'signature' => 'teacher-profiles/signatures/t.png']);
    $staffUser = User::factory()->create(['user_type' => UserType::Staff, 'signature' => 'signatures/s.png']);
    $unsignedUser = User::factory()->create(['user_type' => UserType::Admin]);

    expect($teacherUser->documentSignaturePath())->toBe('teacher-profiles/signatures/t.png')
        ->and($staffUser->documentSignaturePath())->toBe('signatures/s.png')
        ->and($unsignedUser->documentSignaturePath())->toBeNull();
});

/**
 * A paid slip of the student's own, in one batch.
 */
function paySlipTestInvoice(StudentProfile $student, string $receiptNo): FeePayment
{
    return app(ProcessFeePaymentAction::class)->handle([
        'invoice_ids' => [createSlipTestInvoice($student, 300, month: 1)->id],
        'amount_paid' => 300,
        'receipt_no' => $receiptNo,
        'student_id' => $student->id,
        'payment_method' => PaymentMethod::Cash,
        'payment_date' => now()->toDateString(),
    ]);
}

it('opens the slip page with print, share and download buttons in the admin panel', function () {
    Storage::fake('public');
    Storage::disk('public')->put('school/logo.png', UploadedFile::fake()->image('logo.png', 300, 100)->getContent());
    SchoolSetting::set('school_logo', 'school/logo.png');

    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $payment = paySlipTestInvoice(createSlipTestStudent(), 'RCP-PAGE');

    $response = $this->actingAs($admin)->get(route('filament.admin.fee-payments.slip', $payment->payment_batch_id));

    $response->assertOk()
        ->assertSee('id="slip-print"', false)
        ->assertSee('id="slip-share"', false)
        ->assertSee(route('fee-payments.slip.download', ['batchId' => $payment->payment_batch_id, 'download' => 1]), false)
        ->assertSee('RCP-PAGE')
        ->assertSee('Three Hundred Taka Only')
        ->assertSee('src="data:image/png;base64,', false)
        ->assertSee('src="data:image/svg+xml;base64,', false)
        ->assertDontSee('<barcode', false)
        ->assertDontSee('htmlpagefooter', false);
});

it('404s on the slip page of an unknown batch', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    $this->actingAs($admin)->get(route('filament.admin.fee-payments.slip', 'non-existent-batch'))->assertNotFound();
});

it('sends a guest from the slip page to the panel login', function () {
    $this->get(route('filament.student.fee-payments.slip', 'any-batch'))
        ->assertRedirect(Filament::getPanel('student')->getLoginUrl());
});

it('saves the slip pdf to the device only when a download is asked for', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $batchId = paySlipTestInvoice(createSlipTestStudent(), 'RCP-DL')->payment_batch_id;

    expect($this->actingAs($admin)->get(route('fee-payments.slip.download', $batchId))->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($this->get(route('fee-payments.slip.download', ['batchId' => $batchId, 'download' => 1]))->headers->get('Content-Disposition'))->toStartWith('attachment;');
});

it('opens the slip page of the panel being used from the payment list', function (string $panelId) {
    Filament::setCurrentPanel(Filament::getPanel($panelId));
    $payment = paySlipTestInvoice(createSlipTestStudent(), 'RCP-URL');

    expect(FeePaymentSlipPlugin::url($payment))
        ->toBe(route("filament.{$panelId}.fee-payments.slip", $payment->payment_batch_id))
        ->toContain("/{$panelId}/");
})->with(['admin', 'teacher', 'student']);

it('links the print button of the admin payment list to the slip page', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    $class = Classes::create(['name' => 'Class 6', 'numeric_name' => 6, 'order' => 6, 'is_active' => true]);
    $student = createSlipTestStudent();
    $student->update(['current_class_id' => $class->id]);
    $payment = paySlipTestInvoice($student, 'RCP-LIST');

    Livewire::withQueryParams(['class' => $class->id])
        ->test(ManageClassFeePayments::class)
        ->assertTableActionHasUrl('printSlip', FeePaymentSlipPlugin::url($payment), $payment);
});

it("lets a student open and download their own slip but never another student's", function () {
    $student = createSlipTestStudent();
    $ownBatch = paySlipTestInvoice($student, 'RCP-OWN')->payment_batch_id;
    $otherBatch = paySlipTestInvoice(createSlipTestStudent(), 'RCP-OTHER')->payment_batch_id;

    $this->actingAs($student->user);

    $this->get(route('filament.student.fee-payments.slip', $ownBatch))->assertOk()->assertSee('RCP-OWN');
    $this->get(route('fee-payments.slip.download', $ownBatch))->assertOk();
    $this->get(route('filament.student.fee-payments.slip', $otherBatch))->assertForbidden();
    $this->get(route('fee-payments.slip.download', $otherBatch))->assertForbidden();
});

it('shows the slip button in the student invoice details until the school switches it off', function () {
    $student = createSlipTestStudent();
    $payment = paySlipTestInvoice($student, 'RCP-BTN');

    $this->actingAs($student->user);
    Filament::setCurrentPanel(Filament::getPanel('student'));
    $slipUrl = FeePaymentSlipPlugin::url($payment);

    Livewire::test(ListFeeInvoices::class)
        ->mountTableAction('view', $payment->invoice)
        ->assertMountedActionModalSeeHtml($slipUrl);

    SchoolSetting::set(FeePayment::STUDENT_VIEW_SETTING, '0');

    Livewire::test(ListFeeInvoices::class)
        ->mountTableAction('view', $payment->invoice)
        ->assertMountedActionModalSee('RCP-BTN')
        ->assertMountedActionModalDontSeeHtml($slipUrl);

    $this->get($slipUrl)->assertForbidden();
});

it('saves whether students can view their slips from the print documents settings', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Livewire::test(PrintDocumentSettings::class)
        ->assertSchemaStateSet([FeePayment::STUDENT_VIEW_SETTING => true])
        ->fillForm([FeePayment::STUDENT_VIEW_SETTING => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(FeePayment::studentsCanViewSlips())->toBeFalse();
});
