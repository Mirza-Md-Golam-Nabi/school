<?php

use App\Actions\ApplyExamSubjectTemplatesAction;
use App\Enums\JointPassParts;
use App\Enums\SubjectType;
use App\Enums\UserType;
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
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    $this->class = Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);
    $this->examType = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);
    $this->exam = Exam::create([
        'exam_type_id' => $this->examType->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);

    $this->ict = Subject::create(['name' => 'ICT', 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    $this->ict->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);
});

/**
 * ICT: CQ 10 + MCQ 15 passed together on 8, Practical 25, pass 17 of 50.
 *
 * @param  array<string, mixed>  $attributes
 */
function jointPassIctConfig(array $attributes = []): ExamSubjectConfig
{
    return new ExamSubjectConfig([
        'written_total' => 10,
        'mcq_total' => 15,
        'practical_total' => 25,
        'total_marks' => 50,
        'pass_mark' => 17,
        'check_joint_pass' => true,
        'joint_pass_parts' => JointPassParts::WrittenMcq,
        'joint_pass_mark' => 8,
        ...$attributes,
    ]);
}

function jointPassResult(float $written, float $mcq, float $practical): StudentResult
{
    return new StudentResult([
        'written_marks' => $written,
        'mcq_marks' => $mcq,
        'practical_marks' => $practical,
        'total_marks' => $written + $mcq + $practical,
    ]);
}

function jointPassManager(Exam $exam): mixed
{
    return Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $exam, 'pageClass' => EditExam::class]);
}

it('judges the ICT pass on the CQ + MCQ joint pass mark and the overall pass mark', function (float $written, float $mcq, float $practical, bool $passes) {
    expect(jointPassIctConfig()->isPassedBy(jointPassResult($written, $mcq, $practical)))->toBe($passes);
})->with([
    'joint and total reached' => [3, 5, 20, true],
    'joint missed by one mark' => [2, 5, 25, false],
    'joint reached, total missed' => [4, 4, 5, false],
    'joint reached by MCQ alone' => [0, 8, 10, true],
]);

it('still checks a part\'s own pass mark inside the joint pass', function () {
    $config = jointPassIctConfig(['check_written_pass' => true, 'written_pass_mark' => 3]);

    expect($config->isPassedBy(jointPassResult(2, 10, 20)))->toBeFalse()
        ->and($config->isPassedBy(jointPassResult(3, 10, 20)))->toBeTrue();
});

it('checks the practical on its own beside the CQ + MCQ joint pass', function () {
    $config = jointPassIctConfig(['check_practical_pass' => true, 'practical_pass_mark' => 8]);

    expect($config->isPassedBy(jointPassResult(5, 10, 7)))->toBeFalse()
        ->and($config->isPassedBy(jointPassResult(5, 10, 8)))->toBeTrue();
});

it('ignores the joint pass mark while the joint pass is off', function () {
    $config = jointPassIctConfig(['check_joint_pass' => false]);

    expect($config->isPassedBy(jointPassResult(2, 5, 25)))->toBeTrue()
        ->and($config->checksPartPassMarks())->toBeFalse();
});

it('lets an admin set the ICT joint pass on an exam', function () {
    jointPassManager($this->exam)
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'subject_id' => $this->ict->id,
            'written_total' => 10,
            'mcq_total' => 15,
            'practical_total' => 25,
            'check_practical_pass' => true,
            'practical_pass_mark' => 8,
            'check_joint_pass' => true,
            'joint_pass_parts' => JointPassParts::WrittenMcq->value,
            'joint_pass_mark' => 8,
            'pass_mark' => 17,
        ])
        ->assertHasNoFormErrors();

    expect(ExamSubjectConfig::where('exam_id', $this->exam->id)->sole())
        ->total_marks->toBe(50)
        ->check_joint_pass->toBeTrue()
        ->joint_pass_parts->toBe(JointPassParts::WrittenMcq)
        ->joint_pass_mark->toBe(8)
        ->check_practical_pass->toBeTrue();
});

