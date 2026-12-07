<?php

use App\Actions\CopyExamSubjectConfigsAction;
use App\Enums\SubjectCopyStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->classEight = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->classNine = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->halfYearly = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);

    $this->bangla = copyConfigTestSubject('Bangla', [$this->classEight, $this->classNine]);
    $this->math = copyConfigTestSubject('Math', [$this->classEight, $this->classNine]);
    $this->english = copyConfigTestSubject('English', [$this->classEight, $this->classNine]);
    $this->agriculture = copyConfigTestSubject('Agriculture', [$this->classEight]);

    $this->source = copyConfigTestExam($this->classEight, $this->halfYearly);
    foreach ([$this->bangla, $this->math, $this->english, $this->agriculture] as $subject) {
        $this->source->subjectConfigs()->create(['subject_id' => $subject->id, 'mcq_total' => 30, 'mcq_pass_mark' => 10, 'written_total' => 70, 'written_pass_mark' => 23, 'total_marks' => 100, 'pass_mark' => 33, 'check_mcq_pass' => true, 'check_written_pass' => true]);
    }

    $this->target = copyConfigTestExam($this->classNine, $this->halfYearly);
});

/**
 * @param  list<Classes>  $classes
 */
function copyConfigTestSubject(string $name, array $classes): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => true, 'has_written' => true, 'is_active' => true]);

    foreach ($classes as $class) {
        $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);
    }

    return $subject;
}

function copyConfigTestExam(Classes $class, ExamType $examType, bool $isPublished = false): Exam
{
    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => $isPublished,
    ]);
}

function copyConfigTestManager(Exam $exam): mixed
{
    return Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class]);
}

it('previews what copying each subject of another class\'s exam would do', function () {
    $this->target->subjectConfigs()->create(['subject_id' => $this->bangla->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);
    $this->target->subjectConfigs()->create(['subject_id' => $this->math->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);
    $this->target->subjectConfigs()->create(['subject_id' => $this->english->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17])->delete();

    StudentResult::create([
        'exam_id' => $this->target->id,
        'subject_id' => $this->math->id,
        'class_id' => $this->classNine->id,
        'student_id' => createNoticeTestStudent($this->classNine)->id,
        'written_marks' => 40,
        'total_marks' => 40,
    ]);

    $statuses = app(CopyExamSubjectConfigsAction::class)
        ->plan($this->source, $this->target)
        ->mapWithKeys(fn (array $row): array => [$row['subject_id'] => $row['status']])
        ->sortKeys();

    expect($statuses->all())->toBe(collect([
        $this->agriculture->id => SubjectCopyStatus::NotTaught,
        $this->bangla->id => SubjectCopyStatus::Update,
        $this->english->id => SubjectCopyStatus::Restore,
        $this->math->id => SubjectCopyStatus::HasMarks,
    ])->sortKeys()->all());

    copyConfigTestManager($this->target)
        ->mountAction(TestAction::make('copyFromExam')->table())
        ->fillForm(['source_class_id' => $this->classEight->id, 'source_exam_id' => $this->source->id])
        ->assertSchemaStateSet(['subject_ids' => [$this->bangla->id, $this->english->id]], 'mountedActionSchema0');
});

it('copies every subject it can from another class\'s exam, ticked by default', function () {
    $extra = copyConfigTestSubject('Physics', [$this->classNine]);
    $this->target->subjectConfigs()->create(['subject_id' => $extra->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);

    copyConfigTestManager($this->target)
        ->callAction(TestAction::make('copyFromExam')->table(), [
            'source_class_id' => $this->classEight->id,
            'source_exam_id' => $this->source->id,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $configs = $this->target->subjectConfigs()->get()->keyBy('subject_id');

    expect($configs->keys()->sort()->values()->all())
        ->toBe(collect([$this->bangla->id, $this->math->id, $this->english->id, $extra->id])->sort()->values()->all())
        ->and($configs[$this->bangla->id])
        ->mcq_total->toBe(30)
        ->written_total->toBe(70)
        ->check_mcq_pass->toBeTrue()
        ->and($configs[$extra->id]->total_marks)->toBe(50);
});

it('copies only the ticked subjects', function () {
    copyConfigTestManager($this->target)
        ->mountAction(TestAction::make('copyFromExam')->table())
        ->fillForm(['source_class_id' => $this->classEight->id, 'source_exam_id' => $this->source->id])
        ->set('mountedActions.0.data.subject_ids', [$this->math->id])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($this->target->subjectConfigs()->sole()->subject_id)->toBe($this->math->id);
});

it('refuses a subject that cannot be copied even when sent ticked', function () {
    copyConfigTestManager($this->target)
        ->mountAction(TestAction::make('copyFromExam')->table())
        ->fillForm(['source_class_id' => $this->classEight->id, 'source_exam_id' => $this->source->id])
        ->set('mountedActions.0.data.subject_ids', [$this->agriculture->id])
        ->callMountedAction()
        ->assertHasFormErrors(['subject_ids.0']);

    expect($this->target->subjectConfigs()->count())->toBe(0);
});

it('only adds new subjects when told to leave the exam\'s own subjects alone', function () {
    $this->target->subjectConfigs()->create(['subject_id' => $this->bangla->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);

    copyConfigTestManager($this->target)
        ->callAction(TestAction::make('copyFromExam')->table(), [
            'source_class_id' => $this->classEight->id,
            'source_exam_id' => $this->source->id,
            'update_existing' => false,
        ])
        ->assertHasNoFormErrors();

    $configs = $this->target->subjectConfigs()->get()->keyBy('subject_id');

    expect($configs)->toHaveCount(3)
        ->and($configs[$this->bangla->id]->total_marks)->toBe(50)
        ->and($configs[$this->math->id]->total_marks)->toBe(100);
});

it('does not offer the exam itself as the source', function () {
    $this->target->subjectConfigs()->create(['subject_id' => $this->bangla->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);

    copyConfigTestManager($this->target)
        ->callAction(TestAction::make('copyFromExam')->table(), [
            'source_class_id' => $this->classNine->id,
            'source_exam_id' => $this->target->id,
        ])
        ->assertHasFormErrors(['source_exam_id']);
});

it('hides Copy From Exam once the result is published', function () {
    $published = copyConfigTestExam($this->classNine, $this->halfYearly, isPublished: true);

    copyConfigTestManager($published)
        ->assertActionHidden(TestAction::make('copyFromExam')->table());

    expect(ExamSubjectConfig::where('exam_id', $published->id)->count())->toBe(0);
});
