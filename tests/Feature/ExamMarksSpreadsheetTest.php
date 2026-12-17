<?php

use App\Actions\BuildExamMarksSpreadsheetAction;
use App\Actions\ImportExamMarksFromSpreadsheetAction;
use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\ResultComponentSource;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\EnterStudentMarks;
use App\Filament\Teacher\Pages\EnterStudentMarks as TeacherEnterStudentMarks;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ResultRule;
use App\Models\StudentAttendanceMark;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

function marksFileSubject(Classes $class, string $name, ?Subject $parent = null): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true, 'parent_subject_id' => $parent?->id]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function marksFileStudent(Classes $class, int $rollNo, string $name): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['name' => $name, 'user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => 'active',
    ]);
}

/**
 * The downloaded file of the Enter Marks page, as a worksheet to fill in.
 */
function marksFileDownload(object $test, ?Subject $subject = null): Worksheet
{
    $subject ??= $test->subject;
    $page = Livewire::test(EnterStudentMarks::class, ['examId' => $test->exam->id, 'subjectId' => $subject->id, 'classId' => $test->class->id])->instance();

    $contents = app(BuildExamMarksSpreadsheetAction::class)->handle(
        $test->exam, $subject->id, $test->class->id, $page->getStudents(), $page->getSubjectConfig(), $page->marksAbsencePerPart(), $page->getAttendanceMarksEntry(),
    );

    $path = tempnam(sys_get_temp_dir(), 'marks-test').'.xlsx';
    file_put_contents($path, $contents);

    return IOFactory::load($path)->getSheetByName('Marks');
}

/**
 * Uploads the (filled) worksheet on the admin Enter Marks page.
 */
function marksFileUpload(object $test, Worksheet $sheet, ?Subject $subject = null): mixed
{
    $subject ??= $test->subject;
    $path = tempnam(sys_get_temp_dir(), 'marks-upload').'.xlsx';
    (new Xlsx($sheet->getParent()))->save($path);

    return Livewire::test(EnterStudentMarks::class, ['examId' => $test->exam->id, 'subjectId' => $subject->id, 'classId' => $test->class->id])
        ->callAction('uploadMarksSpreadsheet', ['file' => UploadedFile::fake()->createWithContent('marks.xlsx', file_get_contents($path))]);
}

function marksFileResult(Exam $exam, Subject $subject, StudentProfile $student): ?StudentResult
{
    return StudentResult::where('exam_id', $exam->id)->where('subject_id', $subject->id)->where('student_id', $student->id)->first();
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->subject = marksFileSubject($this->class, 'Bangla');
    $this->first = marksFileStudent($this->class, 1, 'Rahim');
    $this->second = marksFileStudent($this->class, 2, 'Karim');

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);

    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'mcq_total' => 30, 'written_total' => 70, 'total_marks' => 100, 'pass_mark' => 33]);
});

