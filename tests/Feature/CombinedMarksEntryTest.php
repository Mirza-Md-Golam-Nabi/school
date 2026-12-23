<?php

use App\Actions\BuildExamMarksSpreadsheetAction;
use App\Actions\CalculateWeightedResults;
use App\Actions\PublishCombinedMarksEntryExamsAction;
use App\Actions\ResolveCombinedMarksEntryExams;
use App\Enums\CountMethod;
use App\Enums\EmploymentStatus;
use App\Enums\ExamConfigType;
use App\Enums\Gender;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\EnterStudentMarks;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Teacher\Pages\EnterStudentMarks as TeacherEnterStudentMarks;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Notifications\ExamResultPublishedNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function combinedEntryExamType(string $name): ExamType
{
    $examType = ExamType::create(['name' => $name, 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $examType->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);

    return $examType;
}

function combinedEntryExam(Classes $class, ExamType $examType, string $startDate, Subject $subject, float $writtenTotal): Exam
{
    $exam = Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => $startDate,
        'end_date' => date('Y-m-d', strtotime("{$startDate} +1 day")),
        'is_published' => false,
    ]);

    ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'written_total' => $writtenTotal, 'total_marks' => $writtenTotal, 'pass_mark' => round($writtenTotal * 0.33)]);

    return $exam;
}

function combinedEntryStudent(Classes $class, int $rollNo): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => 'active',
    ]);
}

function combinedEntryResult(Exam $exam, Subject $subject, StudentProfile $student): ?StudentResult
{
    return StudentResult::where('exam_id', $exam->id)->where('subject_id', $subject->id)->where('student_id', $student->id)->first();
}

function combinedEntryPage(object $test, string $page = EnterStudentMarks::class): mixed
{
    return Livewire::test($page, ['examId' => $test->halfYearly->id, 'subjectId' => $test->subject->id, 'classId' => $test->class->id]);
}

/**
 * The Half Yearly page's downloaded file, as a worksheet to fill in.
 */
function combinedEntryDownload(object $test): Worksheet
{
    $page = combinedEntryPage($test)->instance();

    $contents = app(BuildExamMarksSpreadsheetAction::class)->handle(
        $test->halfYearly, $test->subject->id, $test->class->id, $page->getStudents(), $page->getSubjectConfig(), $page->marksAbsencePerPart(), $page->getAttendanceMarksEntry(), $page->getCombinedMarksEntries(),
    );

    $path = tempnam(sys_get_temp_dir(), 'combined-test').'.xlsx';
    file_put_contents($path, $contents);

    return IOFactory::load($path)->getSheetByName('Marks');
}

function combinedEntryUpload(object $test, Worksheet $sheet): mixed
{
    $path = tempnam(sys_get_temp_dir(), 'combined-upload').'.xlsx';
    (new Xlsx($sheet->getParent()))->save($path);

    return combinedEntryPage($test)
        ->callAction('uploadMarksSpreadsheet', ['file' => UploadedFile::fake()->createWithContent('marks.xlsx', file_get_contents($path))]);
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->subject = Subject::create(['name' => 'Bangla', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $this->subject->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);
    $this->student = combinedEntryStudent($this->class, 1);

    $tutorialType = combinedEntryExamType('Tutorial');
    $halfYearlyType = combinedEntryExamType('Half Yearly');

    $this->tutorial1 = combinedEntryExam($this->class, $tutorialType, now()->subDays(60)->toDateString(), $this->subject, 10);
    $this->tutorial2 = combinedEntryExam($this->class, $tutorialType, now()->subDays(30)->toDateString(), $this->subject, 10);
    $this->halfYearly = combinedEntryExam($this->class, $halfYearlyType, now()->toDateString(), $this->subject, 100);
    $this->halfYearly->update(['combined_marks_entry' => true]);

    // Tutorial 20% (two averaged) + Half Yearly 80%, out of 100.
    $rule = ResultRule::factory()->create(['name' => 'Half Yearly rule', 'target_exam_type_id' => $halfYearlyType->id, 'full_marks' => 100]);
    $rule->classes()->attach($this->class);
    $rule->components()->create(['exam_type_id' => $tutorialType->id, 'weight_percent' => 20, 'sort_order' => 0]);
    $rule->components()->create(['exam_type_id' => $halfYearlyType->id, 'weight_percent' => 80, 'sort_order' => 1]);
});

