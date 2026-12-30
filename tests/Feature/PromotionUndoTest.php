<?php

use App\Actions\PromoteStudentsAction;
use App\Actions\UndoStudentPromotionAction;
use App\Enums\BatchYear;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\PromoteStudentsForClass;
use App\Filament\Teacher\Pages\TeacherPromoteStudentsForClass;
use App\Models\Classes;
use App\Models\FeePayment;
use App\Models\FeeType;
use App\Models\StudentClassHistory;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->year = (int) now()->year;
    $this->class8 = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->class9 = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true, 'batch_year' => BatchYear::First]);
    $this->student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student])->id,
        'roll_no' => 7,
        'current_class_id' => $this->class8->id,
        'session_year' => $this->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
});

function promoteUndoTestStudent(StudentProfile $student, Classes $to, int $roll): void
{
    app(PromoteStudentsAction::class)->handle([
        $student->id => ['status' => PromotionStatus::Promoted->value, 'class_id' => $to->id, 'section_id' => null, 'group_id' => null, 'roll_no' => $roll, 'remarks' => null],
    ], null);
}

it('puts the student back in the class, roll and session they had before the promotion', function () {
    promoteUndoTestStudent($this->student, $this->class9, 2);

    expect($this->student->fresh()->batch_session_year)->toBe($this->year + 1);

    app(UndoStudentPromotionAction::class)->handle($this->student->fresh(), null);

    $student = $this->student->fresh();

    expect($student->current_class_id)->toBe($this->class8->id)
        ->and($student->roll_no)->toBe(7)
        ->and($student->session_year)->toBe($this->year)
        ->and($student->batch_session_year)->toBeNull()
        ->and(StudentClassHistory::where('student_id', $student->id)->exists())->toBeFalse();
});

it('removes the unpaid invoices made since the promotion', function () {
    promoteUndoTestStudent($this->student, $this->class9, 2);
    $fee = FeeType::create(['name' => 'Session Fee', 'is_monthly' => false, 'is_active' => true]);
    StudentFeeInvoice::create(['student_id' => $this->student->id, 'fee_type_id' => $fee->id, 'year' => $this->year + 1, 'original_amount' => 900, 'discount_amount' => 0, 'fine_amount' => 0, 'waiver_amount' => 0, 'net_amount' => 900, 'status' => InvoiceStatus::Unpaid]);

    app(UndoStudentPromotionAction::class)->handle($this->student->fresh(), null);

    expect(StudentFeeInvoice::where('student_id', $this->student->id)->exists())->toBeFalse();
});

it('refuses to undo once money was taken on an invoice made since the promotion', function () {
    promoteUndoTestStudent($this->student, $this->class9, 2);
    $fee = FeeType::create(['name' => 'Session Fee', 'is_monthly' => false, 'is_active' => true]);
    $invoice = StudentFeeInvoice::create(['student_id' => $this->student->id, 'fee_type_id' => $fee->id, 'year' => $this->year + 1, 'original_amount' => 900, 'discount_amount' => 0, 'fine_amount' => 0, 'waiver_amount' => 0, 'net_amount' => 900, 'status' => InvoiceStatus::Partial]);
    FeePayment::create(['invoice_id' => $invoice->id, 'student_id' => $this->student->id, 'amount_paid' => 100, 'payment_method' => PaymentMethod::Cash, 'payment_date' => now()->toDateString(), 'receipt_no' => 'RCP-UNDO-1']);

    expect(app(UndoStudentPromotionAction::class)->blockingReason($this->student->fresh()))->not->toBeNull();

    expect(fn () => app(UndoStudentPromotionAction::class)->handle($this->student->fresh(), null))
        ->toThrow(ValidationException::class);

    expect($this->student->fresh()->current_class_id)->toBe($this->class9->id);
});

