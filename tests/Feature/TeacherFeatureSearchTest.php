<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Teacher\Pages\Dashboard;
use App\Filament\Teacher\Pages\UserGuide;
use App\Filament\Teacher\Resources\Exams\ExamResource;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\FeatureSearchMiss;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\FeatureSearch\TeacherFeatureKeywords;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('teacher'));
});

function teacherFeatureSearchTeacher(): User
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);

    TeacherProfile::create([
        'user_id' => $user->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    return $user->fresh();
}

function teacherFeatureSearchStudent(Classes $class, string $name): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'name' => $name])->id,
        'roll_no' => 7,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

/**
 * @return list<array<string, mixed>>
 */
function teacherFeatureSearchResults(string $query): array
{
    return test()->getJson(route('filament.teacher.feature-search', ['q' => $query]))
        ->assertOk()
        ->json('results');
}

it('gives every teacher sidebar menu its other names', function () {
    $panel = Filament::getPanel('teacher');
    $keywords = TeacherFeatureKeywords::menus();

    $missing = collect([...$panel->getResources(), ...$panel->getPages()])
        ->filter(fn (string $class): bool => $class::shouldRegisterNavigation())
        ->reject(fn (string $class): bool => isset($keywords[$class]))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('shows the search button in the teacher topbar with the teacher panel routes', function () {
    $this->actingAs(teacherFeatureSearchTeacher());

    $this->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('fs-trigger', false)
        ->assertSee('fs-spinner', false)
        ->assertSee("url: 'http:\\/\\/", false)
        ->assertSee('teacher\\/feature-search', false)
        ->assertDontSee('admin\\/feature-search', false);
});

it('finds teacher menus with teacher panel links', function () {
    $this->actingAs(teacherFeatureSearchTeacher());

    $results = collect(teacherFeatureSearchResults('বেতন'));

    expect($results->first())
        ->title->toBe('My Salary')
        ->url->toStartWith(url('teacher/'));

    expect($results->pluck('url')->filter(fn (?string $url): bool => str_contains((string) $url, '/admin/')))->toBeEmpty();
});

it('answers "exam mark" with the marks entry steps from the teacher guide', function () {
    $this->actingAs(teacherFeatureSearchTeacher());

    $first = teacherFeatureSearchResults('exam mark')[0];

    expect($first)
        ->kind->toBe('how-to')
        ->url->toBe(ExamResource::getUrl())
        ->guideUrl->toStartWith(UserGuide::getUrl())
        ->guideUrl->toContain('file=panels%2Fteacher-panel');
});

it('needs a signed-in user for the teacher search', function () {
    $this->getJson(route('filament.teacher.feature-search', ['q' => 'exam']))->assertUnauthorized();
});

it('shows the teacher guide in the teacher panel but not the admin feature files', function () {
    $this->actingAs(teacherFeatureSearchTeacher());

    $this->get(UserGuide::getUrl())
        ->assertOk()
        ->assertSee('id="খ৫', false);

    $this->get(UserGuide::urlFor('panels/teacher-panel', null, UserGuide::getUrl()))->assertOk();
    $this->get(UserGuide::getUrl(['file' => 'features/01-academic-structure']))->assertNotFound();
});

it('finds only the class teacher\'s own students', function () {
    $teacher = teacherFeatureSearchTeacher();
    $this->actingAs($teacher);

    $ownClass = Classes::create(['name' => 'Class Nine', 'order' => 9, 'is_active' => true, 'class_teacher_id' => $teacher->teacherProfile->id]);
    $otherClass = Classes::create(['name' => 'Class Ten', 'order' => 10, 'is_active' => true]);
    $own = teacherFeatureSearchStudent($ownClass, 'Rahim Uddin');
    teacherFeatureSearchStudent($otherClass, 'Rahim Mia');

    $students = collect(teacherFeatureSearchResults('Rahim'))->where('kind', 'student')->values();

    expect($students)->toHaveCount(1)
        ->and($students[0]['title'])->toBe('Rahim Uddin')
        ->and($students[0]['url'])->toBe(StudentProfileResource::getUrl('view', ['record' => $own]));
});

it('finds no students for a teacher who is not a class teacher', function () {
    $this->actingAs(teacherFeatureSearchTeacher());

    $class = Classes::create(['name' => 'Class Nine', 'order' => 9, 'is_active' => true]);
    teacherFeatureSearchStudent($class, 'Rahim Uddin');

    expect(collect(teacherFeatureSearchResults('Rahim'))->pluck('kind'))->not->toContain('student');
});

it('remembers a teacher search that found nothing apart from the admin one', function () {
    $teacher = teacherFeatureSearchTeacher();
    $this->actingAs($teacher);

    FeatureSearchMiss::factory()->create(['panel' => 'admin', 'query' => 'bus route', 'times' => 4]);

    $this->postJson(route('filament.teacher.feature-search.misses'), ['q' => 'Bus Route'])->assertNoContent();

    expect(FeatureSearchMiss::where('panel', 'teacher')->sole())
        ->query->toBe('bus route')
        ->times->toBe(1)
        ->last_user_id->toBe($teacher->id)
        ->and(FeatureSearchMiss::where('panel', 'admin')->sole()->times)->toBe(4);
});
