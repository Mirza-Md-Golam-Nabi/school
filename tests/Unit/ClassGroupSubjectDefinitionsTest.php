<?php

use App\Enums\SubjectType;
use App\Support\ClassGroupSubjectDefinitions;
use App\Support\SubjectDefinitions;

it('lists the science, business studies, and humanities groups', function () {
    expect(ClassGroupSubjectDefinitions::SECONDARY_GROUPS)->toBe(['Science', 'Business Studies', 'Humanities']);
});

it('marks the all-student compulsory and optional subjects with a null group', function () {
    $entries = collect(ClassGroupSubjectDefinitions::secondary())->whereNull('group');

    expect($entries)->toHaveCount(2);

    $compulsory = $entries->firstWhere('subject_type', SubjectType::Compulsory);
    $optional = $entries->firstWhere('subject_type', SubjectType::Optional);

    expect($compulsory['subjects'])->toContain('Bangla 1st Paper', 'English 1st Paper', 'Information & Communication Technology')
        ->and($optional['subjects'])->toContain('Agricultural Education', 'Home Science', 'Economics');
});

it('assigns compulsory and optional subjects to the science group', function () {
    $entries = collect(ClassGroupSubjectDefinitions::secondary())->where('group', 'Science');

    $compulsory = $entries->firstWhere('subject_type', SubjectType::Compulsory);
    $optional = $entries->firstWhere('subject_type', SubjectType::Optional);

    expect($compulsory['subjects'])->toBe(['Physics', 'Chemistry', 'Bangladesh and Global Studies'])
        ->and($optional['subjects'])->toBe(['Biology', 'Higher Mathematics']);
});

it('shares General Science between the business studies and humanities groups', function () {
    $entries = collect(ClassGroupSubjectDefinitions::secondary());

    $businessStudies = $entries->firstWhere('group', 'Business Studies');
    $humanities = $entries->firstWhere('group', 'Humanities');

    expect($businessStudies['subjects'])->toContain('General Science')
        ->and($humanities['subjects'])->toContain('General Science')
        ->and($businessStudies['subject_type'])->toBe(SubjectType::Compulsory)
        ->and($humanities['subject_type'])->toBe(SubjectType::Compulsory);
});

it('lists the class 6-8 compulsory subjects with a null group', function () {
    $entries = collect(ClassGroupSubjectDefinitions::classSixToEight());

    expect($entries)->toHaveCount(1);

    $entry = $entries->first();

    expect($entry['group'])->toBeNull()
        ->and($entry['subject_type'])->toBe(SubjectType::Compulsory)
        ->and($entry['subjects'])->toBe([
            'Bangla 1st Paper',
            'Bangla 2nd Paper',
            'English 1st Paper',
            'English 2nd Paper',
            'Mathematics',
            'Religious Studies',
            'Information & Communication Technology',
            'General Science',
            'Agricultural Education',
        ]);
});

it('lists the primary level compulsory subjects with a null group', function () {
    $entries = collect(ClassGroupSubjectDefinitions::primary());

    expect($entries)->toHaveCount(1);

    $entry = $entries->first();

    expect($entry['group'])->toBeNull()
        ->and($entry['subject_type'])->toBe(SubjectType::Compulsory)
        ->and($entry['subjects'])->toBe([
            'Bangla',
            'English',
            'Mathematics',
            'Bangladesh and Global Studies',
            'Science',
            'Religious Studies',
        ]);
});

it('uses only subjects from the college subject list for the college mapping', function () {
    $collegeNames = collect(SubjectDefinitions::college())->pluck('name');

    $mappedNames = collect(ClassGroupSubjectDefinitions::college())->flatMap(fn (array $entry): array => $entry['subjects']);

    expect($mappedNames->diff($collegeNames)->all())->toBe([]);
});

it('gives every college group main subjects only, never their papers', function () {
    $papers = collect(SubjectDefinitions::college())
        ->filter(fn (array $subject): bool => isset($subject['paper_of']))
        ->pluck('name');

    $groupSubjects = collect(ClassGroupSubjectDefinitions::college())
        ->whereNotNull('group')
        ->flatMap(fn (array $entry): array => $entry['subjects']);

    expect($groupSubjects->intersect($papers)->all())->toBe([])
        ->and(collect(ClassGroupSubjectDefinitions::college())->pluck('group')->filter()->unique()->values()->all())
        ->toBe(ClassGroupSubjectDefinitions::SECONDARY_GROUPS);
});

it('makes bangla and english papers and ict compulsory for every college group', function () {
    $entry = collect(ClassGroupSubjectDefinitions::college())
        ->whereNull('group')
        ->where('subject_type', SubjectType::Compulsory)
        ->sole();

    expect($entry['subjects'])->toBe([
        'Bangla 1st Paper',
        'Bangla 2nd Paper',
        'English 1st Paper',
        'English 2nd Paper',
        'Information and Communication Technology',
    ]);
});

it('lists each subject only once within a college group', function () {
    collect(ClassGroupSubjectDefinitions::college())
        ->groupBy(fn (array $entry): string => $entry['group'] ?? 'all')
        ->each(function ($entries): void {
            $names = $entries->flatMap(fn (array $entry): array => $entry['subjects']);

            expect($names->duplicates()->all())->toBe([]);
        });
});