it('downloads the subject\'s students with their saved marks, absence as Yes / No and a hidden ID column', function () {
    StudentResult::create(['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'class_id' => $this->class->id, 'student_id' => $this->first->id, 'mcq_marks' => 25, 'written_marks' => 50.5]);

    $sheet = marksFileDownload($this);

    expect($sheet->rangeToArray('A1:G3', null, false, false))->toBe([
        ['ID', 'Roll', 'Name', 'Section', 'CQ (70)', 'MCQ (30)', 'Absent'],
        [(string) $this->first->id, '1', 'Rahim', '-', 50.5, 25.0, 'No'],
        [(string) $this->second->id, '2', 'Karim', '-', null, null, 'No'],
    ])
        ->and($sheet->getColumnDimension('A')->getVisible())->toBeFalse()
        ->and($sheet->getParent()->getSheetByName('Info')->rangeToArray('A1:C1', null, false, false)[0])->toBe([$this->exam->id, $this->subject->id, $this->class->id]);
});

it('saves the uploaded marks, keeps a blank cell\'s marks and clears an absent student\'s', function () {
    StudentResult::create(['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'class_id' => $this->class->id, 'student_id' => $this->first->id, 'mcq_marks' => 25, 'written_marks' => 50]);

    $sheet = marksFileDownload($this);
    // Rahim: only MCQ changed, CQ left blank (keeps 50).
    $sheet->setCellValue('F2', 28)->setCellValue('E2', null);
    // Karim: Bengali digits.
    $sheet->setCellValue('F3', '২০')->setCellValue('E3', '৬৫.৫');

    marksFileUpload($this, $sheet)->assertHasNoActionErrors()->assertNotified('মার্কস আপলোড হয়েছে')->assertDispatched('marks-saved');

    expect(marksFileResult($this->exam, $this->subject, $this->first)->only(['mcq_marks', 'written_marks']))->toEqual(['mcq_marks' => 28, 'written_marks' => 50])
        ->and(marksFileResult($this->exam, $this->subject, $this->second)->only(['mcq_marks', 'written_marks']))->toEqual(['mcq_marks' => 20, 'written_marks' => 65.5]);

    $sheet = marksFileDownload($this);
    $sheet->setCellValue('F2', null)->setCellValue('E2', null)->setCellValue('G2', 'Yes');

    marksFileUpload($this, $sheet);

    expect(marksFileResult($this->exam, $this->subject, $this->first)->only(['mcq_marks', 'written_marks', 'is_absent']))
        ->toEqual(['mcq_marks' => null, 'written_marks' => null, 'is_absent' => true]);
});

it('saves nothing when one row has a mistake, and lists the mistakes', function (Closure $spoil, string $message) {
    $sheet = marksFileDownload($this);
    $sheet->setCellValue('F2', 20);
    $spoil($sheet, $this);

    $path = tempnam(sys_get_temp_dir(), 'marks-check').'.xlsx';
    (new Xlsx($sheet->getParent()))->save($path);
    $page = Livewire::test(EnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $this->subject->id, 'classId' => $this->class->id])->instance();

    $result = app(ImportExamMarksFromSpreadsheetAction::class)->handle(
        $path, $this->exam, $this->subject->id, $this->class->id, $page->getStudents(), $page->getSubjectConfig(), false, null, null,
    );

    expect($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0])->toContain($message)
        ->and(StudentResult::count())->toBe(0);

    marksFileUpload($this, $sheet)->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে')->assertNotDispatched('marks-saved');

    expect(StudentResult::count())->toBe(0);
})->with([
    'above full marks' => [fn (Worksheet $sheet) => $sheet->setCellValue('E3', 71), 'Row 3 (Roll 2): CQ-এ 0 থেকে 70-এর মধ্যে নম্বর লিখুন।'],
    'not a number' => [fn (Worksheet $sheet) => $sheet->setCellValue('F3', 'abc'), 'Row 3 (Roll 2): MCQ-এ 0 থেকে 30'],
    'marks while absent' => [fn (Worksheet $sheet) => $sheet->setCellValue('E3', 40)->setCellValue('G3', 'Yes'), 'CQ-এ নম্বর আছে কিন্তু শিক্ষার্থী Absent'],
    'wrong absent value' => [fn (Worksheet $sheet) => $sheet->setCellValue('G3', 'maybe'), 'Absent-এ Yes অথবা No লিখুন।'],
    'student not on the list' => [fn (Worksheet $sheet) => $sheet->setCellValue('A3', '999999'), 'Row 3: এই শিক্ষার্থী এই বিষয়ের তালিকায় নেই'],
    'same student twice' => [fn (Worksheet $sheet, object $test) => $sheet->setCellValue('A3', (string) $test->first->id), 'Row 2-এও আছে'],
]);

it('refuses a file made for another subject', function () {
    $english = marksFileSubject($this->class, 'English');
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $english->id, 'mcq_total' => 30, 'written_total' => 70, 'total_marks' => 100, 'pass_mark' => 33]);

    $sheet = marksFileDownload($this, $english);
    $sheet->setCellValue('F2', 20);

    marksFileUpload($this, $sheet)->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে');

    expect(StudentResult::count())->toBe(0);
});

