<?php

use App\Actions\BuildCombinedClassMarksheetPdfAction;
use App\Actions\BuildExamResultReport;
use App\Actions\BuildExamResultReportPdfAction;
use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildExamTabulationSheetPdfAction;
use App\Actions\CalculateExamRankings;
use App\Enums\ClassLevel;
use App\Enums\ClassTeacherSignatureMode;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\TabulationSheetRelationManager;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\SchoolSetting;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 6', 'level' => ClassLevel::Secondary, 'order' => 6, 'has_section' => true, 'has_group' => false]);
    $this->sectionB = Section::create(['class_id' => $this->class->id, 'name' => 'Section B']);
    $this->sectionA = Section::create(['class_id' => $this->class->id, 'name' => 'Section A']);
    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual'])->id,
        'class_id' => $this->class->id,
        'session_year' => 2026,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-10',
    ]);
    $subject = Subject::create(['name' => 'Bangla', 'has_mcq' => false]);
    ClassGroupSubject::create(['class_id' => $this->class->id, 'subject_id' => $subject->id, 'subject_type' => SubjectType::Compulsory]);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $subject->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);

    foreach ([['Asha', $this->sectionA, 1, 70], ['Babul', $this->sectionB, 1, 90], ['Anik', $this->sectionA, 2, 80]] as [$name, $section, $roll, $marks]) {
        $student = StudentProfile::create([
            'user_id' => User::factory()->create(['name' => $name])->id,
            'roll_no' => $roll,
            'current_class_id' => $this->class->id,
            'current_section_id' => $section->id,
            'session_year' => 2026,
            'gender' => Gender::Male,
            'status' => StudentStatus::Active,
        ]);
        StudentResult::create(['exam_id' => $this->exam->id, 'subject_id' => $subject->id, 'class_id' => $this->class->id, 'student_id' => $student->id, 'written_marks' => $marks]);
    }

    app(CalculateExamRankings::class)->execute($this->exam);

    $this->pageCount = fn (string $pdf): int => preg_match_all('/\/Type\s*\/Page\b/', $pdf);
});

it('builds one section\'s sheet with its own students and both ranks', function () {
    $builder = app(BuildExamTabulationSheetDetail::class);
    $detail = $builder->handle($this->exam, $builder->rankings($this->exam)->where('section_id', $this->sectionA->id), $this->sectionA);

    expect($detail['rows']->pluck('name')->all())->toBe(['Asha', 'Anik'])
        ->and($detail['rows']->pluck('class_rank')->all())->toBe([3, 2])
        ->and($detail['rows']->pluck('section_rank')->all())->toBe([2, 1])
        ->and(view($detail['view'], $detail)->render())->toContain('- Section A</div>')->not->toContain('Babul');
});

it('starts each section on its own page only when the sections are kept apart', function () {
    $action = app(BuildExamTabulationSheetPdfAction::class);

    expect(($this->pageCount)($action->handle($this->exam)))->toBe(1)
        ->and(($this->pageCount)($action->handle($this->exam, separateSections: true)))->toBe(2)
        ->and(($this->pageCount)($action->handle($this->exam, section: $this->sectionB)))->toBe(1);
});

it('builds the exam report and the sheets with the sections\' teachers signing', function () {
    $this->class->update(['exam_sheet_teacher_signature' => ClassTeacherSignatureMode::BySection]);
    $exam = $this->exam->fresh();

    expect(view('documents.exam-result-report', app(BuildExamResultReport::class)->handle($exam))->render())->toContain('Section A', 'Section B')
        ->and(app(BuildExamResultReportPdfAction::class)->handle($exam))->toStartWith('%PDF')
        ->and(app(BuildExamTabulationSheetPdfAction::class)->handle($exam, separateSections: true))->toStartWith('%PDF');
});

