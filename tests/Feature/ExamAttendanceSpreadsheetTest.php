<?php

use App\Actions\Attendance\BuildExamAttendanceSpreadsheetAction;
use App\Actions\Attendance\ImportExamAttendanceFromSpreadsheetAction;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\ExamAttendanceTotals;
use App\Filament\Teacher\Pages\ExamAttendanceTotals as TeacherExamAttendanceTotals;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Permission;
use App\Models\Section;
use App\Models\StudentAttendanceMark;
use App\Models\StudentAttendanceSummary;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function attendanceFileStudent(Classes $class, int $rollNo, ?Section $section = null): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_section_id' => $section?->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function attendanceFileSheet(string $contents): Worksheet
{
    $path = tempnam(sys_get_temp_dir(), 'attendance-test').'.xlsx';
    file_put_contents($path, $contents);

    return IOFactory::load($path)->getSheetByName('Attendance');
}

function attendanceFilePath(Worksheet $sheet): string
{
    $path = tempnam(sys_get_temp_dir(), 'attendance-upload').'.xlsx';
    (new Xlsx($sheet->getParent()))->save($path);

    return $path;
}

/**
 * The page's file for the given students, as a worksheet to fill in.
 */
function attendanceFileDownload(object $test, ?float $attendanceMarksMax = null): Worksheet
{
    $page = Livewire::test(ExamAttendanceTotals::class, ['examId' => $test->exam->id])->instance();

    return attendanceFileSheet(app(BuildExamAttendanceSpreadsheetAction::class)->handle(
        $test->exam, $page->getStudentsInSectionFilter(), $page->workingDays, $page->presentDays, $page->attendanceMarks, $attendanceMarksMax,
    ));
}

/**
 * The sheet row of a student (data starts below the header on row 3).
 */
function attendanceFileRow(Worksheet $sheet, StudentProfile $student): int
{
    foreach ($sheet->getRowIterator(4) as $row) {
        if ((string) $sheet->getCell('A'.$row->getRowIndex())->getValue() === (string) $student->id) {
            return $row->getRowIndex();
        }
    }

    throw new RuntimeException('Student not in the file.');
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->sectionA = Section::create(['class_id' => $this->class->id, 'name' => 'A']);
    $this->sectionB = Section::create(['class_id' => $this->class->id, 'name' => 'B']);
    $this->first = attendanceFileStudent($this->class, 1, $this->sectionA);
    $this->second = attendanceFileStudent($this->class, 2, $this->sectionB);

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);
});

it('downloads the working days on top and each student\'s present days with a hidden ID column', function () {
    StudentAttendanceSummary::create(['exam_id' => $this->exam->id, 'class_id' => $this->class->id, 'student_id' => $this->first->id, 'working_days' => 90, 'present_days' => 80]);

    $sheet = attendanceFileDownload($this);

    expect($sheet->getCell('E1')->getValue())->toEqual(90)
        ->and($sheet->getCell('A3')->getValue())->toBe('ID')
        ->and($sheet->getCell('E3')->getValue())->toBe('Present Days')
        ->and($sheet->getColumnDimension('A')->getVisible())->toBeFalse()
        ->and($sheet->getCell('E'.attendanceFileRow($sheet, $this->first))->getValue())->toEqual(80)
        ->and($sheet->getCell('D'.attendanceFileRow($sheet, $this->second))->getValue())->toBe('B');

    expect(app(BuildExamAttendanceSpreadsheetAction::class)->fileName($this->exam, 'A'))
        ->toBe('Half Yearly - Class 9 - A - attendance.xlsx');
});

it('puts only the chosen section\'s students in the file', function () {
    Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->set('sectionFilter', (string) $this->sectionB->id)
        ->callAction('downloadAttendanceSpreadsheet')
        ->assertFileDownloaded('Half Yearly - Class 9 - B - attendance.xlsx');

    $page = Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->set('sectionFilter', (string) $this->sectionB->id)
        ->instance();

    expect($page->getStudentsInSectionFilter()->pluck('id')->all())->toBe([$this->second->id]);
});

it('saves the uploaded totals, keeps blank cells and applies new working days to every saved total', function () {
    StudentAttendanceSummary::create(['exam_id' => $this->exam->id, 'class_id' => $this->class->id, 'student_id' => $this->second->id, 'working_days' => 90, 'present_days' => 70]);

    $sheet = attendanceFileDownload($this);
    $sheet->setCellValue('E1', 100);
    $sheet->setCellValue('E'.attendanceFileRow($sheet, $this->first), 95);
    $sheet->setCellValue('E'.attendanceFileRow($sheet, $this->second), null);

    Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->callAction('uploadAttendanceSpreadsheet', ['file' => UploadedFile::fake()->createWithContent('attendance.xlsx', file_get_contents(attendanceFilePath($sheet)))])
        ->assertNotified('উপস্থিতি আপলোড হয়েছে')
        ->assertDispatched('marks-saved')
        ->assertSet("presentDays.{$this->first->id}", 95)
        ->assertSet('workingDays', 100);

    expect(StudentAttendanceSummary::where('exam_id', $this->exam->id)->get()->mapWithKeys(fn ($summary) => [$summary->student_id => [$summary->working_days, $summary->present_days]])->all())
        ->toBe([$this->first->id => [100, 95], $this->second->id => [100, 70]]);
});