it('gives each Tutorial of the result its own column, only while the setting is on', function () {
    $entries = app(ResolveCombinedMarksEntryExams::class)->entriesFor($this->halfYearly, $this->subject->id);

    expect(collect($entries)->pluck('label')->all())->toBe(['Tutorial-1', 'Tutorial-2'])
        ->and(collect($entries)->pluck('exam_id')->all())->toBe([$this->tutorial1->id, $this->tutorial2->id])
        ->and($entries[0]['parts'])->toBe(['written_marks' => ['label' => 'CQ', 'max' => 10.0]])
        ->and($entries[0]['is_locked'])->toBeFalse();

    combinedEntryPage($this)->assertSee('Tutorial-1')->assertSee('Tutorial-2');

    $this->halfYearly->update(['combined_marks_entry' => false]);

    expect(app(ResolveCombinedMarksEntryExams::class)->entriesFor($this->halfYearly->fresh(), $this->subject->id))->toBe([]);
    combinedEntryPage($this)->assertDontSee('Tutorial-1');
});

it('names a lone Tutorial without a number and leaves out an exam not ticked for the result', function () {
    $this->halfYearly->update(['result_source_exam_ids' => [$this->tutorial2->id]]);

    $entries = app(ResolveCombinedMarksEntryExams::class)->entriesFor($this->halfYearly->fresh(), $this->subject->id);

    expect(collect($entries)->pluck('label')->all())->toBe(['Tutorial'])
        ->and($entries[0]['exam_id'])->toBe($this->tutorial2->id);
});

it('saves the Tutorial columns as the Tutorials\' own results, and the Half Yearly result adds them', function () {
    combinedEntryPage($this)
        ->set("marks.{$this->student->id}.written_marks", 80)
        ->set("combinedMarks.{$this->tutorial1->id}.{$this->student->id}.written_marks", 8)
        ->set("combinedMarks.{$this->tutorial2->id}.{$this->student->id}.written_marks", 6)
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotified('মার্ক্স সফলভাবে সেভ হয়েছে');

    expect((float) combinedEntryResult($this->halfYearly, $this->subject, $this->student)->written_marks)->toBe(80.0)
        ->and((float) combinedEntryResult($this->tutorial1, $this->subject, $this->student)->total_marks)->toBe(8.0)
        ->and((float) combinedEntryResult($this->tutorial2, $this->subject, $this->student)->total_marks)->toBe(6.0);

    app(CalculateWeightedResults::class)->execute($this->halfYearly);

    // Tutorials average 70% of 20 = 14, + 80% of 80 = 64.
    expect((float) combinedEntryResult($this->halfYearly, $this->subject, $this->student)->final_marks)->toBe(78.0);
});

it('marks a student absent in a Tutorial and saves no row for an untouched one', function () {
    combinedEntryPage($this)
        ->set("combinedMarks.{$this->tutorial1->id}.{$this->student->id}.is_absent", true)
        ->call('save')
        ->assertHasNoErrors();

    expect(combinedEntryResult($this->tutorial1, $this->subject, $this->student)->is_absent)->toBeTrue()
        ->and(combinedEntryResult($this->tutorial2, $this->subject, $this->student))->toBeNull();
});

it('refuses a Tutorial mark above the Tutorial\'s full marks and saves nothing', function () {
    combinedEntryPage($this)
        ->set("marks.{$this->student->id}.written_marks", 80)
        ->set("combinedMarks.{$this->tutorial1->id}.{$this->student->id}.written_marks", 12)
        ->call('save')
        ->assertHasErrors(["combinedMarks.{$this->tutorial1->id}.{$this->student->id}.written_marks"]);

    expect(combinedEntryResult($this->halfYearly, $this->subject, $this->student))->toBeNull()
        ->and(combinedEntryResult($this->tutorial1, $this->subject, $this->student))->toBeNull();
});