it('still takes a file downloaded before Written was renamed CQ', function () {
    $sheet = marksFileDownload($this);
    $sheet->setCellValue('E1', 'Written (70)')->setCellValue('F2', 20)->setCellValue('E2', 45);

    marksFileUpload($this, $sheet)->assertHasNoActionErrors()->assertNotified('মার্কস আপলোড হয়েছে');

    expect(marksFileResult($this->exam, $this->subject, $this->first)->only(['mcq_marks', 'written_marks']))->toEqual(['mcq_marks' => 20, 'written_marks' => 45]);
});

it('takes per-part absence and the attendance column, writing a paper\'s attendance on its main subject', function () {
    $halfYearly = $this->exam->examType;
    $rule = ResultRule::factory()->create(['target_exam_type_id' => $halfYearly->id, 'full_marks' => 100]);
    $rule->classes()->attach($this->class);
    $rule->components()->create(['exam_type_id' => $halfYearly->id, 'weight_percent' => 90, 'sort_order' => 0]);
    $rule->components()->create(['source' => ResultComponentSource::Attendance, 'weight_percent' => 10, 'attendance_method' => AttendanceMarksMethod::Proportional, 'attendance_input' => AttendanceMarksInput::ManualPerSubject, 'sort_order' => 1]);

    $physics = marksFileSubject($this->class, 'Physics');
    $paper = marksFileSubject($this->class, 'Physics 1st Paper', $physics);
    $secondPaper = marksFileSubject($this->class, 'Physics 2nd Paper', $physics);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $paper->id, 'written_total' => 50, 'practical_total' => 25, 'total_marks' => 75, 'pass_mark' => 25]);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $secondPaper->id, 'written_total' => 75, 'total_marks' => 75, 'pass_mark' => 25]);

    $sheet = marksFileDownload($this, $paper);

    expect($sheet->rangeToArray('E1:H1', null, false, false)[0])->toBe(['CQ (50)', 'Practical (25)', 'Theory Absent', 'Practical Absent'])
        ->and($sheet->getCell('I1')->getValue())->toBe('Attendance (20)');

    $sheet->setCellValue('E2', 40)->setCellValue('H2', 'Yes')->setCellValue('I2', 17);
    $sheet->setCellValue('I3', 21);

    marksFileUpload($this, $sheet, $paper)->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে');

    $sheet->setCellValue('I3', 18);

    marksFileUpload($this, $sheet, $paper)->assertNotified('মার্কস আপলোড হয়েছে');

    expect(marksFileResult($this->exam, $paper, $this->first)->only(['written_marks', 'practical_marks', 'is_theory_absent', 'is_practical_absent', 'is_absent']))
        ->toEqual(['written_marks' => 40, 'practical_marks' => null, 'is_theory_absent' => false, 'is_practical_absent' => true, 'is_absent' => false])
        // Only attendance written for Karim: no result row is made for him.
        ->and(marksFileResult($this->exam, $paper, $this->second))->toBeNull()
        ->and(StudentAttendanceMark::where('subject_id', $physics->id)->pluck('marks', 'student_id')->all())
        ->toEqual([$this->first->id => 17, $this->second->id => 18]);
});

it('lets only the subject\'s own teacher download and upload on the teacher panel', function () {
    Filament::setCurrentPanel('teacher');

    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);
    TeacherSubject::create(['teacher_id' => $teacher->id, 'class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'session_year' => $this->exam->session_year]);
    $this->actingAs($teacher->user);

    Livewire::test(TeacherEnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $this->subject->id, 'classId' => $this->class->id])
        ->assertActionVisible('downloadMarksSpreadsheet')
        ->callAction('downloadMarksSpreadsheet')
        ->assertFileDownloaded('Half Yearly - Class 9 - Bangla - marks.xlsx');

    // The URL-bound subject changed after mount to one the teacher does not teach.
    $other = marksFileSubject($this->class, 'English');
    $component = Livewire::test(TeacherEnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $this->subject->id, 'classId' => $this->class->id])->instance();
    $component->subjectId = $other->id;

    expect(fn () => (fn () => $this->authorizeMarksEntry())->call($component))->toThrow(HttpException::class);
});
