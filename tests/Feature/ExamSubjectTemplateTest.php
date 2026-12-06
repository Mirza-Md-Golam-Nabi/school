<?php

use App\Actions\CreateExamAction;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\ExamSubjectTemplatesRelationManager;
use App\Filament\Resources\Exams\Pages\CreateExam;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectTemplate;
use App\Models\ExamType;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->halfYearly = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);
    $this->classTest = ExamType::create(['name' => 'Class Test', 'is_active' => true]);

    $this->bangla = templateTestSubject($this->class, 'Bangla', hasMcq: true);
    $this->math = templateTestSubject($this->class, 'Math', hasMcq: true);
});

function templateTestSubject(Classes $class, string $name, bool $hasMcq = false, ?Subject $parent = null): Subject
{
    $subject = Subject::create([
        'name' => $name,
        'parent_subject_id' => $parent?->id,
        'has_mcq' => $hasMcq,
        'has_written' => true,
        'is_active' => true,
    ]);

    if ($parent === null) {
        $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);
    }

    return $subject;
}

function templateTestExam(Classes $class, ExamType $examType, bool $isPublished = false): Exam
{
    return app(CreateExamAction::class)->handle([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => $isPublished,
    ]);
}

function templateFor(Classes $class, ExamType $examType, Subject $subject, array $attributes = []): ExamSubjectTemplate
{
    return ExamSubjectTemplate::factory()->writtenAndMcq()->create([
        'class_id' => $class->id,
        'exam_type_id' => $examType->id,
        'subject_id' => $subject->id,
        ...$attributes,
    ]);
}

it('saves a default subject config for an exam type of the class', function () {
    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'exam_type_id' => $this->halfYearly->id,
            'subject_id' => $this->bangla->id,
            'mcq_applicable' => true,
            'check_mcq_pass' => true,
            'mcq_total' => 30,
            'mcq_pass_mark' => 10,
            'written_applicable' => true,
            'check_written_pass' => true,
            'written_total' => 70,
            'written_pass_mark' => 23,
            'total_marks' => 100,
            'pass_mark' => 33,
        ])
        ->assertHasNoFormErrors();

    assertDatabaseHas(ExamSubjectTemplate::class, [
        'class_id' => $this->class->id,
        'exam_type_id' => $this->halfYearly->id,
        'subject_id' => $this->bangla->id,
        'mcq_total' => 30,
        'mcq_pass_mark' => 10,
        'written_total' => 70,
        'written_pass_mark' => 23,
        'check_mcq_pass' => true,
        'check_written_pass' => true,
        'total_marks' => 100,
        'pass_mark' => 33,
    ]);
});

it('lists the class\'s defaults grouped by exam type, and only this class\'s', function () {
    $own = collect([
        templateFor($this->class, $this->halfYearly, $this->bangla),
        templateFor($this->class, $this->classTest, $this->math),
    ]);
    $otherClass = Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);
    $other = ExamSubjectTemplate::factory()->create(['class_id' => $otherClass->id, 'exam_type_id' => $this->halfYearly->id]);

    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->assertCanSeeTableRecords($own)
        ->assertCanNotSeeTableRecords([$other])
        ->assertSee(['Half Yearly', 'Class Test']);
});

it('refuses a subject twice in one exam type, or a subject beside its own paper', function () {
    $biology = templateTestSubject($this->class, 'Biology');
    $biologyFirst = templateTestSubject($this->class, 'Biology 1st Paper', parent: $biology);

    templateFor($this->class, $this->halfYearly, $this->bangla);
    templateFor($this->class, $this->halfYearly, $biologyFirst);

    $relationManager = fn () => Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class]);

    foreach ([$this->bangla, $biology] as $subject) {
        $relationManager()
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'exam_type_id' => $this->halfYearly->id,
                'subject_id' => $subject->id,
                'written_applicable' => true,
                'written_total' => 100,
                'total_marks' => 100,
                'pass_mark' => 33,
            ])
            ->assertHasFormErrors(['subject_id']);
    }

    // The same subject in another exam type is fine.
    $relationManager()
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'exam_type_id' => $this->classTest->id,
            'subject_id' => $this->bangla->id,
            'mcq_applicable' => false,
            'written_applicable' => true,
            'written_total' => 20,
            'total_marks' => 20,
            'pass_mark' => 7,
        ])
        ->assertHasNoFormErrors();

    expect(ExamSubjectTemplate::where('subject_id', $this->bangla->id)->count())->toBe(2);
});

