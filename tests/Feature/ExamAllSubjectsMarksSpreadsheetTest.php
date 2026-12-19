<?php

use App\Actions\BuildExamAllSubjectsMarksSpreadsheetAction;
use App\Actions\BuildExamMarksSpreadsheetAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Permissions\AcademicPermission;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Actions\ExamAllSubjectsMarksSpreadsheetActions;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam as TeacherViewExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Permission;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\StudentSubjectExemption;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function allMarksSubject(Classes $class, string $name): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function allMarksStudent(Classes $class, int $rollNo, string $name): StudentProfile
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
 * The exam's all-subjects file, as a worksheet to fill in.
 *
 * @param  list<int>|null  $subjectIds
 */
function allMarksDownload(object $test, ?array $subjectIds = null): Worksheet
{
    $contents = app(BuildExamAllSubjectsMarksSpreadsheetAction::class)->handle($test->exam, $subjectIds ?? [$test->bangla->id, $test->physics->id]);

    $path = tempnam(sys_get_temp_dir(), 'all-marks-test').'.xlsx';
    file_put_contents($path, $contents);

    return IOFactory::load($path)->getSheetByName('Marks');
}

function allMarksRelationManager(Exam $exam, string $pageClass = EditExam::class): mixed
{
    return Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => $pageClass]);
}

/**
 * Uploads the (filled) worksheet from the exam page's subject list.
 */
function allMarksUpload(object $test, Worksheet $sheet, string $pageClass = EditExam::class): mixed
{
    $path = tempnam(sys_get_temp_dir(), 'all-marks-upload').'.xlsx';
    (new Xlsx($sheet->getParent()))->save($path);

    return allMarksRelationManager($test->exam, $pageClass)
        ->callAction(TestAction::make('uploadAllSubjectsMarks')->table(), ['file' => UploadedFile::fake()->createWithContent('marks.xlsx', file_get_contents($path))]);
}

function allMarksResult(Exam $exam, Subject $subject, StudentProfile $student): ?StudentResult
{
    return StudentResult::where('exam_id', $exam->id)->where('subject_id', $subject->id)->where('student_id', $student->id)->first();
}

function allMarksTeacher(): TeacherProfile
{
    return TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->bangla = allMarksSubject($this->class, 'Bangla');
    $this->physics = allMarksSubject($this->class, 'Physics');
    $this->first = allMarksStudent($this->class, 1, 'Rahim');
    $this->second = allMarksStudent($this->class, 2, 'Karim');

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);

    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->bangla->id, 'mcq_total' => 30, 'written_total' => 70, 'total_marks' => 100, 'pass_mark' => 33]);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->physics->id, 'written_total' => 50, 'practical_total' => 25, 'total_marks' => 75, 'pass_mark' => 25]);

    // Karim does not sit Physics.
    StudentSubjectExemption::create(['student_id' => $this->second->id, 'class_id' => $this->class->id, 'session_year' => now()->year, 'subject_id' => $this->physics->id]);
});

it('downloads every subject side by side under its name, with saved marks and a subject the student does not take greyed', function () {
    StudentResult::create(['exam_id' => $this->exam->id, 'subject_id' => $this->bangla->id, 'class_id' => $this->class->id, 'student_id' => $this->first->id, 'mcq_marks' => 25, 'written_marks' => 50.5]);

    $sheet = allMarksDownload($this);

    expect($sheet->rangeToArray('A1:J4', null, false, false))->toBe([
        ['ID', 'Roll', 'Name', 'Bangla', null, null, 'Physics', null, null, null],
        [null, null, null, 'CQ (70)', 'MCQ (30)', 'Absent', 'CQ (50)', 'Practical (25)', 'Theory Absent', 'Practical Absent'],
        [(string) $this->first->id, '1', 'Rahim', 50.5, 25.0, 'No', null, null, 'No', 'No'],
        [(string) $this->second->id, '2', 'Karim', null, null, 'No', null, null, null, null],
    ])
        ->and($sheet->getColumnDimension('A')->getVisible())->toBeFalse()
        ->and($sheet->getMergeCells())->toHaveKeys(['D1:F1', 'G1:J1'])
        ->and($sheet->getStyle('G4')->getFill()->getStartColor()->getRGB())->toBe('D1D5DB')
        ->and($sheet->getParent()->getSheetByName('Info')->rangeToArray('A1:C1', null, false, false)[0])->toBe([$this->exam->id, $this->class->id, 'all-subjects']);
});

it('downloads the file from the exam page\'s subject list', function () {
    allMarksRelationManager($this->exam)
        ->assertActionVisible(TestAction::make('downloadAllSubjectsMarks')->table())
        ->callAction(TestAction::make('downloadAllSubjectsMarks')->table())
        ->assertFileDownloaded('Half Yearly - Class 9 - All Subjects - marks.xlsx');
});