it('locks the column of a Tutorial whose result is published', function () {
    StudentResult::create(['exam_id' => $this->tutorial1->id, 'subject_id' => $this->subject->id, 'class_id' => $this->class->id, 'student_id' => $this->student->id, 'written_marks' => 5]);
    $this->tutorial1->update(['is_published' => true]);

    combinedEntryPage($this)
        ->set("combinedMarks.{$this->tutorial1->id}.{$this->student->id}.written_marks", 9)
        ->set("combinedMarks.{$this->tutorial2->id}.{$this->student->id}.written_marks", 7)
        ->call('save')
        ->assertHasNoErrors();

    expect((float) combinedEntryResult($this->tutorial1, $this->subject, $this->student)->written_marks)->toBe(5.0)
        ->and((float) combinedEntryResult($this->tutorial2, $this->subject, $this->student)->written_marks)->toBe(7.0);
});

it('locks every mark of a published exam, with or without the setting', function (bool $combined) {
    $this->halfYearly->update(['combined_marks_entry' => $combined, 'is_published' => true]);

    combinedEntryPage($this)
        ->assertSee('মার্কস লক করা আছে')
        ->assertActionHidden('uploadMarksSpreadsheet')
        ->assertActionVisible('downloadMarksSpreadsheet')
        ->set("marks.{$this->student->id}.written_marks", 80)
        ->call('save')
        ->assertNotified('রেজাল্ট প্রকাশিত - মার্কস লক করা আছে');

    expect(combinedEntryResult($this->halfYearly, $this->subject, $this->student))->toBeNull();
})->with(['setting on' => true, 'setting off' => false]);

