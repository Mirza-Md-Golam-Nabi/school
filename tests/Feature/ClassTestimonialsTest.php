<?php

use App\Actions\StudentCertificates\IssueClassTestimonialsAction;
use App\Actions\StudentCertificates\IssueStudentCertificateAction;
use App\Enums\CertificateWording;
use App\Enums\ExamConfigType;
use App\Enums\Permissions\DocumentPermission;
use App\Enums\PromotionStatus;
use App\Enums\StudentCertificateType;
use App\Enums\StudentConduct;
use App\Enums\UserType;
use App\Filament\Pages\InstituteSettings\CertificateSettingsPage;
use App\Filament\Resources\StudentCertificates\Pages\ClassTestimonials;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\FeeType;
use App\Models\SchoolSetting;
use App\Models\StudentCertificate;
use App\Models\StudentClassHistory;
use App\Models\StudentFeeInvoice;
use App\Models\StudentMeritRanking;
use App\Models\User;
use App\Support\CertificateSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($this->admin);
    $this->class = Classes::create(['name' => 'Class 5', 'name_bn' => 'পঞ্চম', 'order' => 5, 'is_active' => true]);
    $this->next = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true]);
    $this->year = now()->year;

    [$this->first, $this->second, $this->failed, $this->unranked] = array_map(
        fn (int $roll) => createInvoiceTestStudent($this->class, $roll),
        [1, 2, 3, 4],
    );

    $type = ExamType::create(['name' => 'Annual', 'is_active' => true]);
    $type->examTypeConfig()->create(['type' => ExamConfigType::Main]);
    $exam = Exam::create(['exam_type_id' => $type->id, 'class_id' => $this->class->id, 'session_year' => $this->year, 'start_date' => "{$this->year}-11-01", 'end_date' => "{$this->year}-11-20", 'is_published' => true]);

    foreach ([[$this->first, 5, 1], [$this->second, 4, 2], [$this->failed, 0, null]] as [$student, $gpa, $rank]) {
        StudentMeritRanking::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'class_id' => $this->class->id, 'total_marks' => 400, 'gpa' => $gpa, 'class_rank' => $rank]);
    }

    // The first one has already moved up and has another roll there.
    StudentClassHistory::create(['student_id' => $this->first->id, 'class_id' => $this->class->id, 'roll_no' => 1, 'session_year' => $this->year, 'status' => PromotionStatus::Promoted]);
    $this->first->update(['current_class_id' => $this->next->id, 'roll_no' => 50, 'session_year' => $this->year + 1]);
});

it('issues to everyone who passed, promoted or not, and only once', function () {
    Livewire::test(ClassTestimonials::class, ['classId' => $this->class->id, 'year' => $this->year])
        ->assertCanSeeTableRecords([$this->first, $this->second, $this->failed, $this->unranked], inOrder: true)
        ->callAction('issueToAllPassed', ['conduct' => StudentConduct::Good->value, 'issue_date' => today()->toDateString()])
        ->assertHasNoActionErrors()
        ->assertActionHidden('issueToAllPassed')
        ->assertActionVisible('downloadAllBn');

    expect(StudentCertificate::orderBy('roll_no')->pluck('roll_no', 'student_id')->all())->toBe([$this->first->id => 1, $this->second->id => 2]);
});

it('issues to the chosen students and tells who was skipped', function () {
    $result = app(IssueClassTestimonialsAction::class)->handle(
        $this->class, $this->year, ['conduct' => StudentConduct::Good], $this->admin, [$this->failed->id, $this->unranked->id],
    );

    expect($result['issued'])->toBe(1)
        ->and($result['skipped'])->toHaveCount(1)
        ->and(StudentCertificate::sole()->student_id)->toBe($this->unranked->id);

    Livewire::test(ClassTestimonials::class, ['classId' => $this->class->id, 'year' => $this->year])
        ->selectTableRecords([$this->second->id])
        ->callAction([['name' => 'issueToSelected', 'context' => ['table' => true, 'bulk' => true]]], ['conduct' => StudentConduct::Excellent->value, 'issue_date' => today()->toDateString()])
        ->assertHasNoActionErrors();

    expect(StudentCertificate::where('student_id', $this->second->id)->sole()->conduct)->toBe(StudentConduct::Excellent);
});

it('puts every testimonial of the class on its own page of one PDF', function () {
    app(IssueClassTestimonialsAction::class)->handle($this->class, $this->year, ['conduct' => StudentConduct::Good], $this->admin);
    $url = route('class-testimonials.download', ['class' => $this->class->id, 'sessionYear' => $this->year]);

    $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect(preg_match_all('/\/Type\s*\/Page\b/', $pdf))->toBe(2);

    $this->get(route('class-testimonials.download', ['class' => $this->next->id, 'sessionYear' => $this->year]))->assertNotFound();
    $this->actingAs(User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]))->get($url)->assertForbidden();
});

