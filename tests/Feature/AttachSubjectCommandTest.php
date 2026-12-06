<?php

use App\Enums\SubjectType;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Subject;
use App\Support\ClassGroupSubjectDefinitions;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('fails when no option is given', function () {
    $this->artisan('attach:subject')
        ->assertExitCode(1);
});

it('fails when the secondary classes have not been created yet', function () {
    $this->artisan('attach:subject', ['--secondary' => true])
        ->assertExitCode(1);

    expect(Group::count())->toBe(0);
});

it('fails when the class 6-8 classes have not been created yet', function () {
    $this->artisan('attach:subject', ['--class-6-8' => true])
        ->assertExitCode(1);

    expect(ClassGroupSubject::count())->toBe(0);
});

it('fails when the primary classes have not been created yet', function () {
    $this->artisan('attach:subject', ['--primary' => true])
        ->assertExitCode(1);

    expect(ClassGroupSubject::count())->toBe(0);
});

it('creates the science, business studies, and humanities groups and links them to class 9 and 10', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', ['--secondary' => true])
        ->assertExitCode(0);

    expect(Group::pluck('name')->sort()->values()->all())->toBe(['Business Studies', 'Humanities', 'Science']);

    $class9 = Classes::where('name', 'Class 9')->first();
    $class10 = Classes::where('name', 'Class 10')->first();

    expect($class9->groups()->count())->toBe(3)
        ->and($class10->groups()->count())->toBe(3);

    // Class 6-8 have no groups and must not be linked to any group.
    $class6 = Classes::where('name', 'Class 6')->first();
    expect($class6->groups()->count())->toBe(0);
});

it('creates the groups with their bengali names', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', ['--secondary' => true])
        ->assertExitCode(0);

    expect(Group::pluck('name_bn', 'name')->all())
        ->toEqual(ClassGroupSubjectDefinitions::SECONDARY_GROUP_NAMES_BN);
});

it('fills a blank bengali name on an existing group but keeps a set one', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);

    Group::create(['name' => 'Science', 'is_active' => true]);
    Group::create(['name' => 'Business Studies', 'name_bn' => 'Custom Business Studies', 'is_active' => true]);

    $this->artisan('attach:subject', ['--secondary' => true])
        ->assertExitCode(0);

    expect(Group::where('name', 'Science')->value('name_bn'))
        ->toBe(ClassGroupSubjectDefinitions::SECONDARY_GROUP_NAMES_BN['Science'])
        ->and(Group::where('name', 'Business Studies')->value('name_bn'))->toBe('Custom Business Studies');
});

it('attaches all-student compulsory and optional subjects with a null group', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('attach:subject', ['--secondary' => true])->assertExitCode(0);

    $class9 = Classes::where('name', 'Class 9')->first();

    $ictAttachment = ClassGroupSubject::query()
        ->where('class_id', $class9->id)
        ->whereNull('group_id')
        ->whereHas('subject', fn ($query) => $query->where('name', 'Information & Communication Technology'))
        ->first();

    expect($ictAttachment)->not->toBeNull()
        ->and($ictAttachment->subject_type)->toBe(SubjectType::Compulsory);

    $economicsAttachment = ClassGroupSubject::query()
        ->where('class_id', $class9->id)
        ->whereNull('group_id')
        ->whereHas('subject', fn ($query) => $query->where('name', 'Economics'))
        ->first();

    expect($economicsAttachment)->not->toBeNull()
        ->and($economicsAttachment->subject_type)->toBe(SubjectType::Optional);
});

it('attaches group-specific compulsory and optional subjects to the correct group', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('attach:subject', ['--secondary' => true])->assertExitCode(0);

    $class9 = Classes::where('name', 'Class 9')->first();
    $science = Group::where('name', 'Science')->first();
    $businessStudies = Group::where('name', 'Business Studies')->first();
    $humanities = Group::where('name', 'Humanities')->first();

    $biologyForScience = ClassGroupSubject::query()
        ->where('class_id', $class9->id)
        ->where('group_id', $science->id)
        ->whereHas('subject', fn ($query) => $query->where('name', 'Biology'))
        ->first();

    expect($biologyForScience->subject_type)->toBe(SubjectType::Optional);

    // General Science is compulsory for both Business Studies and Humanities, as two distinct attachments.
    $generalScience = Subject::where('name', 'General Science')->first();

    $forBusinessStudies = ClassGroupSubject::query()
        ->where('class_id', $class9->id)
        ->where('group_id', $businessStudies->id)
        ->where('subject_id', $generalScience->id)
        ->first();

    $forHumanities = ClassGroupSubject::query()
        ->where('class_id', $class9->id)
        ->where('group_id', $humanities->id)
        ->where('subject_id', $generalScience->id)
        ->first();

    expect($forBusinessStudies)->not->toBeNull()
        ->and($forBusinessStudies->subject_type)->toBe(SubjectType::Compulsory)
        ->and($forHumanities)->not->toBeNull()
        ->and($forHumanities->subject_type)->toBe(SubjectType::Compulsory);
});

