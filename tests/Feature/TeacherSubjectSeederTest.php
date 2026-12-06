<?php

use App\Models\Classes;
use App\Models\Subject;
use App\Models\TeacherSubject;
use Database\Seeders\ClassSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubjectSeeder;
use Database\Seeders\TeacherSeeder;
use Database\Seeders\TeacherSubjectSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(UserSeeder::class);
    $this->seed(TeacherSeeder::class);
    $this->seed(ClassSeeder::class);
    $this->seed(SubjectSeeder::class);
});

function expectedTeacherSubjectCount(): int
{
    return Classes::with('sections')->active()->get()
        ->sum(fn (Classes $class): int => max($class->sections->count(), 1)) * Subject::count();
}

it('assigns one teacher to every subject of every class section in the current session', function () {
    $this->seed(TeacherSubjectSeeder::class);

    expect(TeacherSubject::count())->toBe(expectedTeacherSubjectCount())
        ->and(TeacherSubject::where('session_year', (int) now()->format('Y'))->count())->toBe(TeacherSubject::count())
        ->and(TeacherSubject::whereNull('teacher_id')->exists())->toBeFalse();
});

it('does not add the assignments again on a second run', function () {
    $this->seed(TeacherSubjectSeeder::class);
    $firstRun = TeacherSubject::orderBy('id')->pluck('teacher_id', 'id');

    $this->seed(TeacherSubjectSeeder::class);

    expect(TeacherSubject::orderBy('id')->pluck('teacher_id', 'id')->all())->toBe($firstRun->all());
});
