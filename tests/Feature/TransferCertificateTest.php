<?php

use App\Actions\TransferCertificates\BuildTransferCertificatePdfAction;
use App\Actions\TransferCertificates\CancelTransferCertificateAction;
use App\Actions\TransferCertificates\IssueTransferCertificateAction;
use App\Enums\Gender;
use App\Enums\Permissions\DocumentPermission;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Enums\TransferCertificateStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\ViewStudentProfile;
use App\Filament\Resources\TransferCertificates\Pages\ListTransferCertificates;
use App\Models\Classes;
use App\Models\FeeType;
use App\Models\Permission;
use App\Models\SchoolSetting;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\TransferCertificate;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    $this->class = Classes::create(['name' => 'Class Eight', 'order' => 8, 'is_active' => true]);
    $this->studentUser = User::factory()->create(['name' => 'Rafi Ahmed', 'user_type' => UserType::Student, 'is_active' => true]);
    $this->student = StudentProfile::create([
        'user_id' => $this->studentUser->id,
        'roll_no' => 7,
        'current_class_id' => $this->class->id,
        'session_year' => 2026,
        'gender' => Gender::Male,
        'father_name' => 'Karim Ahmed',
        'mother_name' => 'Salma Begum',
        'status' => StudentStatus::Active,
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function issueTc(StudentProfile $student, User $by, array $overrides = []): TransferCertificate
{
    return app(IssueTransferCertificateAction::class)->handle($student, [
        'reason' => TransferCertificateReason::GuardianTransfer,
        'conduct' => StudentConduct::Good,
        'leaving_date' => '2026-11-25',
        'issue_date' => '2026-11-28',
        ...$overrides,
    ], $by);
}

function unpaidInvoiceFor(StudentProfile $student, float $amount): void
{
    StudentFeeInvoice::create([
        'student_id' => $student->id,
        'fee_type_id' => FeeType::create(['name' => 'Tuition', 'is_active' => true])->id,
        'month' => 11,
        'year' => 2026,
        'original_amount' => $amount,
        'discount_amount' => 0,
        'fine_amount' => 0,
        'waiver_amount' => 0,
        'net_amount' => $amount,
        'status' => 'unpaid',
    ]);
}

it('issues a TC with the student details copied on and blocks the student login', function () {
    $certificate = issueTc($this->student, $this->admin);

    expect($certificate->tc_no)->toBe('TC-2026-0001')
        ->and(strlen($certificate->verification_code))->toBe(TransferCertificate::VERIFICATION_CODE_LENGTH)
        ->and($certificate->class_id)->toBe($this->class->id)
        ->and($certificate->roll_no)->toBe(7)
        ->and((float) $certificate->dues_amount)->toBe(0.0)
        ->and($certificate->issued_by)->toBe($this->admin->id)
        ->and($this->student->fresh()->status)->toBe(StudentStatus::Transferred)
        ->and((bool) $this->studentUser->fresh()->is_active)->toBeFalse()
        ->and(Activity::where('log_name', 'transfer_certificate')->where('event', 'created')->exists())->toBeTrue();

    $secondStudent = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 8,
        'current_class_id' => $this->class->id,
        'session_year' => 2026,
        'gender' => Gender::Female,
        'status' => StudentStatus::Active,
    ]);

    expect(issueTc($secondStudent, $this->admin)->tc_no)->toBe('TC-2026-0002');
});

it('still issues a TC when fees are due, only recording the dues', function () {
    unpaidInvoiceFor($this->student, 1500);

    $certificate = issueTc($this->student, $this->admin);

    expect((float) $certificate->dues_amount)->toBe(1500.0)
        ->and($certificate->isIssued())->toBeTrue();
});

it('allows only one valid TC per student', function () {
    issueTc($this->student, $this->admin);

    issueTc($this->student, $this->admin);
})->throws(ValidationException::class);

it('needs details for an "other" reason', function () {
    issueTc($this->student, $this->admin, ['reason' => TransferCertificateReason::Other]);
})->throws(ValidationException::class);

