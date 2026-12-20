<?php

use App\Enums\ClassTeacherSignatureMode;
use App\Enums\Gender;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\SectionsRelationManager;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\Section;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\ClassTeacherSignatures;
use App\Support\PdfImage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function signingTeacher(string $name): TeacherProfile
{
    return TeacherProfile::factory()->create([
        'signature' => UploadedFile::fake()->image("{$name}.png", 300, 100)->storeAs('teacher-profiles/signatures', "{$name}.png", 'public'),
    ]);
}

function signaturePathOf(TeacherProfile $teacher): string
{
    return PdfImage::path($teacher->signature);
}

beforeEach(function () {
    Storage::fake('public');

    $this->classTeacher = signingTeacher('class');
    $this->teacherA = signingTeacher('a');
    $this->teacherB = signingTeacher('b');

    $this->class = Classes::create([
        'name' => 'Class 6',
        'order' => 6,
        'has_section' => true,
        'class_teacher_id' => $this->classTeacher->id,
        'marksheet_teacher_signature' => ClassTeacherSignatureMode::BySection,
        'exam_sheet_teacher_signature' => ClassTeacherSignatureMode::BySection,
    ]);
    $this->sectionA = Section::create(['class_id' => $this->class->id, 'name' => 'Section A', 'class_teacher_id' => $this->teacherA->id]);
    $this->sectionB = Section::create(['class_id' => $this->class->id, 'name' => 'B', 'class_teacher_id' => $this->teacherB->id]);
    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual Exam'])->id,
        'class_id' => $this->class->id,
        'session_year' => 2026,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-10',
    ]);

    $this->marksheetOf = function (?Section $section): Marksheet {
        $student = StudentProfile::create([
            'user_id' => User::factory()->create()->id,
            'roll_no' => 1,
            'current_class_id' => $this->class->id,
            'current_section_id' => $section?->id,
            'session_year' => 2026,
            'gender' => Gender::Male,
            'status' => StudentStatus::Active,
        ]);

        return Marksheet::create(['student_id' => $student->id, 'exam_id' => $this->exam->id]);
    };
    $this->marksheetSignature = fn (?Section $section): ?string => ClassTeacherSignatures::forMarksheet(($this->marksheetOf)($section)->fresh());
    $this->sheetSignatures = fn (?Section $section = null): array => ClassTeacherSignatures::forSheet($this->exam->fresh(), $section);
});

it('signs a marksheet by the class teacher of the student\'s section', function () {
    expect(($this->marksheetSignature)($this->sectionA))->toBe(signaturePathOf($this->teacherA))
        ->and(($this->marksheetSignature)($this->sectionB))->toBe(signaturePathOf($this->teacherB))
        ->and(($this->marksheetSignature)(null))->toBe(signaturePathOf($this->classTeacher));
});

it('signs everything by the class\'s teacher unless the class is set to by section', function () {
    $class = Classes::create(['name' => 'Class 7', 'order' => 7, 'has_section' => true, 'class_teacher_id' => $this->classTeacher->id])->fresh();

    expect($class->marksheet_teacher_signature)->toBe(ClassTeacherSignatureMode::ClassTeacher)
        ->and($class->exam_sheet_teacher_signature)->toBe(ClassTeacherSignatureMode::ClassTeacher);

    $this->class->update(['marksheet_teacher_signature' => ClassTeacherSignatureMode::ClassTeacher]);

    expect(($this->marksheetSignature)($this->sectionA))->toBe(signaturePathOf($this->classTeacher))
        ->and(($this->sheetSignatures)())->toHaveCount(2);

    $this->class->update(['exam_sheet_teacher_signature' => ClassTeacherSignatureMode::ClassTeacher]);

    expect(($this->sheetSignatures)())->toBe([['path' => signaturePathOf($this->classTeacher), 'label' => null]])
        ->and(($this->sheetSignatures)($this->sectionA))->toBe([['path' => signaturePathOf($this->classTeacher), 'label' => null]]);
});

it('signs by the class\'s teacher once the class no longer has sections', function () {
    $this->class->update(['has_section' => false]);

    expect(($this->marksheetSignature)($this->sectionA))->toBe(signaturePathOf($this->classTeacher))
        ->and(($this->sheetSignatures)())->toHaveCount(1);
});

