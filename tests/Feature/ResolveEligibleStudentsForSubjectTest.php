<?php

use App\Actions\ResolveEligibleStudentsForSubject;
use App\Enums\Gender;
use App\Enums\OptionalSubjectRole;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Models\Classes;
use App\Models\Group;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeEligibilityStudent(Classes $class, ?Group $group = null, int $rollNo = 1): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_group_id' => $group?->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

it('returns no students when the class has no attachment for the subject', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $subject = Subject::create(['name' => 'Physics', 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    makeEligibilityStudent($class);

    $students = app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $subject->id);

    expect($students)->toHaveCount(0);
});

it('includes every student for a compulsory subject attached with no group restriction', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $businessStudies = Group::create(['name' => 'Business Studies', 'is_active' => true]);

    $subject = Subject::create(['name' => 'Bangla 1st Paper', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => null, 'subject_type' => SubjectType::Compulsory->value]);

    $scienceStudent = makeEligibilityStudent($class, $science, 1);
    $businessStudiesStudent = makeEligibilityStudent($class, $businessStudies, 2);
    $noGroupStudent = makeEligibilityStudent($class, null, 3);

    $students = app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $subject->id);

    expect($students->pluck('id')->sort()->values()->all())
        ->toBe(collect([$scienceStudent->id, $businessStudiesStudent->id, $noGroupStudent->id])->sort()->values()->all());
});

it('only includes the matching group for a group-specific compulsory subject', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $businessStudies = Group::create(['name' => 'Business Studies', 'is_active' => true]);

    $subject = Subject::create(['name' => 'Physics', 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Compulsory->value]);

    $scienceStudent = makeEligibilityStudent($class, $science, 1);
    makeEligibilityStudent($class, $businessStudies, 2);

    $students = app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $subject->id);

    expect($students->pluck('id')->all())->toBe([$scienceStudent->id]);
});

it('only includes students who picked a group-specific optional subject', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);

    $subject = Subject::create(['name' => 'Biology', 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Optional->value]);

    $studentWhoChoseIt = makeEligibilityStudent($class, $science, 1);
    $studentWhoDidNot = makeEligibilityStudent($class, $science, 2);

    StudentOptionalSubject::create([
        'student_id' => $studentWhoChoseIt->id,
        'class_id' => $class->id,
        'group_id' => $science->id,
        'subject_id' => $subject->id,
        'role' => OptionalSubjectRole::MainOptional,
    ]);

    $students = app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $subject->id);

    expect($students->pluck('id')->all())->toBe([$studentWhoChoseIt->id]);
});

it('only includes students who picked an all-groups optional subject, regardless of their own group', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $businessStudies = Group::create(['name' => 'Business Studies', 'is_active' => true]);

    $subject = Subject::create(['name' => 'Economics', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => null, 'subject_type' => SubjectType::Optional->value]);

    $businessStudiesStudentWhoChoseIt = makeEligibilityStudent($class, $businessStudies, 1);
    makeEligibilityStudent($class, $science, 2);

    StudentOptionalSubject::create([
        'student_id' => $businessStudiesStudentWhoChoseIt->id,
        'class_id' => $class->id,
        'group_id' => $businessStudies->id,
        'subject_id' => $subject->id,
        'role' => OptionalSubjectRole::ExtraOptional,
    ]);

    $students = app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $subject->id);

    expect($students->pluck('id')->all())->toBe([$businessStudiesStudentWhoChoseIt->id]);
});

it('prefers the group-specific attachment over the all-groups one for the same subject', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $businessStudies = Group::create(['name' => 'Business Studies', 'is_active' => true]);
    $arts = Group::create(['name' => 'Arts', 'is_active' => true]);

    $subject = Subject::create(['name' => 'General Science', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => $businessStudies->id, 'subject_type' => SubjectType::Compulsory->value]);
    $subject->classes()->attach($class->id, ['group_id' => $arts->id, 'subject_type' => SubjectType::Compulsory->value]);

    $businessStudiesStudent = makeEligibilityStudent($class, $businessStudies, 1);
    $artsStudent = makeEligibilityStudent($class, $arts, 2);

    $students = app(ResolveEligibleStudentsForSubject::class)->execute($class->id, $subject->id);

    expect($students->pluck('id')->sort()->values()->all())
        ->toBe(collect([$businessStudiesStudent->id, $artsStudent->id])->sort()->values()->all());
});

it('resolves several subjects at once the same as one at a time', function () {
    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $businessStudies = Group::create(['name' => 'Business Studies', 'is_active' => true]);

    $bangla = Subject::create(['name' => 'Bangla 1st Paper', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $bangla->classes()->attach($class->id, ['group_id' => null, 'subject_type' => SubjectType::Compulsory->value]);
    $physics = Subject::create(['name' => 'Physics', 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    $physics->classes()->attach($class->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Compulsory->value]);
    $biology = Subject::create(['name' => 'Biology', 'has_mcq' => true, 'has_written' => true, 'has_practical' => true, 'is_active' => true]);
    $biology->classes()->attach($class->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Optional->value]);
    $notOffered = Subject::create(['name' => 'Accounting', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);

    $scienceStudent = makeEligibilityStudent($class, $science, 1);
    makeEligibilityStudent($class, $science, 2);
    makeEligibilityStudent($class, $businessStudies, 3);

    StudentOptionalSubject::create([
        'student_id' => $scienceStudent->id,
        'class_id' => $class->id,
        'group_id' => $science->id,
        'subject_id' => $biology->id,
        'role' => OptionalSubjectRole::ExtraOptional,
    ]);

    $resolver = app(ResolveEligibleStudentsForSubject::class);
    $subjectIds = [$bangla->id, $physics->id, $biology->id, $notOffered->id];

    $batched = $resolver->executeForSubjects($class->id, $subjectIds, now()->year)
        ->map(fn ($students): array => $students->pluck('id')->all())
        ->all();

    $oneByOne = collect($subjectIds)
        ->mapWithKeys(fn (int $subjectId): array => [$subjectId => $resolver->execute($class->id, $subjectId, now()->year)->pluck('id')->all()])
        ->all();

    expect($batched)->toBe($oneByOne)
        ->and($batched[$bangla->id])->toHaveCount(3)
        ->and($batched[$physics->id])->toHaveCount(2)
        ->and($batched[$biology->id])->toBe([$scienceStudent->id])
        ->and($batched[$notOffered->id])->toBe([]);
});