it('lets the subject\'s teacher enter the Tutorial columns too', function () {
    Filament::setCurrentPanel('teacher');
    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);
    TeacherSubject::create(['teacher_id' => $teacher->id, 'class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'session_year' => $this->halfYearly->session_year]);
    $this->actingAs($teacher->user);

    combinedEntryPage($this, TeacherEnterStudentMarks::class)
        ->set("combinedMarks.{$this->tutorial2->id}.{$this->student->id}.written_marks", 9.5)
        ->call('save')
        ->assertHasNoErrors();

    expect((float) combinedEntryResult($this->tutorial2, $this->subject, $this->student)->written_marks)->toBe(9.5);
});

it('puts the Tutorial columns in the Excel file and saves them on upload', function () {
    StudentResult::create(['exam_id' => $this->tutorial1->id, 'subject_id' => $this->subject->id, 'class_id' => $this->class->id, 'student_id' => $this->student->id, 'written_marks' => 4]);

    $sheet = combinedEntryDownload($this);

    expect($sheet->rangeToArray('E1:I2', null, false, false))->toBe([
        ['CQ (100)', 'Absent', 'Tutorial-1 (10)', 'Tutorial-1 Absent', 'Tutorial-2 (10)'],
        [null, 'No', 4.0, 'No', null],
    ]);

    $sheet->setCellValue('E2', 70)->setCellValue('G2', 9)->setCellValue('I2', 8);

    combinedEntryUpload($this, $sheet)->assertHasNoActionErrors()->assertNotified('মার্কস আপলোড হয়েছে');

    expect((float) combinedEntryResult($this->halfYearly, $this->subject, $this->student)->written_marks)->toBe(70.0)
        ->and((float) combinedEntryResult($this->tutorial1, $this->subject, $this->student)->written_marks)->toBe(9.0)
        ->and((float) combinedEntryResult($this->tutorial2, $this->subject, $this->student)->written_marks)->toBe(8.0);
});

it('rejects a Tutorial cell above its full marks in the Excel file', function () {
    $sheet = combinedEntryDownload($this);
    $sheet->setCellValue('E2', 70)->setCellValue('G2', 15);

    combinedEntryUpload($this, $sheet)->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে');

    expect(combinedEntryResult($this->halfYearly, $this->subject, $this->student))->toBeNull();
});

it('leaves the Tutorial columns out of the Excel file while the setting is off, and still reads an older file', function () {
    $this->halfYearly->update(['combined_marks_entry' => false]);

    expect(combinedEntryDownload($this)->rangeToArray('E1:G1', null, false, false)[0])->toBe(['CQ (100)', 'Absent', null]);

    // A file without the Tutorial columns, uploaded with the setting on.
    $sheet = combinedEntryDownload($this);
    $sheet->setCellValue('E2', 66);
    $this->halfYearly->update(['combined_marks_entry' => true]);

    combinedEntryUpload($this, $sheet)->assertNotified('মার্কস আপলোড হয়েছে');

    expect((float) combinedEntryResult($this->halfYearly, $this->subject, $this->student)->written_marks)->toBe(66.0)
        ->and(combinedEntryResult($this->tutorial1, $this->subject, $this->student))->toBeNull();
});

it('skips a published Tutorial\'s column on upload and says so', function () {
    $this->tutorial1->update(['is_published' => true]);

    $sheet = combinedEntryDownload($this);
    $sheet->setCellValue('G2', 9)->setCellValue('I2', 8);

    combinedEntryUpload($this, $sheet)->assertNotified('মার্কস আপলোড হয়েছে');

    expect(combinedEntryResult($this->tutorial1, $this->subject, $this->student))->toBeNull()
        ->and((float) combinedEntryResult($this->tutorial2, $this->subject, $this->student)->written_marks)->toBe(8.0);
});

it('publishes the Tutorials with the Half Yearly, sending only the Half Yearly\'s notification', function () {
    Notification::fake();

    Livewire::test(EditExam::class, ['record' => $this->halfYearly->id])
        ->fillForm(['is_published' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->tutorial1->fresh()->is_published)->toBeTrue()
        ->and($this->tutorial2->fresh()->is_published)->toBeTrue();

    Notification::assertSentToTimes($this->student->user, ExamResultPublishedNotification::class, 1);
    Notification::assertSentTo($this->student->user, ExamResultPublishedNotification::class, fn (ExamResultPublishedNotification $notification): bool => $notification->exam->is($this->halfYearly));

    // The admin can still unpublish a Tutorial on its own.
    $this->tutorial1->update(['is_published' => false]);
    expect($this->halfYearly->fresh()->is_published)->toBeTrue();
});

it('does not publish the Tutorials when the setting is off', function () {
    Notification::fake();
    $this->halfYearly->update(['combined_marks_entry' => false]);

    Livewire::test(EditExam::class, ['record' => $this->halfYearly->id])
        ->fillForm(['is_published' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->tutorial1->fresh()->is_published)->toBeFalse();
});

it('calculates the unpublished Tutorials\' rankings along with the Half Yearly\'s', function () {
    foreach ([$this->tutorial1, $this->tutorial2, $this->halfYearly] as $exam) {
        StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $this->subject->id, 'class_id' => $this->class->id, 'student_id' => $this->student->id, 'written_marks' => 5]);
    }

    $this->tutorial2->update(['is_published' => true]);

    Livewire::test(EditExam::class, ['record' => $this->halfYearly->id])
        ->callAction('calculateRankings')
        ->assertNotified('Rankings Calculate সম্পন্ন');

    expect(StudentMeritRanking::where('exam_id', $this->halfYearly->id)->exists())->toBeTrue()
        ->and(StudentMeritRanking::where('exam_id', $this->tutorial1->id)->exists())->toBeTrue()
        ->and(StudentMeritRanking::where('exam_id', $this->tutorial2->id)->exists())->toBeFalse();
});

it('gives the Tutorials published with the Half Yearly its result publish date', function () {
    $this->halfYearly->update(['is_published' => true, 'result_published_on' => '2026-12-20']);

    app(PublishCombinedMarksEntryExamsAction::class)->handle($this->halfYearly);

    expect($this->tutorial1->fresh()->result_published_on->toDateString())->toBe('2026-12-20')
        ->and($this->tutorial2->fresh()->result_published_on->toDateString())->toBe('2026-12-20');
});