it('gives a new exam the defaults of its own exam type', function () {
    templateFor($this->class, $this->halfYearly, $this->bangla, ['subject_name' => 'Bangla (Combined)']);
    templateFor($this->class, $this->halfYearly, $this->math);
    templateFor($this->class, $this->classTest, $this->bangla, ['mcq_total' => null, 'written_total' => 20, 'total_marks' => 20, 'pass_mark' => 7]);

    $exam = templateTestExam($this->class, $this->halfYearly);

    expect($exam->subjectConfigs()->pluck('subject_id')->sort()->values()->all())
        ->toBe(collect([$this->bangla->id, $this->math->id])->sort()->values()->all());

    assertDatabaseHas(ExamSubjectConfig::class, [
        'exam_id' => $exam->id,
        'subject_id' => $this->bangla->id,
        'subject_name' => 'Bangla (Combined)',
        'mcq_total' => 30,
        'mcq_pass_mark' => 10,
        'written_total' => 70,
        'written_pass_mark' => 23,
        'check_mcq_pass' => true,
        'check_written_pass' => true,
        'total_marks' => 100,
        'pass_mark' => 33,
    ]);

    $classTestExam = templateTestExam($this->class, $this->classTest);

    expect($classTestExam->subjectConfigs()->sole())
        ->subject_id->toBe($this->bangla->id)
        ->total_marks->toBe(20)
        ->mcq_total->toBeNull();
});

it('does not change an exam already made when a default changes', function () {
    $template = templateFor($this->class, $this->halfYearly, $this->bangla);
    $exam = templateTestExam($this->class, $this->halfYearly);

    $template->update(['written_total' => 50, 'mcq_total' => 50, 'total_marks' => 100]);
    templateFor($this->class, $this->halfYearly, $this->math);

    expect($exam->subjectConfigs()->sole())
        ->subject_id->toBe($this->bangla->id)
        ->written_total->toBe(70);
});