it('signs each page of a joined PDF by that page\'s own class teacher', function () {
    Storage::fake('public');
    foreach ([$this->sectionA, $this->sectionB] as $index => $section) {
        // Different sizes, so the PDF keeps them as two images.
        $signature = UploadedFile::fake()->image("{$index}.png", 300 + $index * 30, 100)->store('signatures', 'public');
        $section->update(['class_teacher_id' => TeacherProfile::factory()->create(['signature' => $signature])->id]);
    }
    $this->class->update(['exam_sheet_teacher_signature' => ClassTeacherSignatureMode::BySection, 'marksheet_teacher_signature' => ClassTeacherSignatureMode::BySection]);
    $exam = $this->exam->fresh();

    // The images drawn by each page's content, in page order - the signature comes first in the footer.
    $signaturesByPage = function (string $pdf): array {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        return collect($streams[1])
            ->map(fn (string $stream): string => (string) @gzuncompress($stream))
            ->filter(fn (string $content): bool => (bool) preg_match('/\/I\d+ Do/', $content))
            ->map(fn (string $content): array => preg_match_all('/\/I\d+ Do/', $content, $images) ? $images[0] : [])
            ->values()
            ->all();
    };

    $sheetPages = $signaturesByPage(app(BuildExamTabulationSheetPdfAction::class)->handle($exam, separateSections: true));

    expect($sheetPages)->toHaveCount(2)
        ->and($sheetPages[0])->toHaveCount(1)
        ->and($sheetPages[1])->toHaveCount(1)
        ->and($sheetPages[0])->not->toBe($sheetPages[1]);

    foreach (StudentProfile::all() as $student) {
        Marksheet::create(['student_id' => $student->id, 'exam_id' => $exam->id, 'is_generated' => true]);
    }
    SchoolSetting::set(Marksheet::SHOW_QR_SETTING, '0');

    // By roll: Asha (A), Babul (B), Anik (A).
    [$asha, $babul, $anik] = $signaturesByPage(app(BuildCombinedClassMarksheetPdfAction::class)->handle($exam->class, $exam));
    $ownImages = fn (array $page, array ...$others): array => array_values(array_diff($page, ...$others));

    expect($ownImages($asha, $babul))->toHaveCount(1)
        ->and($ownImages($babul, $asha))->toHaveCount(1)
        ->and($ownImages($anik, $asha))->toBe([]);
});

it('keeps students without a section on a last page of their own', function () {
    $this->exam->meritRankings()->where('section_id', $this->sectionB->id)->update(['section_id' => null]);

    expect(($this->pageCount)(app(BuildExamTabulationSheetPdfAction::class)->handle($this->exam, separateSections: true)))->toBe(2);
});

it('names the file after the section chosen', function (?string $choice, string $fileName) {
    $section = match ($choice) {
        'A' => ['section' => $this->sectionA->id],
        'separate' => ['section' => 'separate'],
        default => [],
    };

    $response = $this->get(route('exams.tabulation-sheet.download', ['exam' => $this->exam, ...$section]))->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain($fileName);
})->with([
    'whole class' => [null, 'tabulation-sheet-Class-6-Annual-2026.pdf'],
    'one section' => ['A', 'tabulation-sheet-Class-6-Annual-2026-Section-A.pdf'],
    'sections apart' => ['separate', 'tabulation-sheet-Class-6-Annual-2026-section-wise.pdf'],
]);

it('finds no sheet for another class\'s section or one without ranked students', function () {
    $otherSection = Section::create(['class_id' => Classes::create(['name' => 'Class 7', 'order' => 7])->id, 'name' => 'A']);
    $emptySection = Section::create(['class_id' => $this->class->id, 'name' => 'Section C']);

    $this->get(route('exams.tabulation-sheet.download', ['exam' => $this->exam, 'section' => $otherSection->id]))->assertNotFound();
    $this->get(route('exams.tabulation-sheet.download', ['exam' => $this->exam, 'section' => $emptySection->id]))->assertNotFound();
});

it('offers the whole class both ways and each section in the download form', function () {
    $page = fn () => Livewire::test(TabulationSheetRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class]);
    $url = fn (array $extra = []): string => route('exams.tabulation-sheet.download', ['exam' => $this->exam, 'pageSize' => 'A4', 'orientation' => 'L', 'subjectLanguage' => 'en', ...$extra]);
    $download = TestAction::make('downloadTabulationSheet')->table();

    $page()->mountAction($download)->assertMountedActionModalSee(['একসাথে এক তালিকায়', 'প্রতি সেকশন আলাদা পাতায়', 'শুধু Section A', 'শুধু Section B']);
    $page()->callAction($download)->assertRedirect($url());
    $page()->callAction($download, ['section' => 'separate'])->assertRedirect($url(['section' => 'separate']));
    $page()->callAction($download, ['section' => $this->sectionB->id])->assertRedirect($url(['section' => $this->sectionB->id]));
});
