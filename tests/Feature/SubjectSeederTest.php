<?php

use App\Models\Subject;
use App\Support\SubjectDefinitions;
use Database\Seeders\SubjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates every subject from the centralized definitions, deduped by name', function () {
    $this->seed(SubjectSeeder::class);

    $expectedNames = collect([
        ...SubjectDefinitions::primary(),
        ...SubjectDefinitions::secondary(),
        ...SubjectDefinitions::college(),
    ])->pluck('name')->unique()->values();

    expect(Subject::count())->toBe($expectedNames->count());

    foreach ($expectedNames as $name) {
        expect(Subject::where('name', $name)->count())->toBe(1);
    }
});

it('respects each subject definition\'s has_practical flag instead of always defaulting to false', function () {
    $this->seed(SubjectSeeder::class);

    expect(Subject::where('name', 'Physics')->firstOrFail()->has_practical)->toBeTrue()
        ->and(Subject::where('name', 'Bangla')->firstOrFail()->has_practical)->toBeFalse();
});

it('creates the college papers with their board codes and links each to its main subject', function () {
    $this->seed(SubjectSeeder::class);

    $physics = Subject::where('name', 'Physics')->firstOrFail();

    expect($physics->papers->pluck('name')->all())->toBe(['Physics 1st Paper', 'Physics 2nd Paper'])
        ->and($physics->isPaper())->toBeFalse()
        ->and($physics->papers->first()->code)->toBe('174')
        ->and(Subject::whereNotNull('parent_subject_id')->count())->toBe(40);
});

it('links the bangla and english papers to their main subject though secondary lists them first', function (string $paper, string $mainSubject) {
    $this->seed(SubjectSeeder::class);

    expect(Subject::where('name', $paper)->value('parent_subject_id'))->toBe(Subject::where('name', $mainSubject)->value('id'))
        ->and(Subject::where('name', $paper)->count())->toBe(1);
})->with([
    ['Bangla 1st Paper', 'Bangla'],
    ['Bangla 2nd Paper', 'Bangla'],
    ['English 1st Paper', 'English'],
    ['English 2nd Paper', 'English'],
]);

it('does not link ict to a main subject', function () {
    $this->seed(SubjectSeeder::class);

    expect(Subject::where('name', 'Information and Communication Technology')->value('parent_subject_id'))->toBeNull();
});

it('sets a blank paper of on a paper seeded earlier, but keeps one the admin set', function () {
    $this->seed(SubjectSeeder::class);

    Subject::where('name', 'Bangla 1st Paper')->update(['parent_subject_id' => null]);
    $other = Subject::create(['name' => 'Bangla Literature', 'is_active' => true]);
    Subject::where('name', 'English 1st Paper')->update(['parent_subject_id' => $other->id]);

    $this->seed(SubjectSeeder::class);

    expect(Subject::where('name', 'Bangla 1st Paper')->value('parent_subject_id'))->toBe(Subject::where('name', 'Bangla')->value('id'))
        ->and(Subject::where('name', 'English 1st Paper')->value('parent_subject_id'))->toBe($other->id);
});

it('does not duplicate subjects when seeded twice', function () {
    $this->seed(SubjectSeeder::class);
    $countAfterFirstRun = Subject::count();

    $this->seed(SubjectSeeder::class);

    expect(Subject::count())->toBe($countAfterFirstRun);
});

it('does not duplicate or overwrite an already-existing subject when seeded again', function () {
    $existing = Subject::create([
        'name' => 'Bangla',
        'code' => 'CUSTOM-BAN',
        'has_mcq' => false,
        'has_written' => true,
        'has_practical' => false,
        'is_active' => true,
    ]);

    $this->seed(SubjectSeeder::class);

    expect(Subject::where('name', 'Bangla')->count())->toBe(1);

    $existing->refresh();

    expect($existing->code)->toBe('CUSTOM-BAN')
        ->and($existing->has_mcq)->toBeFalse();
});