it('warns when the new exam\'s class has no defaults for its exam type', function () {
    templateFor($this->class, $this->halfYearly, $this->bangla);
    $otherClass = Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);

    Livewire::test(CreateExam::class)
        ->fillForm([
            'exam_type_id' => $this->halfYearly->id,
            'class_id' => [$this->class->id, $otherClass->id],
            'session_year' => now()->year,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('কিছু ক্লাসে বিষয় বসেনি');

    expect(Exam::where('class_id', $this->class->id)->sole()->subjectConfigs()->count())->toBe(1)
        ->and(Exam::where('class_id', $otherClass->id)->sole()->subjectConfigs()->count())->toBe(0);
});

it('applies the class default to an exam, sparing subjects whose marks are entered', function () {
    $english = templateTestSubject($this->class, 'English');
    $exam = templateTestExam($this->class, $this->halfYearly);

    $exam->subjectConfigs()->create(['subject_id' => $this->bangla->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    $exam->subjectConfigs()->create(['subject_id' => $this->math->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    $exam->subjectConfigs()->create(['subject_id' => $english->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);

    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $this->math->id,
        'class_id' => $this->class->id,
        'student_id' => createNoticeTestStudent($this->class)->id,
        'written_marks' => 60,
        'total_marks' => 60,
    ]);

    $physics = templateTestSubject($this->class, 'Physics');
    templateFor($this->class, $this->halfYearly, $this->bangla);
    templateFor($this->class, $this->halfYearly, $this->math);
    templateFor($this->class, $this->halfYearly, $physics, ['mcq_total' => null, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->callAction(TestAction::make('applyClassDefault')->table())
        ->assertNotified();

    $configs = $exam->subjectConfigs()->get()->keyBy('subject_id');

    expect($configs)->toHaveCount(4)
        ->and($configs[$this->bangla->id]->written_total)->toBe(70)
        ->and($configs[$this->bangla->id]->mcq_total)->toBe(30)
        ->and($configs[$this->math->id]->written_total)->toBe(100)
        ->and($configs[$this->math->id]->mcq_total)->toBeNull()
        ->and($configs[$physics->id]->total_marks)->toBe(50)
        ->and($configs[$english->id]->written_total)->toBe(100);
});

it('brings back a subject deleted from the exam when the class default is applied', function () {
    templateFor($this->class, $this->halfYearly, $this->bangla);
    $exam = templateTestExam($this->class, $this->halfYearly);
    $exam->subjectConfigs()->sole()->delete();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->callAction(TestAction::make('applyClassDefault')->table());

    expect($exam->subjectConfigs()->sole())
        ->subject_id->toBe($this->bangla->id)
        ->written_total->toBe(70);
});

it('hides Apply Class Default once the result is published', function () {
    $exam = templateTestExam($this->class, $this->halfYearly, isPublished: true);

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class])
        ->assertActionHidden(TestAction::make('applyClassDefault')->table());
});

it('copies defaults from another class, leaving out subjects this class does not teach', function () {
    $sourceClass = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->bangla->classes()->attach($sourceClass->id, ['subject_type' => SubjectType::Compulsory->value]);
    $agriculture = templateTestSubject($sourceClass, 'Agriculture');

    templateFor($sourceClass, $this->halfYearly, $this->bangla);
    templateFor($sourceClass, $this->halfYearly, $agriculture);
    templateFor($this->class, $this->classTest, $this->bangla, ['written_total' => 20, 'mcq_total' => null, 'total_marks' => 20, 'pass_mark' => 7]);

    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->callAction(TestAction::make('copyFromClass')->table(), [
            'source_class_id' => $sourceClass->id,
            'source_exam_type_id' => $this->halfYearly->id,
            'exam_type_id' => $this->classTest->id,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('1টা বিষয় কপি হয়েছে।');

    expect(ExamSubjectTemplate::where('class_id', $this->class->id)->sole())
        ->exam_type_id->toBe($this->classTest->id)
        ->subject_id->toBe($this->bangla->id)
        ->written_total->toBe(70)
        ->mcq_total->toBe(30);
});

it('lists every class in Copy From Class, marking those without defaults', function () {
    $sourceClass = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    templateFor($sourceClass, $this->halfYearly, $this->bangla);

    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('copyFromClass')->table())
        ->assertFormFieldExists('source_class_id', function (Select $field) use ($sourceClass): bool {
            return $field->getOptions() === [
                $sourceClass->id => 'Class 8',
                $this->class->id => 'Class 9 (Default নেই)',
            ];
        });
});

it('copies only the ticked subjects of another class\'s defaults', function () {
    $sourceClass = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->bangla->classes()->attach($sourceClass->id, ['subject_type' => SubjectType::Compulsory->value]);
    $this->math->classes()->attach($sourceClass->id, ['subject_type' => SubjectType::Compulsory->value]);
    templateFor($sourceClass, $this->halfYearly, $this->bangla);
    templateFor($sourceClass, $this->halfYearly, $this->math);

    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('copyFromClass')->table())
        ->fillForm(['source_class_id' => $sourceClass->id, 'source_exam_type_id' => $this->halfYearly->id])
        ->assertSchemaStateSet(['exam_type_id' => $this->halfYearly->id, 'subject_ids' => [$this->bangla->id, $this->math->id]], 'mountedActionSchema0')
        ->set('mountedActions.0.data.subject_ids', [$this->math->id])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('1টা বিষয় কপি হয়েছে।');

    expect(ExamSubjectTemplate::where('class_id', $this->class->id)->sole()->subject_id)->toBe($this->math->id);
});

it('makes another class\'s exam the defaults of this class', function () {
    $sourceClass = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $agriculture = templateTestSubject($sourceClass, 'Agriculture');
    $exam = Exam::create([
        'exam_type_id' => $this->halfYearly->id,
        'class_id' => $sourceClass->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
    ]);
    $exam->subjectConfigs()->create(['subject_id' => $this->bangla->id, 'written_total' => 80, 'total_marks' => 80, 'pass_mark' => 26]);
    $exam->subjectConfigs()->create(['subject_id' => $agriculture->id, 'written_total' => 50, 'total_marks' => 50, 'pass_mark' => 17]);

    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('copyFromExam')->table())
        ->fillForm(['source_class_id' => $sourceClass->id, 'exam_id' => $exam->id])
        ->assertSchemaStateSet(['subject_ids' => [$this->bangla->id]], 'mountedActionSchema0')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('1টা বিষয় কপি হয়েছে।');

    expect(ExamSubjectTemplate::where('class_id', $this->class->id)->sole())
        ->exam_type_id->toBe($this->halfYearly->id)
        ->subject_id->toBe($this->bangla->id)
        ->total_marks->toBe(80);
});

it('copies one exam type\'s defaults to another of the same class, but not onto itself', function () {
    templateFor($this->class, $this->halfYearly, $this->bangla);
    templateFor($this->class, $this->halfYearly, $this->math);

    $relationManager = fn () => Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class]);

    $relationManager()
        ->callAction(TestAction::make('copyFromClass')->table(), [
            'source_class_id' => $this->class->id,
            'source_exam_type_id' => $this->halfYearly->id,
            'exam_type_id' => $this->halfYearly->id,
        ])
        ->assertHasFormErrors(['exam_type_id']);

    $relationManager()
        ->callAction(TestAction::make('copyFromClass')->table(), [
            'source_class_id' => $this->class->id,
            'source_exam_type_id' => $this->halfYearly->id,
            'exam_type_id' => $this->classTest->id,
        ])
        ->assertHasNoFormErrors();

    expect(ExamSubjectTemplate::where('exam_type_id', $this->classTest->id)->count())->toBe(2);
    assertDatabaseCount(ExamSubjectTemplate::class, 4);
});

it('makes an exam\'s subject configs the defaults of its exam type', function () {
    $exam = Exam::create([
        'exam_type_id' => $this->halfYearly->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
    ]);
    $exam->subjectConfigs()->create(['subject_id' => $this->bangla->id, 'mcq_total' => 25, 'written_total' => 75, 'total_marks' => 100, 'pass_mark' => 33, 'check_mcq_pass' => true, 'mcq_pass_mark' => 8]);
    templateFor($this->class, $this->halfYearly, $this->math);

    Livewire::test(ExamSubjectTemplatesRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->callAction(TestAction::make('copyFromExam')->table(), ['exam_id' => $exam->id])
        ->assertHasNoFormErrors()
        ->assertNotified('1টা বিষয় কপি হয়েছে।');

    assertDatabaseHas(ExamSubjectTemplate::class, [
        'class_id' => $this->class->id,
        'exam_type_id' => $this->halfYearly->id,
        'subject_id' => $this->bangla->id,
        'mcq_total' => 25,
        'mcq_pass_mark' => 8,
        'written_total' => 75,
        'check_mcq_pass' => true,
    ]);

    // The default the exam did not have stays.
    assertDatabaseHas(ExamSubjectTemplate::class, ['class_id' => $this->class->id, 'subject_id' => $this->math->id]);
});