it('leaves the space blank for a section that is not ticked to sign', function () {
    $this->sectionB->update(['signs_marksheets' => false, 'signs_exam_sheets' => false]);

    expect(($this->marksheetSignature)($this->sectionA))->toBe(signaturePathOf($this->teacherA))
        ->and(($this->marksheetSignature)($this->sectionB))->toBeNull()
        ->and(($this->sheetSignatures)())->toBe([['path' => signaturePathOf($this->teacherA), 'label' => 'Section A']])
        ->and(($this->sheetSignatures)($this->sectionB))->toBe([['path' => null, 'label' => null]]);

    $this->sectionA->update(['signs_exam_sheets' => false]);

    expect(($this->sheetSignatures)())->toBe([['path' => null, 'label' => null]]);
});

it('falls back to the class\'s teacher only when the section has no teacher, not when the signature is missing', function () {
    $this->sectionA->update(['class_teacher_id' => null]);
    $this->teacherB->update(['signature' => null]);

    expect(($this->marksheetSignature)($this->sectionA))->toBe(signaturePathOf($this->classTeacher))
        ->and(($this->marksheetSignature)($this->sectionB))->toBeNull();
});

it('puts the signatures of a whole class\'s sheet side by side, a teacher of several sections once', function () {
    expect(($this->sheetSignatures)())->toBe([
        ['path' => signaturePathOf($this->teacherB), 'label' => 'Section B'],
        ['path' => signaturePathOf($this->teacherA), 'label' => 'Section A'],
    ])->and(($this->sheetSignatures)($this->sectionA))->toBe([['path' => signaturePathOf($this->teacherA), 'label' => null]]);

    Section::create(['class_id' => $this->class->id, 'name' => 'C', 'class_teacher_id' => $this->teacherB->id]);

    expect(($this->sheetSignatures)())->toBe([
        ['path' => signaturePathOf($this->teacherB), 'label' => 'Section B, Section C'],
        ['path' => signaturePathOf($this->teacherA), 'label' => 'Section A'],
    ]);

    Section::query()->update(['class_teacher_id' => $this->teacherB->id]);

    expect(($this->sheetSignatures)())->toBe([['path' => signaturePathOf($this->teacherB), 'label' => null]]);
});

it('keeps the section the student had in the exam\'s class after promotion', function () {
    $marksheet = ($this->marksheetOf)($this->sectionA);
    StudentClassHistory::create([
        'student_id' => $marksheet->student_id,
        'class_id' => $this->class->id,
        'section_id' => $this->sectionA->id,
        'roll_no' => 1,
        'session_year' => 2026,
        'status' => PromotionStatus::Promoted,
    ]);
    $nextClass = Classes::create(['name' => 'Class 7', 'order' => 7, 'has_section' => true]);
    $marksheet->student->update([
        'current_class_id' => $nextClass->id,
        'current_section_id' => Section::create(['class_id' => $nextClass->id, 'name' => 'B'])->id,
        'session_year' => 2027,
    ]);

    expect(ClassTeacherSignatures::forMarksheet($marksheet->fresh()))->toBe(signaturePathOf($this->teacherA));
});

it('prints a whole class\'s signatures in the sheet footer under their sections\' names', function () {
    $html = view('documents.partials.sheet-signatures', ['exam' => $this->exam->fresh()])->render();

    expect(substr_count($html, 'alt="Class Teacher Signature"'))->toBe(2)
        ->and($html)->toContain('Section A', 'Section B');
});

it('saves the class\'s choice and each section\'s teacher from the class page', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Livewire::test(EditClasses::class, ['record' => $this->class->id])
        ->fillForm(['level' => 'secondary', 'marksheet_teacher_signature' => ClassTeacherSignatureMode::ClassTeacher->value])
        ->call('save')
        ->assertHasNoFormErrors()
        ->fillForm(['has_section' => false])
        ->assertFormFieldHidden('marksheet_teacher_signature');

    expect($this->class->fresh()->marksheet_teacher_signature)->toBe(ClassTeacherSignatureMode::ClassTeacher)
        ->and($this->class->fresh()->exam_sheet_teacher_signature)->toBe(ClassTeacherSignatureMode::BySection);

    Livewire::test(SectionsRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->callAction(TestAction::make('edit')->table($this->sectionA), [
            'class_teacher_id' => $this->teacherB->id,
            'signs_marksheets' => false,
        ])
        ->assertHasNoFormErrors();

    expect($this->sectionA->fresh())
        ->class_teacher_id->toBe($this->teacherB->id)
        ->signs_marksheets->toBeFalse()
        ->signs_exam_sheets->toBeTrue();
});