it('saves every subject\'s uploaded marks at once, keeping blank cells and not reading greyed ones', function () {
    StudentResult::create(['exam_id' => $this->exam->id, 'subject_id' => $this->bangla->id, 'class_id' => $this->class->id, 'student_id' => $this->first->id, 'mcq_marks' => 25, 'written_marks' => 50]);

    $sheet = allMarksDownload($this);
    // Rahim: Bangla MCQ changed, CQ left blank (keeps 50); Physics both parts.
    $sheet->setCellValue('E3', 28)->setCellValue('D3', null)->setCellValue('G3', 40)->setCellValue('H3', '২০');
    // Karim: Bangla absent; a number written in his greyed Physics cell is not read.
    $sheet->setCellValue('F4', 'Yes')->setCellValue('G4', 45);

    allMarksUpload($this, $sheet)->assertHasNoActionErrors()->assertNotified('মার্কস আপলোড হয়েছে');

    expect(allMarksResult($this->exam, $this->bangla, $this->first)->only(['mcq_marks', 'written_marks']))->toEqual(['mcq_marks' => 28, 'written_marks' => 50])
        ->and(allMarksResult($this->exam, $this->physics, $this->first)->only(['written_marks', 'practical_marks']))->toEqual(['written_marks' => 40, 'practical_marks' => 20])
        ->and(allMarksResult($this->exam, $this->bangla, $this->second)->is_absent)->toBeTrue()
        ->and(allMarksResult($this->exam, $this->physics, $this->second))->toBeNull();
});

it('saves nothing when one cell has a mistake, naming the row and subject', function () {
    $sheet = allMarksDownload($this);
    $sheet->setCellValue('D3', 20)->setCellValue('G3', 60);

    allMarksUpload($this, $sheet)->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে');

    expect(StudentResult::count())->toBe(0);
});

it('refuses a one-subject file and a file whose subjects have changed since download', function () {
    $oneSubjectContents = app(BuildExamMarksSpreadsheetAction::class)->handle($this->exam, $this->bangla->id, $this->class->id, collect([$this->first]), ExamSubjectConfig::where('subject_id', $this->bangla->id)->first(), false, null);
    $path = tempnam(sys_get_temp_dir(), 'one-subject').'.xlsx';
    file_put_contents($path, $oneSubjectContents);

    allMarksUpload($this, IOFactory::load($path)->getSheetByName('Marks'))->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে');

    $sheet = allMarksDownload($this);
    $sheet->setCellValue('D3', 20);
    ExamSubjectConfig::where('subject_id', $this->physics->id)->update(['mcq_total' => 25]);

    allMarksUpload($this, $sheet)->assertNotified('আপলোড হয়নি - ফাইলে 1টা ভুল আছে');

    expect(StudentResult::count())->toBe(0);
});

it('hides upload once the result is published', function () {
    $this->exam->update(['is_published' => true]);

    allMarksRelationManager($this->exam)
        ->assertActionVisible(TestAction::make('downloadAllSubjectsMarks')->table())
        ->assertActionHidden(TestAction::make('uploadAllSubjectsMarks')->table());
});

it('gives a subject teacher only their own subjects and the class teacher all of them once permitted on the teacher panel', function () {
    Filament::setCurrentPanel('teacher');

    $subjectTeacher = allMarksTeacher();
    TeacherSubject::create(['teacher_id' => $subjectTeacher->id, 'class_id' => $this->class->id, 'subject_id' => $this->physics->id, 'session_year' => $this->exam->session_year]);
    $this->actingAs($subjectTeacher->user);

    expect(ExamAllSubjectsMarksSpreadsheetActions::subjectIdsFor($this->exam))->toBe([$this->physics->id]);

    $sheet = allMarksDownload($this, ExamAllSubjectsMarksSpreadsheetActions::subjectIdsFor($this->exam));
    expect($sheet->getCell('D1')->getValue())->toBe('Physics');

    $sheet->setCellValue('D3', 35);
    allMarksUpload($this, $sheet, TeacherViewExam::class)->assertNotified('মার্কস আপলোড হয়েছে');
    expect(allMarksResult($this->exam, $this->physics, $this->first)->written_marks)->toEqual(35);

    $classTeacher = allMarksTeacher();
    $this->class->update(['class_teacher_id' => $classTeacher->id]);
    $this->actingAs($classTeacher->user);

    expect(ExamAllSubjectsMarksSpreadsheetActions::subjectIdsFor($this->exam))->toBe([]);

    Permission::findOrCreate(AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value, 'web');
    $classTeacher->user->givePermissionTo(AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value);

    expect(ExamAllSubjectsMarksSpreadsheetActions::subjectIdsFor($this->exam))->toEqualCanonicalizing([$this->bangla->id, $this->physics->id]);

    $this->actingAs(allMarksTeacher()->user);

    expect(ExamAllSubjectsMarksSpreadsheetActions::subjectIdsFor($this->exam))->toBe([]);
    allMarksRelationManager($this->exam, TeacherViewExam::class)
        ->assertActionHidden(TestAction::make('downloadAllSubjectsMarks')->table());
});
