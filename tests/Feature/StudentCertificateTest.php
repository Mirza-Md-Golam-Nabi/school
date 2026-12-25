<?php

use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
use App\Actions\StudentCertificates\IssueStudentCertificateAction;
use App\Enums\CertificatePurpose;
use App\Enums\CertificateStatus;
use App\Enums\Gender;
use App\Enums\Permissions\DocumentPermission;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\StudentCertificateType;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentCertificates\Pages\ListStudentCertificates;
use App\Filament\Resources\StudentProfiles\Pages\ViewStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\ViewStudentProfile as TeacherViewStudentProfile;
use App\Models\Classes;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\CertificateText;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->class = Classes::create(['name' => 'Class 5', 'name_bn' => 'পঞ্চম', 'order' => 5, 'is_active' => true]);
    $this->studentUser = User::factory()->create(['name' => 'Rafi Ahmed', 'user_type' => UserType::Student, 'is_active' => true]);
    $this->student = StudentProfile::create([
        'user_id' => $this->studentUser->id,
        'name_bn' => 'রাফি আহমেদ',
        'roll_no' => 7,
        'current_class_id' => $this->class->id,
        'session_year' => 2026,
        'gender' => Gender::Male,
        'father_name' => 'Karim Ahmed',
        'status' => StudentStatus::Active,
    ]);
});

/**
 * @param  array<string, mixed>  $data
 */
function issueStudentship(StudentProfile $student, User $by, array $data = []): StudentCertificate
{
    return app(IssueStudentCertificateAction::class)->handle($student, ['issue_date' => '2026-12-20', ...$data], $by);
}

it('issues a studentship certificate as often as needed without touching the student', function () {
    $first = issueStudentship($this->student, $this->admin, ['purpose' => CertificatePurpose::BankAccount]);
    $second = issueStudentship($this->student, $this->admin);

    expect($first->certificate_no)->toBe('SC-2026-0001')
        ->and($second->certificate_no)->toBe('SC-2026-0002')
        ->and(strlen($first->verification_code))->toBe(StudentCertificate::VERIFICATION_CODE_LENGTH)
        ->and($first->is_current_student)->toBeTrue()
        ->and($this->student->fresh()->status)->toBe(StudentStatus::Active)
        ->and((bool) $this->studentUser->fresh()->is_active)->toBeTrue();
});

it('writes the text in both languages and leaves out what the student does not have', function () {
    $content = issueStudentship($this->student, $this->admin, ['purpose' => CertificatePurpose::BankAccount])->content;

    expect($content['bn']['title'])->toBe('প্রত্যয়নপত্র')
        ->and($content['bn']['body'])->toContain('<strong>রাফি আহমেদ</strong>')
        ->toContain('<strong>পঞ্চম শ্রেণি</strong>')
        ->toContain('<strong>৭</strong>')
        ->toContain('ব্যাংক অ্যাকাউন্ট খোলা')
        ->not->toContain('মাতা')
        ->not->toContain('গ্রুপ')
        ->not->toContain('[')
        ->not->toContain('{')
        ->and($content['en']['body'])->toContain('<strong>son</strong> of <strong>Karim Ahmed</strong>')
        ->toContain('<strong>Class 5</strong>')
        ->toContain('opening a bank account')
        ->not->toContain('group')
        ->not->toContain('{');

    expect(issueStudentship($this->student, $this->admin)->content['en']['body'])->not->toContain('for the purpose of');
});

it('says a former student studied here', function () {
    $this->student->update(['status' => StudentStatus::Transferred]);

    $certificate = issueStudentship($this->student->fresh(), $this->admin);

    expect($certificate->is_current_student)->toBeFalse()
        ->and($certificate->content['bn']['body'])->toContain('শিক্ষার্থী ছিল')
        ->and($certificate->content['en']['body'])->toContain('was a student of this institution');
});

it('needs the purpose written when it is "other"', function () {
    issueStudentship($this->student, $this->admin, ['purpose' => CertificatePurpose::Other]);
})->throws(ValidationException::class);

it('escapes what is typed and keeps an unknown word as it is', function () {
    $html = CertificateText::fill('{name} <b> {wrong}[ - {group}[ ({roll})]]', ['name' => '<script>x</script>', 'group' => 'Science']);

    expect($html)->toBe('<strong>&lt;script&gt;x&lt;/script&gt;</strong> &lt;b&gt; {wrong} - <strong>Science</strong>')
        ->and(CertificateText::wordsNotIn('{name} {নাম} {roll} {wrong}', ['name']))->toBe(['roll', 'wrong']);
});