it('lets the admin undo from the promoted list of the promote page', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    Filament::setCurrentPanel('admin');
    promoteUndoTestStudent($this->student, $this->class9, 2);

    Livewire::withQueryParams(['classId' => $this->class8->id, 'year' => $this->year, 'list' => 'promoted'])
        ->test(PromoteStudentsForClass::class)
        ->assertCanSeeTableRecords([$this->student])
        ->callAction(TestAction::make('undoPromotion')->table($this->student))
        ->assertNotified('Promotion ফেরানো হয়েছে');

    expect($this->student->fresh()->current_class_id)->toBe($this->class8->id);
});

it('lets the class teacher undo a promotion into their own class', function () {
    Filament::setCurrentPanel('teacher');
    $teacher = createInvoiceTestTeacher('Class Nine Teacher', ['class_teacher_promote_students']);
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    promoteUndoTestStudent($this->student, $this->class9, 2);
    $this->actingAs($teacher->user);

    Livewire::withQueryParams(['classId' => $this->class8->id, 'year' => $this->year, 'list' => 'promoted'])
        ->test(TeacherPromoteStudentsForClass::class)
        ->assertActionVisible(TestAction::make('undoPromotion')->table($this->student))
        ->callAction(TestAction::make('undoPromotion')->table($this->student));

    expect($this->student->fresh()->current_class_id)->toBe($this->class8->id);
});

it('does not let a class teacher undo a promotion into another class', function () {
    Filament::setCurrentPanel('teacher');
    $teacher = createInvoiceTestTeacher('Class Nine Teacher', ['class_teacher_promote_students']);
    $this->class9->update(['class_teacher_id' => $teacher->id]);
    $class10 = Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);
    promoteUndoTestStudent($this->student, $class10, 2);
    $this->actingAs($teacher->user);

    Livewire::withQueryParams(['classId' => $this->class8->id, 'year' => $this->year, 'list' => 'promoted'])
        ->test(TeacherPromoteStudentsForClass::class)
        ->assertActionHidden(TestAction::make('undoPromotion')->table($this->student));
});

it('promotes a student who left and was set back to active from the profile, and can still undo it', function (string $oldStatus, string $newStatus) {
    $data = ['class_id' => null, 'section_id' => null, 'group_id' => null, 'roll_no' => null, 'remarks' => null];

    app(PromoteStudentsAction::class)->handle([$this->student->id => ['status' => $oldStatus, ...$data]], null);
    $this->student->fresh()->update(['status' => StudentStatus::Active]);

    if ($newStatus === PromotionStatus::Promoted->value) {
        $data = [...$data, 'class_id' => $this->class9->id, 'roll_no' => 2];
    }

    app(PromoteStudentsAction::class)->handle([$this->student->id => ['status' => $newStatus, ...$data]], null);

    expect(StudentClassHistory::where('student_id', $this->student->id)->sole()->status->value)->toBe($newStatus);

    app(UndoStudentPromotionAction::class)->handle($this->student->fresh(), null);

    expect($this->student->fresh())
        ->status->toBe(StudentStatus::Active)
        ->current_class_id->toBe($this->class8->id)
        ->session_year->toBe($this->year)
        ->and(StudentClassHistory::where('student_id', $this->student->id)->exists())->toBeFalse();
})->with([
    'graduated, then graduated again' => ['graduated', 'graduated'],
    'graduated, then promoted' => ['graduated', 'promoted'],
    'transferred, then promoted' => ['transferred', 'promoted'],
    'dropped, then promoted' => ['dropped', 'promoted'],
]);

it('keeps the leaving history of earlier sessions', function () {
    StudentClassHistory::create(['student_id' => $this->student->id, 'class_id' => $this->class8->id, 'roll_no' => 7, 'session_year' => $this->year - 1, 'status' => PromotionStatus::Dropped]);

    promoteUndoTestStudent($this->student, $this->class9, 2);

    expect(StudentClassHistory::where('student_id', $this->student->id)->orderBy('session_year')->pluck('session_year')->all())
        ->toBe([$this->year - 1, $this->year]);
});
