<?php

use App\Actions\BuildExamMarksSpreadsheetAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\EnterStudentMarks;
use App\Filament\Teacher\Pages\EnterStudentMarks as TeacherEnterStudentMarks;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

function sectionFilterStudent(Classes $class, int $rollNo, string $name, ?Section $section): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['name' => $name, 'user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_section_id' => $section?->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => 'active',
    ]);
}

function sectionFilterTeacher(object $test, ?Section $section): TeacherProfile
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $teacher = TeacherProfile::create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    TeacherSubject::create([
        'teacher_id' => $teacher->id,
        'class_id' => $test->class->id,
        'subject_id' => $test->subject->id,
        'section_id' => $section?->id,
        'session_year' => now()->year,
    ]);

    return $teacher;
}

function sectionFilterPage(object $test, string $page = EnterStudentMarks::class): mixed
{
    return Livewire::test($page, ['examId' => $test->exam->id, 'subjectId' => $test->subject->id, 'classId' => $test->class->id]);
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true]);
    $this->sectionA = Section::create(['class_id' => $this->class->id, 'name' => 'A']);
    $this->sectionB = Section::create(['class_id' => $this->class->id, 'name' => 'B']);

    $this->subject = Subject::create(['name' => 'Bangla', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $this->subject->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);

    $this->rahim = sectionFilterStudent($this->class, 1, 'Rahim', $this->sectionA);
    $this->karim = sectionFilterStudent($this->class, 2, 'Karim', $this->sectionB);

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);

    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
});

it('offers All Sections and the class\'s sections, opening on All Sections for an admin', function () {
    $page = sectionFilterPage($this);

    $page->assertSet('sectionFilter', 'all')
        ->assertSee('All Sections');

    expect($page->instance()->getSectionFilterOptions($page->instance()->getStudents()))
        ->toBe(['all' => 'All Sections', (string) $this->sectionA->id => 'A', (string) $this->sectionB->id => 'B']);
});

it('adds No Section when a student has no section, and shows no filter for a class without sections', function () {
    $noSection = sectionFilterStudent($this->class, 3, 'Jamal', null);

    $page = sectionFilterPage($this)->set('sectionFilter', 'none');

    expect($page->instance()->getStudentsInSectionFilter()->modelKeys())->toBe([$noSection->id]);

    $this->sectionA->delete();
    $this->sectionB->delete();

    $page = sectionFilterPage($this);

    expect($page->instance()->getSectionFilterOptions($page->instance()->getStudents()))->toBe([])
        ->and($page->instance()->getStudentsInSectionFilter())->toHaveCount(3);
});

it('shows only the chosen section\'s students', function () {
    $page = sectionFilterPage($this)->set('sectionFilter', (string) $this->sectionA->id);

    expect($page->instance()->getStudentsInSectionFilter()->modelKeys())->toBe([$this->rahim->id]);

    $page->assertSee('Students (1 / 2)');
});

it('keeps marks typed in one section when switching sections, and saves them all', function () {
    sectionFilterPage($this)
        ->set('sectionFilter', (string) $this->sectionA->id)
        ->set("marks.{$this->rahim->id}.written_marks", 70)
        ->set('sectionFilter', (string) $this->sectionB->id)
        ->set("marks.{$this->karim->id}.written_marks", 55)
        ->set('sectionFilter', (string) $this->sectionA->id)
        ->assertSet("marks.{$this->rahim->id}.written_marks", 70)
        ->assertSet("marks.{$this->karim->id}.written_marks", 55)
        ->call('save')
        ->assertHasNoErrors();

    expect((float) StudentResult::where('student_id', $this->rahim->id)->value('written_marks'))->toBe(70.0)
        ->and((float) StudentResult::where('student_id', $this->karim->id)->value('written_marks'))->toBe(55.0);
});

it('shows a hidden section\'s row again when its marks fail validation', function () {
    $page = sectionFilterPage($this)
        ->set("marks.{$this->karim->id}.written_marks", 150)
        ->set('sectionFilter', (string) $this->sectionA->id)
        ->call('save')
        ->assertHasErrors(["marks.{$this->karim->id}.written_marks"]);

    expect($page->instance()->studentHasMarksErrors($this->karim->id))->toBeTrue()
        ->and($page->instance()->studentHasMarksErrors($this->rahim->id))->toBeFalse();
});

it('falls back to All Sections for an unknown section value', function () {
    sectionFilterPage($this)
        ->set('sectionFilter', '999999')
        ->assertSet('sectionFilter', 'all');
});

it('opens a teacher given one section on that section, and lets them see all sections', function () {
    Filament::setCurrentPanel('teacher');
    $teacher = sectionFilterTeacher($this, $this->sectionB);
    $this->actingAs($teacher->user);

    sectionFilterPage($this, TeacherEnterStudentMarks::class)
        ->assertSet('sectionFilter', (string) $this->sectionB->id)
        ->set('sectionFilter', 'all')
        ->assertSet('sectionFilter', 'all');
});

it('opens a teacher given the whole class on All Sections', function () {
    Filament::setCurrentPanel('teacher');
    $teacher = sectionFilterTeacher($this, null);
    $this->actingAs($teacher->user);

    sectionFilterPage($this, TeacherEnterStudentMarks::class)->assertSet('sectionFilter', 'all');
});

it('downloads only the chosen section in the Excel file, named after the section', function () {
    sectionFilterPage($this)
        ->set('sectionFilter', (string) $this->sectionB->id)
        ->callAction('downloadMarksSpreadsheet')
        ->assertFileDownloaded('Half Yearly - Class 7 - Bangla - B - marks.xlsx');

    sectionFilterPage($this)
        ->callAction('downloadMarksSpreadsheet')
        ->assertFileDownloaded('Half Yearly - Class 7 - Bangla - marks.xlsx');
});

it('puts each student\'s section in the Excel file', function () {
    $page = sectionFilterPage($this)->instance();

    $contents = app(BuildExamMarksSpreadsheetAction::class)->handle(
        $this->exam, $this->subject->id, $this->class->id, $page->getStudentsInSectionFilter(), $page->getSubjectConfig(), false, null,
    );

    $path = tempnam(sys_get_temp_dir(), 'marks-section').'.xlsx';
    file_put_contents($path, $contents);
    $sheet = IOFactory::load($path)->getSheetByName('Marks');

    expect($sheet->rangeToArray('B1:E3', null, false, false))->toBe([
        ['Roll', 'Name', 'Section', 'CQ (100)'],
        ['1', 'Rahim', 'A', null],
        ['2', 'Karim', 'B', null],
    ]);
});
