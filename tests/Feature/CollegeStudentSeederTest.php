<?php

use App\Enums\OptionalSubjectRole;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\Group;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use Database\Seeders\ClassSeeder;
use Database\Seeders\ClassSubjectSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\Students\Class11StudentSeeder;
use Database\Seeders\Students\Class12StudentSeeder;
use Database\Seeders\Students\CollegeStudentSeeder;
use Database\Seeders\StudentSeeder;
use Database\Seeders\SubjectSeeder;
use Database\Seeders\TeacherSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;

uses(RefreshDatabase::class);

function seedCollegeStudentSeederPrerequisites(): void
{
    test()->seed(RoleSeeder::class);
    test()->seed(UserSeeder::class);
    test()->seed(TeacherSeeder::class);
    test()->seed(ClassSeeder::class);
    test()->seed(SubjectSeeder::class);
    test()->seed(ClassSubjectSeeder::class);
}

function collegeStudentRowCount(): int
{
    return collect(CollegeStudentSeeder::DATA_FILES)
        ->sum(fn (string $file): int => count(CollegeStudentSeeder::readRows(database_path("seeders/Students/data/{$file}"))));
}

/** @return Collection<int, StudentProfile> */
function studentsOfClass(string $className): Collection
{
    return StudentProfile::where('current_class_id', Classes::where('name', $className)->value('id'))->get();
}

it('builds a 6-digit roll from the session year and the last four digits of the file roll', function () {
    expect(CollegeStudentSeeder::rollNo(2025, '252159'))->toBe(252159)
        ->and(CollegeStudentSeeder::rollNo(2026, '252159'))->toBe(262159)
        ->and(CollegeStudentSeeder::rollNo(2025, '2525203'))->toBe(255203);
});

it('seeds every csv row into class 12 with last year as the session and its rolls', function () {
    seedCollegeStudentSeederPrerequisites();
    test()->seed(Class12StudentSeeder::class);

    $students = studentsOfClass('Class 12');
    $sessionPrefix = (now()->year - 1) % 100;

    expect($students)->toHaveCount(collegeStudentRowCount())
        ->and($students->pluck('session_year')->unique()->all())->toBe([now()->year - 1])
        ->and($students->every(fn (StudentProfile $student): bool => strlen((string) $student->roll_no) === 6
            && intdiv($student->roll_no, 10000) === $sessionPrefix))->toBeTrue();
});

it('seeds the same rows into class 11 with the current year as the session', function () {
    seedCollegeStudentSeederPrerequisites();
    test()->seed(Class12StudentSeeder::class);
    test()->seed(Class11StudentSeeder::class);

    $class11 = studentsOfClass('Class 11');
    $class12 = studentsOfClass('Class 12');

    expect($class11)->toHaveCount($class12->count())
        ->and($class11->pluck('session_year')->unique()->all())->toBe([now()->year])
        ->and($class11->pluck('roll_no')->map(fn (int $roll): int => $roll % 10000)->sort()->values()->all())
        ->toBe($class12->pluck('roll_no')->map(fn (int $roll): int => $roll % 10000)->sort()->values()->all());
});

it('gives every student their group, main optional subjects as their group requires and a 4th subject', function () {
    seedCollegeStudentSeederPrerequisites();
    test()->seed(Class12StudentSeeder::class);

    foreach (studentsOfClass('Class 12') as $student) {
        $roles = StudentOptionalSubject::where('student_id', $student->id)->pluck('role');

        expect($student->current_group_id)->not->toBeNull()
            ->and($roles->filter(fn (OptionalSubjectRole $role): bool => $role === OptionalSubjectRole::MainOptional))
            ->toHaveCount(ClassGroup::mainOptionalCount($student->current_class_id, $student->current_group_id))
            ->and($roles->contains(OptionalSubjectRole::ExtraOptional))->toBeTrue();
    }
});

it('does not add the students again on a second run', function () {
    seedCollegeStudentSeederPrerequisites();
    test()->seed(Class12StudentSeeder::class);

    $countBefore = StudentProfile::count();

    test()->seed(Class12StudentSeeder::class);

    expect(StudentProfile::count())->toBe($countBefore);
});

it('gives every student a Student ID even with model events off, as DatabaseSeeder runs it', function () {
    seedCollegeStudentSeederPrerequisites();

    Model::withoutEvents(fn () => app(Class11StudentSeeder::class)->run());

    expect(studentsOfClass('Class 11'))->not->toBeEmpty()
        ->and(StudentProfile::whereNull('student_id_no')->count())->toBe(0);
});

it('keeps random students out of the classes the college seeders filled', function () {
    seedCollegeStudentSeederPrerequisites();
    test()->seed(Class12StudentSeeder::class);

    $class12Count = studentsOfClass('Class 12')->count();

    test()->seed(StudentSeeder::class);

    expect(studentsOfClass('Class 12'))->toHaveCount($class12Count)
        ->and(studentsOfClass('Class 11'))->not->toBeEmpty();
});

it('seeds each group\'s students with their bangla names from the csv', function (string $file, string $groupName) {
    seedCollegeStudentSeederPrerequisites();
    test()->seed(Class12StudentSeeder::class);

    $namesByRoll = collect(CollegeStudentSeeder::readRows(database_path("seeders/Students/data/{$file}")))
        ->mapWithKeys(fn (array $row): array => [CollegeStudentSeeder::rollNo(now()->year - 1, $row['roll_no']) => $row['name_bn']]);

    $students = studentsOfClass('Class 12')->where('current_group_id', Group::where('name', $groupName)->value('id'));

    expect($students)->toHaveCount($namesByRoll->count())
        ->and($students->every(fn (StudentProfile $student): bool => preg_match('/\p{Bengali}/u', $student->name_bn) === 1))->toBeTrue()
        ->and($students->mapWithKeys(fn (StudentProfile $student): array => [$student->roll_no => $student->name_bn])->sortKeys()->all())
        ->toBe($namesByRoll->sortKeys()->all());
})->with([
    'science' => ['science.csv', 'Science'],
    'business studies' => ['business-studies.csv', 'Business Studies'],
    'humanities' => ['humanities.csv', 'Humanities'],
]);

it('uses the english name when the bangla name was lost to "?" in the csv', function () {
    expect(CollegeStudentSeeder::banglaNameOrFallback(['name_bn' => '????? ?????', 'name' => 'MST. SOMAYA KHATUN']))->toBe('MST. SOMAYA KHATUN')
        ->and(CollegeStudentSeeder::banglaNameOrFallback(['name_bn' => 'সুমাইয়া খাতুন', 'name' => 'MST. SOMAYA KHATUN']))->toBe('সুমাইয়া খাতুন');
});