it('needs the two parts and the joint pass mark once the joint pass is on', function () {
    jointPassManager($this->exam)
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'subject_id' => $this->ict->id,
            'written_total' => 10,
            'mcq_total' => 15,
            'practical_total' => 25,
            'check_joint_pass' => true,
            'pass_mark' => 17,
        ])
        ->assertHasFormErrors(['joint_pass_parts' => 'required', 'joint_pass_mark' => 'required']);
});

it('does not take a joint pass mark above the two parts\' total', function () {
    jointPassManager($this->exam)
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'subject_id' => $this->ict->id,
            'written_total' => 10,
            'mcq_total' => 15,
            'practical_total' => 25,
            'check_joint_pass' => true,
            'joint_pass_parts' => JointPassParts::WrittenMcq->value,
            'joint_pass_mark' => 26,
            'pass_mark' => 17,
        ])
        ->assertHasFormErrors(['joint_pass_mark' => 'max']);
});

it('offers only the pairs of parts taken in the exam', function () {
    jointPassManager($this->exam)
        ->mountAction(TestAction::make(CreateAction::class)->table())
        ->fillForm(['subject_id' => $this->ict->id, 'practical_applicable' => false, 'check_joint_pass' => true])
        ->assertSchemaComponentExists('joint_pass_parts', checkComponentUsing: fn ($select): bool => array_keys($select->getOptions()) === [JointPassParts::WrittenMcq->value]);
});

it('clears the joint pass when one of its parts is no longer taken', function () {
    $config = $this->exam->subjectConfigs()->create([
        'subject_id' => $this->ict->id,
        'written_total' => 10,
        'mcq_total' => 15,
        'practical_total' => 25,
        'total_marks' => 50,
        'pass_mark' => 17,
        'check_joint_pass' => true,
        'joint_pass_parts' => JointPassParts::WrittenMcq,
        'joint_pass_mark' => 8,
    ]);

    jointPassManager($this->exam)
        ->mountAction(TestAction::make(EditAction::class)->table($config))
        ->fillForm(['mcq_applicable' => false])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($config->refresh())
        ->mcq_total->toBeNull()
        ->check_joint_pass->toBeFalse()
        ->joint_pass_parts->toBeNull()
        ->joint_pass_mark->toBeNull();
});

it('clears the joint pass parts and mark when the joint pass is turned off', function () {
    $config = $this->exam->subjectConfigs()->create([
        'subject_id' => $this->ict->id,
        'written_total' => 10,
        'mcq_total' => 15,
        'practical_total' => 25,
        'total_marks' => 50,
        'pass_mark' => 17,
        'check_joint_pass' => true,
        'joint_pass_parts' => JointPassParts::WrittenMcq,
        'joint_pass_mark' => 8,
    ]);

    jointPassManager($this->exam)
        ->mountAction(TestAction::make(EditAction::class)->table($config))
        ->fillForm(['check_joint_pass' => false])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($config->refresh())
        ->check_joint_pass->toBeFalse()
        ->joint_pass_parts->toBeNull()
        ->joint_pass_mark->toBeNull();
});

it('brings the class default\'s joint pass onto the exam', function () {
    ExamSubjectTemplate::factory()->create([
        'class_id' => $this->class->id,
        'exam_type_id' => $this->examType->id,
        'subject_id' => $this->ict->id,
        'written_total' => 10,
        'mcq_total' => 15,
        'practical_total' => 25,
        'total_marks' => 50,
        'pass_mark' => 17,
        'check_joint_pass' => true,
        'joint_pass_parts' => JointPassParts::WrittenMcq,
        'joint_pass_mark' => 8,
    ]);

    app(ApplyExamSubjectTemplatesAction::class)->handle($this->exam);

    expect(ExamSubjectConfig::where('exam_id', $this->exam->id)->sole())
        ->check_joint_pass->toBeTrue()
        ->joint_pass_parts->toBe(JointPassParts::WrittenMcq)
        ->joint_pass_mark->toBe(8);
});