it('is idempotent - running the command twice creates no extra rows', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', ['--secondary' => true])->assertExitCode(0);
    $groupCountAfterFirstRun = Group::count();
    $attachmentCountAfterFirstRun = ClassGroupSubject::count();

    $this->artisan('attach:subject', ['--secondary' => true])->assertExitCode(0);

    expect(Group::count())->toBe($groupCountAfterFirstRun)
        ->and(ClassGroupSubject::count())->toBe($attachmentCountAfterFirstRun);
});

it('skips a mapped subject that has not been created yet without failing', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    // Deliberately skip create:subject so no Subject rows exist yet.

    $this->artisan('attach:subject', ['--secondary' => true])
        ->assertExitCode(0);

    expect(ClassGroupSubject::count())->toBe(0)
        ->and(Group::count())->toBe(3);
});

it('attaches the class 6-8 compulsory subjects with no group, without creating any group', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', ['--class-6-8' => true])
        ->assertExitCode(0);

    expect(Group::count())->toBe(0);

    foreach (['Class 6', 'Class 7', 'Class 8'] as $className) {
        $class = Classes::where('name', $className)->first();

        $agricultureAttachment = ClassGroupSubject::query()
            ->where('class_id', $class->id)
            ->whereNull('group_id')
            ->whereHas('subject', fn ($query) => $query->where('name', 'Agricultural Education'))
            ->first();

        expect($agricultureAttachment)->not->toBeNull()
            ->and($agricultureAttachment->subject_type)->toBe(SubjectType::Compulsory);
    }

    // Class 9 must not receive the class 6-8 mapping.
    $class9 = Classes::where('name', 'Class 9')->first();
    expect(ClassGroupSubject::where('class_id', $class9->id)->count())->toBe(0);
});