it('saves nothing when one row has a mistake', function (Closure $spoil, string $message) {
    $sheet = attendanceFileDownload($this);
    $sheet->setCellValue('E1', 90);
    $sheet->setCellValue('E'.attendanceFileRow($sheet, $this->first), 80);
    $spoil($sheet, $this);

    $result = app(ImportExamAttendanceFromSpreadsheetAction::class)->handle(attendanceFilePath($sheet), $this->exam, collect([$this->first, $this->second]), null, null);

    expect($result['errors'])->not->toBeEmpty()
        ->and(implode(' ', $result['errors']))->toContain($message)
        ->and(StudentAttendanceSummary::count())->toBe(0);
})->with([
    'present days above working days' => [fn (Worksheet $sheet, $test) => $sheet->setCellValue('E'.attendanceFileRow($sheet, $test->second), 91), 'মোট কার্যদিবসের (90)'],
    'not a whole number' => [fn (Worksheet $sheet, $test) => $sheet->setCellValue('E'.attendanceFileRow($sheet, $test->second), 'abc'), 'পূর্ণ সংখ্যা'],
    'unknown student' => [fn (Worksheet $sheet, $test) => $sheet->setCellValue('A'.attendanceFileRow($sheet, $test->second), '999999'), 'তালিকায় নেই'],
    'bad working days' => [fn (Worksheet $sheet) => $sheet->setCellValue('E1', 0), 'Working Days'],
]);

it('rejects a saved total of a student not in the file that exceeds the new working days', function () {
    StudentAttendanceSummary::create(['exam_id' => $this->exam->id, 'class_id' => $this->class->id, 'student_id' => $this->second->id, 'working_days' => 90, 'present_days' => 85]);

    $sheet = attendanceFileDownload($this);
    $sheet->setCellValue('E1', 80);
    $sheet->removeRow(attendanceFileRow($sheet, $this->second));

    $result = app(ImportExamAttendanceFromSpreadsheetAction::class)->handle(attendanceFilePath($sheet), $this->exam, collect([$this->first, $this->second]), null, null);

    expect(implode(' ', $result['errors']))->toContain('Roll 2')
        ->and(StudentAttendanceSummary::first()->working_days)->toBe(90);
});

it('refuses a file made for another exam', function () {
    $otherExam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);

    $sheet = attendanceFileDownload($this);

    $result = app(ImportExamAttendanceFromSpreadsheetAction::class)->handle(attendanceFilePath($sheet), $otherExam, collect([$this->first, $this->second]), null, null);

    expect($result['errors'][0])->toContain('অন্য পরীক্ষা');
});

it('reads the attendance marks column when the result rule takes one number for every subject', function () {
    $sheet = attendanceFileDownload($this, 5);
    $sheet->setCellValue('E1', 90);
    $sheet->setCellValue('F'.attendanceFileRow($sheet, $this->first), '৪.৫');
    $sheet->setCellValue('F'.attendanceFileRow($sheet, $this->second), null);

    expect($sheet->getCell('F3')->getValue())->toBe('Attendance Marks (/ 5)');

    $result = app(ImportExamAttendanceFromSpreadsheetAction::class)->handle(attendanceFilePath($sheet), $this->exam, collect([$this->first, $this->second]), 5.0, null);

    expect($result['errors'])->toBe([])
        ->and($result['marks'])->toBe(1)
        ->and((float) StudentAttendanceMark::where('student_id', $this->first->id)->whereNull('subject_id')->value('marks'))->toBe(4.5)
        ->and(StudentAttendanceMark::where('student_id', $this->second->id)->exists())->toBeFalse();

    $sheet->setCellValue('F'.attendanceFileRow($sheet, $this->second), 6);

    $result = app(ImportExamAttendanceFromSpreadsheetAction::class)->handle(attendanceFilePath($sheet), $this->exam, collect([$this->first, $this->second]), 5.0, null);

    expect(implode(' ', $result['errors']))->toContain('Attendance Marks (6)');
});

it('filters the rows by section but keeps and saves every section\'s values', function () {
    Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->assertSee('All Sections')
        ->set('sectionFilter', (string) $this->sectionA->id)
        ->assertSee('Students (1 / 2)')
        ->set('workingDays', 90)
        ->set("presentDays.{$this->first->id}", 80)
        ->set("presentDays.{$this->second->id}", 70)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('marks-saved', fields: ['workingDays', 'presentDays']);

    expect(StudentAttendanceSummary::pluck('present_days', 'student_id')->all())
        ->toBe([$this->first->id => 80, $this->second->id => 70]);
});

it('marks every box for the browser draft, keyed by user and exam', function () {
    $userId = auth()->id();

    Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->assertSeeHtml('window.marksEntryDraft')
        ->assertSeeHtml("marksEntryDraft('attendance:{$userId}:{$this->exam->id}')")
        ->assertSeeHtml('data-draft-field="workingDays"')
        ->assertSeeHtml("data-draft-field=\"presentDays.{$this->first->id}\"")
        ->assertSee('খসড়া ফিরিয়ে আনুন');
});

it('opens the teacher page on the section the teacher is class teacher of', function () {
    $teacher = TeacherProfile::factory()->create();
    $this->class->update(['class_teacher_id' => $teacher->id]);
    $this->sectionB->update(['class_teacher_id' => $teacher->id]);

    Permission::firstOrCreate(['name' => 'mark_attendance', 'guard_name' => 'web']);
    $teacher->user->givePermissionTo('mark_attendance');
    app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

    Filament::setCurrentPanel('teacher');
    $this->actingAs($teacher->user);

    Livewire::test(TeacherExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->assertSet('sectionFilter', (string) $this->sectionB->id)
        ->set('sectionFilter', (string) $this->sectionA->id)
        ->assertSet('sectionFilter', (string) $this->sectionA->id);
});