it('reprints what was issued after the profile changes', function () {
    $certificate = issueStudentship($this->student, $this->admin);
    $this->student->update(['name_bn' => 'অন্য নাম', 'roll_no' => 99]);
    app()->setLocale('bn');

    expect(view('documents.student-certificate', ['certificate' => $certificate->fresh(), 'isLandscape' => false])->render())
        ->toContain('রাফি আহমেদ')
        ->toContain('SC-2026-0001')
        ->toContain('২০/১২/২০২৬')
        ->not->toContain('অন্য নাম');

    foreach (['bn', 'en'] as $language) {
        expect(app(BuildStudentCertificatePdfAction::class)->handle($certificate->fresh(), $language))->toStartWith('%PDF');
    }
});

it('shows a valid, cancelled or unknown certificate on the public page', function () {
    $certificate = issueStudentship($this->student, $this->admin);
    $url = route('student-certificates.verify', ['code' => $certificate->verification_code]);

    $this->get($url)->assertOk()->assertSee('বৈধ প্রত্যয়নপত্র')->assertSee('SC-2026-0001')->assertSee('Rafi Ahmed');
    $this->get(route('verify', ['code' => $certificate->formattedVerificationCode()]))->assertRedirect($url);

    $certificate->cancel('Wrong student', $this->admin);

    $this->get($url)->assertOk()->assertSee('বাতিল করা হয়েছে');
    $this->get(route('student-certificates.verify', ['code' => 'ABCDEFGHJKMN']))->assertNotFound();
});

it('cannot be cancelled twice', function () {
    $certificate = issueStudentship($this->student, $this->admin);
    $certificate->cancel('Mistake', $this->admin);
    $certificate->cancel('Again', $this->admin);
})->throws(ValidationException::class);

it('issues from the profile page and lists the earlier ones there', function () {
    $this->actingAs($this->admin);

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])
        ->assertActionHidden('issuedCertificates')
        ->callAction('issueCertificate', [
            'type' => StudentCertificateType::Studentship->value,
            'purpose' => CertificatePurpose::Other->value,
            'purpose_note' => 'খেলার দল',
            'issue_date' => '2026-12-20',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect(StudentCertificate::sole()->content['bn']['body'])->toContain('খেলার দল');

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])
        ->mountAction('issuedCertificates')
        ->assertMountedActionModalSee('SC-2026-0001');
});

it('lists certificates and cancels one only with the permission', function () {
    $certificate = issueStudentship($this->student, $this->admin);

    Permission::firstOrCreate(['name' => ProfilePermission::VIEW_STUDENT_PROFILES->value, 'guard_name' => 'web']);
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->givePermissionTo([ProfilePermission::VIEW_STUDENT_PROFILES->value, DocumentPermission::VIEW_STUDENT_CERTIFICATES->value]);
    $this->actingAs($staff);

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])->assertActionHidden('issueCertificate');
    Livewire::test(ListStudentCertificates::class)
        ->assertCanSeeTableRecords([$certificate])
        ->assertActionVisible(TestAction::make('viewCertificateEn')->table($certificate))
        ->assertActionHidden(TestAction::make('cancelCertificate')->table($certificate));

    $staff->givePermissionTo(DocumentPermission::CANCEL_STUDENT_CERTIFICATES->value);

    Livewire::test(ListStudentCertificates::class)
        ->callAction(TestAction::make('cancelCertificate')->table($certificate), ['cancel_reason' => 'Mistake'])
        ->assertHasNoActionErrors();

    expect($certificate->fresh()->status)->toBe(CertificateStatus::Cancelled);
});

it('lets a class teacher issue to their own class only when the role is allowed', function () {
    $teacherUser = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher = TeacherProfile::factory()->create(['user_id' => $teacherUser->id]);
    $this->class->update(['class_teacher_id' => $teacher->id]);
    $otherStudent = createInvoiceTestStudent(Classes::create(['name' => 'Class 4', 'order' => 4, 'is_active' => true]), 1);

    $own = issueStudentship($this->student, $this->admin);
    $other = issueStudentship($otherStudent, $this->admin);

    Filament::setCurrentPanel(Filament::getPanel('teacher'));
    $this->actingAs($teacherUser);

    Livewire::test(TeacherViewStudentProfile::class, ['record' => $this->student->id])->assertActionHidden('issueCertificate');
    $this->get(route('student-certificates.download', $own))->assertForbidden();

    $teacherUser->givePermissionTo(DocumentPermission::CLASS_TEACHER_ISSUE_CERTIFICATES->value);

    Livewire::test(TeacherViewStudentProfile::class, ['record' => $this->student->id])
        ->assertActionVisible('issueCertificate')
        ->assertActionVisible('issuedCertificates');
    $this->get(route('student-certificates.download', $own))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('student-certificates.download', $other))->assertForbidden();
});

it('gives the admin role the certificate permissions, but no role the class teacher one', function () {
    $admin = Role::where('name', UserType::Admin->roleName())->sole();

    expect($admin->hasPermissionTo(DocumentPermission::ISSUE_STUDENT_CERTIFICATES->value))->toBeTrue()
        ->and(Permission::where('name', DocumentPermission::CLASS_TEACHER_ISSUE_CERTIFICATES->value)->sole()->roles)->toBeEmpty();
});