it('leaves board classes to the student page', function () {
    $class10 = Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);
    createInvoiceTestStudent($class10, 1);

    Livewire::test(ClassTestimonials::class, ['classId' => $class10->id, 'year' => $this->year])
        ->assertActionHidden('issueToAllPassed')
        ->assertSee('বোর্ড পরীক্ষার ফল একজন একজন করে');
});

it('opens only for those who may issue certificates', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->givePermissionTo(DocumentPermission::VIEW_STUDENT_CERTIFICATES->value);

    $this->get(ClassTestimonials::getUrl())->assertOk();
    $this->actingAs($staff)->get(ClassTestimonials::getUrl())->assertForbidden();
});

it('blocks certificates while fees are due only when the school chose so', function () {
    StudentFeeInvoice::create(['student_id' => $this->second->id, 'fee_type_id' => FeeType::create(['name' => 'Tuition', 'is_active' => true])->id, 'month' => 11, 'year' => $this->year, 'original_amount' => 500, 'discount_amount' => 0, 'fine_amount' => 0, 'waiver_amount' => 0, 'net_amount' => 500, 'status' => 'unpaid']);
    $issue = fn () => app(IssueStudentCertificateAction::class)->handle($this->second, [], $this->admin);

    expect($issue()->isIssued())->toBeTrue();

    SchoolSetting::set(CertificateSettings::BLOCK_ON_DUES_SETTING, '1');

    expect($issue)->toThrow(ValidationException::class);
    expect(app(IssueClassTestimonialsAction::class)->handle($this->class, $this->year, ['conduct' => StudentConduct::Good], $this->admin))
        ->issued->toBe(1)
        ->skipped->toHaveCount(1);
});

it('prints the name, text and page the school set, and keeps earlier papers as they were', function () {
    $before = app(IssueStudentCertificateAction::class)->handle($this->second, [], $this->admin);
    $wordingKey = CertificateSettings::wordingKey(CertificateWording::Testimonial, 'bn');
    $titleKey = CertificateSettings::titleKey(StudentCertificateType::Testimonial, 'bn');

    Livewire::test(CertificateSettingsPage::class)
        ->fillForm([
            CertificateSettings::TESTIMONIAL_CLASSES_SETTING => [$this->next->id, $this->class->id],
            CertificateSettings::SHOW_GPA_SETTING => false,
            $titleKey => '৫ম শ্রেণি পাসের সনদ',
            $wordingKey => '{নাম} {শ্রেণি} পাস করেছে।[ জিপিএ {জিপিএ}।]',
            CertificateSettings::orientationKey(StudentCertificateType::Testimonial) => 'P',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    app(IssueClassTestimonialsAction::class)->handle($this->class, $this->year, ['conduct' => StudentConduct::Good], $this->admin, [$this->second->id]);
    $testimonial = StudentCertificate::latest('id')->first();

    expect(CertificateSettings::testimonialClassIds())->toBe([$this->next->id, $this->class->id])
        ->and($testimonial->content['bn']['title'])->toBe('৫ম শ্রেণি পাসের সনদ')
        ->and($testimonial->content['bn']['body'])->toEndWith('<strong>পঞ্চম শ্রেণি</strong> পাস করেছে।')
        ->and($testimonial->gpa)->toBeNull()
        ->and(CertificateSettings::orientation(StudentCertificateType::Testimonial)->value)->toBe('P')
        ->and($before->fresh()->content)->toBe($before->content);

    // Emptied again, the first text comes back.
    Livewire::test(CertificateSettingsPage::class)->fillForm([$wordingKey => ''])->call('save')->assertHasNoFormErrors();
    expect(CertificateSettings::wording(CertificateWording::Testimonial, 'bn'))->toBe(CertificateWording::Testimonial->defaultText('bn'));
});

it('refuses a mistyped word or an unclosed bracket in the text', function (string $text) {
    $key = CertificateSettings::wordingKey(CertificateWording::StudentshipCurrent, 'bn');

    Livewire::test(CertificateSettingsPage::class)->fillForm([$key => $text])->call('save')->assertHasFormErrors([$key]);
})->with(['{নামম} পড়ে', '{নাম}[, {পিতা} পড়ে', '{নাম} {বোর্ড}']);

it('accepts every default text as it is', function () {
    Livewire::test(CertificateSettingsPage::class)->call('save')->assertHasNoFormErrors();

    foreach (CertificateWording::cases() as $wording) {
        expect(SchoolSetting::get(CertificateSettings::wordingKey($wording, 'bn')))->toBeEmpty();
    }
});
