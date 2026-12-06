<?php

use App\Support\SubjectDefinitions;

it('defines the primary level subjects', function () {
    $names = collect(SubjectDefinitions::primary())->pluck('name');

    expect($names)->toContain('Bangla', 'English', 'Mathematics', 'Science')
        ->and($names)->not->toContain('Physics');
});

it('defines the secondary level subjects including science, humanities, and business studies optionals', function () {
    $names = collect(SubjectDefinitions::secondary())->pluck('name');

    expect($names)->toContain('Bangla 1st Paper', 'Bangla 2nd Paper', 'English 1st Paper', 'English 2nd Paper')
        ->and($names)->toContain('Physics', 'Chemistry', 'Biology', 'Higher Mathematics')
        ->and($names)->toContain('History of Bangladesh and World Civilization', 'Economics')
        ->and($names)->toContain('Accounting', 'Business Entrepreneurship', 'Finance and Banking');
});

it('marks English papers as written-only and ICT as MCQ + practical only for the secondary level', function () {
    $subjects = collect(SubjectDefinitions::secondary())->keyBy('name');

    expect($subjects['English 1st Paper']['has_mcq'])->toBeFalse()
        ->and($subjects['English 2nd Paper']['has_mcq'])->toBeFalse()
        ->and($subjects['Information & Communication Technology']['has_written'])->toBeFalse()
        ->and($subjects['Information & Communication Technology']['has_practical'])->toBeTrue();
});

it('defines the college level subjects including science, humanities, and business studies groups', function () {
    $names = collect(SubjectDefinitions::college())->pluck('name');

    expect($names)->toHaveCount(61)
        ->and($names)->toContain('Bangla', 'English', 'Information and Communication Technology')
        ->and($names)->toContain('Physics', 'Physics 1st Paper', 'Physics 2nd Paper', 'Higher Mathematics')
        ->and($names)->toContain('Logic', 'Sociology', 'Social Work', 'Islamic Studies')
        ->and($names)->toContain('Accounting', 'Business Organization and Management');
});

it('lists every college main subject before its papers, bangla and english included', function () {
    $subjects = collect(SubjectDefinitions::college())->values();
    $positions = $subjects->pluck('name')->flip();

    $papers = $subjects->filter(fn (array $subject): bool => isset($subject['paper_of']));

    expect($papers)->toHaveCount(40);

    foreach ($papers as $index => $paper) {
        expect($positions)->toHaveKey($paper['paper_of'])
            ->and($positions[$paper['paper_of']])->toBeLessThan($index);
    }

    expect($papers->where('paper_of', 'Bangla')->pluck('name')->all())->toBe(['Bangla 1st Paper', 'Bangla 2nd Paper'])
        ->and($papers->where('paper_of', 'English')->pluck('name')->all())->toBe(['English 1st Paper', 'English 2nd Paper']);
});

it('shares the same science-group subject names between secondary and college so they resolve to one record', function () {
    $secondary = collect(SubjectDefinitions::secondary())->pluck('name');
    $college = collect(SubjectDefinitions::college())->pluck('name');

    foreach (['Physics', 'Chemistry', 'Biology', 'Higher Mathematics'] as $shared) {
        expect($secondary)->toContain($shared)
            ->and($college)->toContain($shared);
    }
});

it('every subject definition has a unique code within its own level', function () {
    foreach ([SubjectDefinitions::primary(), SubjectDefinitions::secondary(), SubjectDefinitions::college()] as $subjects) {
        // College main subjects (Physics) carry no code - only their papers do.
        $codes = collect($subjects)->pluck('code')->filter();

        expect($codes->unique())->toHaveCount($codes->count());
    }
});