it('cancels a TC and gives the student back their status and login', function () {
    $certificate = issueTc($this->student, $this->admin);

    app(CancelTransferCertificateAction::class)->handle($certificate, 'Wrong student', $this->admin);

    expect($certificate->fresh()->status)->toBe(TransferCertificateStatus::Cancelled)
        ->and($certificate->fresh()->cancel_reason)->toBe('Wrong student')
        ->and($this->student->fresh()->status)->toBe(StudentStatus::Active)
        ->and((bool) $this->studentUser->fresh()->is_active)->toBeTrue();

    // A new TC can be issued once the wrong one is cancelled.
    expect(issueTc($this->student->fresh(), $this->admin)->isIssued())->toBeTrue();
});

it('builds the PDF, printing "all dues cleared" only when nothing is due', function () {
    $certificate = issueTc($this->student, $this->admin);
    app()->setLocale('bn');

    $html = view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render();
    expect($html)->toContain('TC-2026-0001')
        ->toContain('Karim Ahmed')
        ->toContain('সকল পাওনা পরিশোধিত');

    $certificate->update(['dues_amount' => 500]);
    expect(view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render())
        ->not->toContain('সকল পাওনা পরিশোধিত');

    expect(app(BuildTransferCertificatePdfAction::class)->handle($certificate->fresh()))->toStartWith('%PDF');
});

it('prints the head signatory title and institute seal from the settings in both languages', function () {
    SchoolSetting::set(SchoolSetting::HEAD_TITLE_SETTING, 'Principal');
    SchoolSetting::set(SchoolSetting::HEAD_TITLE_BN_SETTING, 'অধ্যক্ষ');
    $certificate = issueTc($this->student, $this->admin);

    app()->setLocale('bn');
    $bengali = view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render();
    app()->setLocale('en');
    $english = view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render();

    expect($bengali)->toContain('অধ্যক্ষ-এর স্বাক্ষর')
        ->toContain('প্রতিষ্ঠানের সীল')
        ->not->toContain('প্রধান শিক্ষকের স্বাক্ষর')
        ->and($english)->toContain('Signature of the Principal')
        ->toContain('Institute Seal');
});

it('prints the TC in English when asked, then goes back to the earlier locale', function () {
    $certificate = issueTc($this->student, $this->admin, ['reason' => TransferCertificateReason::AdmissionElsewhere]);
    $this->class->update(['name_bn' => 'অষ্টম শ্রেণি']);

    app()->setLocale('en');
    $english = view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render();
    app()->setLocale('bn');
    $bengali = view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render();

    expect($english)->toContain('TRANSFER CERTIFICATE')
        ->toContain('Rafi Ahmed')
        ->toContain('Class Eight')
        ->toContain('Admission to another institution')
        ->toContain('All dues to the institution have been cleared')
        ->toContain('28 November 2026')
        ->not->toContain('সকল পাওনা পরিশোধিত')
        ->and($bengali)->toContain('অষ্টম শ্রেণি')
        ->toContain('অন্য প্রতিষ্ঠানে ভর্তি')
        ->toContain('২৮/১১/২০২৬');

    app()->setLocale('en');
    expect(app(BuildTransferCertificatePdfAction::class)->handle($certificate->fresh(), 'bn'))->toStartWith('%PDF')
        ->and(app()->getLocale())->toBe('en');
});

it('serves the PDF only to users who may view TCs', function () {
    $certificate = issueTc($this->student, $this->admin);
    Permission::firstOrCreate(['name' => DocumentPermission::VIEW_TRANSFER_CERTIFICATES->value, 'guard_name' => 'web']);

    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);

    $this->actingAs($staff)->get(route('transfer-certificates.download', $certificate))->assertForbidden();

    $staff->givePermissionTo(DocumentPermission::VIEW_TRANSFER_CERTIFICATES->value);

    $this->actingAs($staff)->get(route('transfer-certificates.download', $certificate))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($staff)->get(route('transfer-certificates.download', ['transferCertificate' => $certificate, 'lang' => 'en']))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="transfer-certificate-TC-2026-0001-en.pdf"');

    $this->actingAs($staff)->get(route('transfer-certificates.download', ['transferCertificate' => $certificate, 'download' => 1]))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="transfer-certificate-TC-2026-0001-bn.pdf"');
});