it('attaches both the secondary and class 6-8 mappings in a single run', function () {
    $this->artisan('create:class', ['--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--secondary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', ['--secondary' => true, '--class-6-8' => true])
        ->assertExitCode(0);

    expect(Group::count())->toBe(3);

    $class6 = Classes::where('name', 'Class 6')->first();
    $class9 = Classes::where('name', 'Class 9')->first();

    expect(ClassGroupSubject::where('class_id', $class6->id)->whereNull('group_id')->exists())->toBeTrue()
        ->and(ClassGroupSubject::where('class_id', $class9->id)->exists())->toBeTrue();
});

it('attaches the primary compulsory subjects with no group, without creating any group', function () {
    $this->artisan('create:class', ['--primary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--primary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', ['--primary' => true])
        ->assertExitCode(0);

    expect(Group::count())->toBe(0);

    foreach (['Class 1', 'Class 2', 'Class 3', 'Class 4', 'Class 5'] as $className) {
        $class = Classes::where('name', $className)->first();

        $banglaAttachment = ClassGroupSubject::query()
            ->where('class_id', $class->id)
            ->whereNull('group_id')
            ->whereHas('subject', fn ($query) => $query->where('name', 'Bangla'))
            ->first();

        expect($banglaAttachment)->not->toBeNull()
            ->and($banglaAttachment->subject_type)->toBe(SubjectType::Compulsory);
    }
});

it('attaches all three primary/6-8/secondary mappings together', function () {
    $this->artisan('create:class', ['--primary' => true, '--secondary' => true])->assertExitCode(0);
    $this->artisan('create:subject', ['--primary' => true, '--secondary' => true])->assertExitCode(0);

    $this->artisan('attach:subject', [
        '--primary' => true,
        '--class-6-8' => true,
        '--secondary' => true,
    ])->assertExitCode(0);

    expect(Group::count())->toBe(3);

    $class1 = Classes::where('name', 'Class 1')->first();
    $class6 = Classes::where('name', 'Class 6')->first();
    $class9 = Classes::where('name', 'Class 9')->first();

    expect(ClassGroupSubject::where('class_id', $class1->id)->whereNull('group_id')->exists())->toBeTrue()
        ->and(ClassGroupSubject::where('class_id', $class6->id)->whereNull('group_id')->exists())->toBeTrue()
        ->and(ClassGroupSubject::where('class_id', $class9->id)->exists())->toBeTrue();
});

/**
 * Class 11-12 with every college subject, ready for `attach:subject --college`.
 */
function prepareCollegeClassesAndSubjects(): void
{
    test()->artisan('create:class', ['--college' => true])->assertExitCode(0);
    test()->artisan('create:subject', ['--college' => true])->assertExitCode(0);
}

it('fails when the college classes have not been created yet', function () {
    $this->artisan('attach:subject', ['--college' => true])
        ->assertExitCode(1);

    expect(ClassGroupSubject::count())->toBe(0);
});

it('attaches the college mapping to class 11 and 12 and links the three groups', function () {
    prepareCollegeClassesAndSubjects();

    $this->artisan('attach:subject', ['--college' => true, '--no-interaction' => true])
        ->assertExitCode(0);

    $classEleven = Classes::where('name', 'Class 11')->firstOrFail();
    $humanities = Group::where('name', 'Humanities')->firstOrFail();

    expect($classEleven->groups()->pluck('name')->sort()->values()->all())->toBe(['Business Studies', 'Humanities', 'Science']);

    $typeOf = fn (string $subjectName, ?int $groupId): ?SubjectType => ClassGroupSubject::query()
        ->where('class_id', $classEleven->id)
        ->where('group_id', $groupId)
        ->where('subject_id', Subject::where('name', $subjectName)->value('id'))
        ->first()
        ?->subject_type;

    expect($typeOf('Bangla', null))->toBe(SubjectType::Compulsory)
        ->and($typeOf('Bangla 1st Paper', null))->toBeNull()
        ->and($typeOf('Statistics', null))->toBe(SubjectType::ExtraOnly)
        ->and($typeOf('Economics', $humanities->id))->toBe(SubjectType::MainOnly)
        // Only the main subject is attached - its papers follow it.
        ->and($typeOf('Physics 1st Paper', Group::where('name', 'Science')->value('id')))->toBeNull()
        ->and($typeOf('Physics', Group::where('name', 'Science')->value('id')))->toBe(SubjectType::Compulsory);

    $mappedCount = collect(ClassGroupSubjectDefinitions::college())->sum(fn (array $entry): int => count($entry['subjects']));

    expect(ClassGroupSubject::where('class_id', $classEleven->id)->count())->toBe($mappedCount);
});

it('keeps the saved main optional counts when run with no interaction', function () {
    prepareCollegeClassesAndSubjects();

    $this->artisan('attach:subject', ['--college' => true, '--no-interaction' => true])->assertExitCode(0);

    $classEleven = Classes::where('name', 'Class 11')->firstOrFail();
    $humanities = Group::where('name', 'Humanities')->firstOrFail();

    ClassGroup::where('class_id', $classEleven->id)->where('group_id', $humanities->id)->firstOrFail()->update(['main_optional_count' => 3]);

    $this->artisan('attach:subject', ['--college' => true, '--no-interaction' => true])->assertExitCode(0);

    expect(ClassGroup::mainOptionalCount($classEleven->id, $humanities->id))->toBe(3);
});

it('sets the main optional counts from the option and asks for the groups left out', function () {
    prepareCollegeClassesAndSubjects();

    $this->artisan('attach:subject', ['--college' => true, '--main-optional' => 'Humanities:3, Science:1'])
        ->expectsQuestion('How many main optional subjects does a Business Studies student take?', '0')
        ->assertExitCode(0);

    $groupId = fn (string $name): int => Group::where('name', $name)->value('id');

    foreach (Classes::whereIn('name', ['Class 11', 'Class 12'])->get() as $class) {
        expect(ClassGroup::mainOptionalCount($class->id, $groupId('Humanities')))->toBe(3)
            ->and(ClassGroup::mainOptionalCount($class->id, $groupId('Science')))->toBe(1)
            ->and(ClassGroup::mainOptionalCount($class->id, $groupId('Business Studies')))->toBe(0);
    }
});

it('rejects a main optional count above the group main optional subjects', function () {
    prepareCollegeClassesAndSubjects();

    $this->artisan('attach:subject', ['--college' => true, '--main-optional' => 'Science:5', '--no-interaction' => true])
        ->assertExitCode(1);
});

it('rejects a malformed or unknown --main-optional entry before attaching anything', function (string $option) {
    prepareCollegeClassesAndSubjects();

    $this->artisan('attach:subject', ['--college' => true, '--main-optional' => $option])
        ->assertExitCode(1);

    expect(ClassGroupSubject::count())->toBe(0);
})->with([
    'missing count' => 'Humanities',
    'unknown group' => 'Commerce:1',
]);

it('rejects --main-optional without --college', function () {
    $this->artisan('attach:subject', ['--secondary' => true, '--main-optional' => 'Science:1'])
        ->assertExitCode(1);
});