it('shows a valid, cancelled or unknown TC on the public verification page', function () {
    $certificate = issueTc($this->student, $this->admin);

    $this->get(route('transfer-certificates.verify', ['code' => $certificate->verification_code]))
        ->assertOk()
        ->assertSee('বৈধ ছাড়পত্র')
        ->assertSee('TC-2026-0001')
        ->assertSee('<td>'.$this->student->idCardNumber().'</td>', false)
        ->assertSee('href="'.e($this->student->studentLoginUrl()).'"', false)
        ->assertDontSee('1500');

    $this->get(route('verify', ['code' => $certificate->formattedVerificationCode()]))
        ->assertRedirect(route('transfer-certificates.verify', ['code' => $certificate->verification_code]));

    app(CancelTransferCertificateAction::class)->handle($certificate, 'Issued by mistake', $this->admin);

    $this->get(route('transfer-certificates.verify', ['code' => $certificate->verification_code]))
        ->assertOk()
        ->assertSee('বাতিল করা হয়েছে');

    $this->get(route('transfer-certificates.verify', ['code' => 'ABCDEFGHJK']))->assertNotFound();
});

it('issues and cancels a TC from the student profile page', function () {
    $this->actingAs($this->admin);

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])
        ->assertActionVisible('issueTc')
        ->assertActionHidden('viewTcBn')
        ->assertActionHidden('downloadTcEn')
        ->callAction('issueTc', [
            'reason' => TransferCertificateReason::AdmissionElsewhere->value,
            'conduct' => StudentConduct::Excellent->value,
            'leaving_date' => '2026-11-20',
            'issue_date' => '2026-11-28',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $certificate = TransferCertificate::sole();
    expect($certificate->conduct)->toBe(StudentConduct::Excellent);

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])
        ->assertActionHidden('issueTc')
        ->assertActionVisible('viewTcBn')
        ->assertActionVisible('downloadTcBn')
        ->assertActionVisible('viewTcEn')
        ->assertActionVisible('downloadTcEn')
        ->assertActionHasUrl('viewTcEn', route('transfer-certificates.download', ['transferCertificate' => $certificate, 'lang' => 'en']))
        ->assertActionHasUrl('downloadTcBn', route('transfer-certificates.download', ['transferCertificate' => $certificate, 'lang' => 'bn', 'download' => 1]))
        ->callAction('cancelTc', ['cancel_reason' => 'Parents changed their mind'])
        ->assertHasNoActionErrors();

    expect($certificate->fresh()->status)->toBe(TransferCertificateStatus::Cancelled);
});

it('hides issuing and cancelling from users without those permissions', function () {
    foreach ([ProfilePermission::VIEW_STUDENT_PROFILES, DocumentPermission::VIEW_TRANSFER_CERTIFICATES, DocumentPermission::ISSUE_TRANSFER_CERTIFICATES, DocumentPermission::CANCEL_TRANSFER_CERTIFICATES] as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }

    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->givePermissionTo([ProfilePermission::VIEW_STUDENT_PROFILES->value, DocumentPermission::VIEW_TRANSFER_CERTIFICATES->value]);
    $this->actingAs($staff);

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])
        ->assertActionHidden('issueTc');

    $certificate = issueTc($this->student, $this->admin);

    Livewire::test(ListTransferCertificates::class)
        ->assertCanSeeTableRecords([$certificate])
        ->assertActionVisible(TestAction::make('viewTcEn')->table($certificate))
        ->assertActionVisible(TestAction::make('downloadTcBn')->table($certificate))
        ->assertActionHidden(TestAction::make('cancelTc')->table($certificate));

    $staff->givePermissionTo(DocumentPermission::CANCEL_TRANSFER_CERTIFICATES->value);

    Livewire::test(ListTransferCertificates::class)
        ->assertActionVisible(TestAction::make('cancelTc')->table($certificate));
});
