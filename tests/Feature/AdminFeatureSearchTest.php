<?php

use App\Actions\SearchFeaturesAction;
use App\Enums\FeatureSearchEntryKind;
use App\Enums\Gender;
use App\Enums\PermissionRegistry;
use App\Enums\Permissions\FeePermission;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Pages\FeatureSearchMisses;
use App\Filament\Pages\UserGuide;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\FeatureSearchMiss;
use App\Models\Permission;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\FeatureSearch\AdminFeatureHowTos;
use App\Support\FeatureSearch\AdminFeatureKeywords;
use App\Support\FeatureSearch\AdminFeaturePlaces;
use App\Support\FeatureSearch\FeatureSearchEntry;
use App\Support\UserGuide\UserGuideSections;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach ((new PermissionRegistry)() as $permissionSet) {
        foreach ($permissionSet as $permission) {
            Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        }
    }

    foreach (['super-admin', 'staff'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
});

function featureSearchSuperAdmin(): User
{
    $user = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $user->assignRole('super-admin');

    return $user;
}

/**
 * @return list<string>
 */
function featureSearchTitles(string $query): array
{
    return collect(test()->getJson(route('filament.admin.feature-search', ['q' => $query]))
        ->assertOk()
        ->json('results'))
        ->pluck('title')
        ->all();
}

it('finds every ID card menu from Bangla words', function () {
    $this->actingAs(featureSearchSuperAdmin());

    expect(featureSearchTitles('আইডি কার্ড'))
        ->toContain('Student ID Card', 'Teacher ID Card', 'Staff ID Card');
});

it('finds a menu from English, a typo, a plural and a Bangla word ending', function (string $query, string $title) {
    $this->actingAs(featureSearchSuperAdmin());

    expect(featureSearchTitles($query)[0] ?? null)->toBe($title);
})->with([
    'english' => ['marksheet', 'Marksheets'],
    'typo' => ['atendance', 'Student Attendance'],
    'plural' => ['exams', 'Exams'],
    'bangla ending' => ['মার্কশিটের', 'Marksheets'],
    'banglish' => ['hajira', 'Student Attendance'],
    'admit' => ['প্রবেশপত্র', 'Admit Cards'],
]);

it('returns each result with where it is in the menu', function () {
    $this->actingAs(featureSearchSuperAdmin());

    $result = $this->getJson(route('filament.admin.feature-search', ['q' => 'student id card']))
        ->assertOk()
        ->json('results.0');

    expect($result)
        ->title->toBe('Student ID Card')
        ->kind->toBe('menu')
        ->breadcrumb->toBe('Document Management › Student ID Card')
        ->url->toEndWith('/admin/student-id-cards');
});

it('returns nothing for an empty search', function () {
    $this->actingAs(featureSearchSuperAdmin());

    expect(featureSearchTitles(''))->toBe([]);
});

it('only lists the menus the user may open', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->assignRole('staff');
    $this->actingAs($staff);

    expect(featureSearchTitles('fee'))->not->toContain('Fee Types', 'Fee Payments');

    $staff->givePermissionTo(FeePermission::VIEW_FEE_TYPES->value);

    expect(featureSearchTitles('fee'))->toContain('Fee Types');
});

it('needs a signed-in user', function () {
    $this->getJson(route('filament.admin.feature-search', ['q' => 'exam']))->assertUnauthorized();
});

it('gives every admin sidebar menu its other names', function () {
    $panel = Filament::getPanel('admin');
    $keywords = AdminFeatureKeywords::menus();

    $missing = collect([...$panel->getResources(), ...$panel->getPages()])
        ->filter(fn (string $class): bool => $class::shouldRegisterNavigation())
        ->reject(fn (string $class): bool => isset($keywords[$class]))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('ranks the entry matching more of the typed words first', function () {
    $entry = fn (string $title, array $keywords): FeatureSearchEntry => new FeatureSearchEntry(
        id: $title,
        kind: FeatureSearchEntryKind::Menu,
        title: $title,
        breadcrumb: $title,
        url: '/'.$title,
        keywords: $keywords,
    );

    $results = app(SearchFeaturesAction::class)->handle('exam mark', [
        $entry('Exams', ['পরীক্ষা']),
        $entry('Enter Marks', ['exam', 'মার্কস']),
        $entry('Notices', ['নোটিশ']),
    ]);

    expect(array_map(fn (FeatureSearchEntry $result): string => $result->title, $results))
        ->toBe(['Enter Marks', 'Exams']);
});

it('shows the search button in the admin topbar', function () {
    $this->actingAs(featureSearchSuperAdmin());

    $this->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('fs-trigger', false)
        ->assertSee('featureSearch(', false);
});

it('finds a section inside a page and links to it with the label to highlight', function () {
    $this->actingAs(featureSearchSuperAdmin());

    $result = collect($this->getJson(route('filament.admin.feature-search', ['q' => 'marksheet column']))
        ->assertOk()
        ->json('results'))
        ->firstWhere('kind', 'place');

    expect($result)
        ->title->toBe('মার্কশিটের কলামের নাম ও পৃষ্ঠার দিক')
        ->target->toBe('Marksheet Columns & Page')
        ->group->toBe('পেজের ভেতরে')
        ->breadcrumb->toBe('Institute Settings › Institute Settings › Marksheet Settings › Marksheet Columns & Page')
        ->url->toContain('/admin/institute-settings/marksheet?fs-target=Marksheet+Columns+%26+Page');
});

it('leaves out the places inside a page the user may not open', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->assignRole('staff');
    $this->actingAs($staff);

    $kinds = collect($this->getJson(route('filament.admin.feature-search', ['q' => 'generate invoice']))->json('results'))->pluck('kind');

    expect($kinds)->not->toContain('place');
});

it('shows every searchable place on its page under the same label', function (string $page, string $target) {
    $this->actingAs(featureSearchSuperAdmin());

    $url = is_subclass_of($page, Resource::class) ? $page::getUrl('index') : $page::getUrl();

    $this->get($url)->assertOk()->assertSee($target);
})->with(fn (): array => collect(AdminFeaturePlaces::all())
    ->mapWithKeys(fn (array $place): array => [class_basename($place['page']).' → '.$place['target'] => [$place['page'], $place['target']]])
    ->all());

it('answers "exam mark" with the marks entry steps from the user guide first', function (string $query) {
    $this->actingAs(featureSearchSuperAdmin());

    $result = $this->getJson(route('filament.admin.feature-search', ['q' => $query]))
        ->assertOk()
        ->json('results.0');

    expect($result)
        ->kind->toBe('how-to')
        ->group->toBe('কীভাবে করবেন')
        ->title->toBe('মার্কস এন্ট্রি')
        ->menuPath->toContain('Enter Marks')
        ->url->toBe(ExamResource::getUrl('index'))
        ->guideUrl->toBe(UserGuide::urlFor('features/01-academic-structure', '১১৪-মার্কস-এন্ট্রি'))
        ->and($result['steps'][0])->toStartWith('ধাপ ১:');
})->with([
    'english' => ['exam mark'],
    'bangla question' => ['মার্কস কিভাবে দিব'],
]);

it('finds a guide section through a synonym in the other language', function () {
    $this->actingAs(featureSearchSuperAdmin());

    expect(featureSearchTitles('hajira nibo kivabe')[0] ?? null)->toBe('শিক্ষার্থীর উপস্থিতি নেওয়া');
});

it('leaves out the guide sections about a menu the user may not open', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->assignRole('staff');
    $this->actingAs($staff);

    expect(featureSearchTitles('exam mark'))->not->toContain('মার্কস এন্ট্রি');
});

it('names only guide sections that exist for its extra words', function () {
    $sections = collect(UserGuideSections::all())->map(fn (array $section): string => $section['file'].'|'.$section['number']);

    expect(array_keys(AdminFeatureHowTos::extras()))->each(fn ($key) => $key->toBeIn($sections->all()));
});

it('reads a guide section with its menu line, steps and parent', function () {
    $sections = UserGuideSections::parse('features/99-test', <<<'MD'
    # ৯৯. Test Chapter - পরীক্ষা

    ## সূচিপত্র

    - [৯৯.১ Something](#৯৯১-something)

    ## ৯৯.১ Marks - নম্বর

    **মেনু:** Academic Structure → **Exams**

    **ধাপ ১:** **Exam** বেছে নিন।

    **ধাপ ২:** [Save](#x) চাপুন।

    ### Excel দিয়ে

    - Download Excel চাপুন
    - Upload করুন
    MD);

    expect($sections)->toHaveCount(2)
        ->and($sections[0])->toMatchArray([
            'anchor' => '৯৯১-marks---নম্বর',
            'number' => '৯৯.১',
            'title' => 'Marks - নম্বর',
            'chapter' => '৯৯. Test Chapter - পরীক্ষা',
            'menuPath' => 'Academic Structure → Exams',
            'steps' => ['ধাপ ১: Exam বেছে নিন।', 'ধাপ ২: Save চাপুন।'],
        ])
        ->and($sections[1])->toMatchArray([
            'title' => 'Excel দিয়ে',
            'parent' => '৯৯.১ Marks - নম্বর',
            'menuPath' => 'Academic Structure → Exams',
            'steps' => ['Download Excel চাপুন', 'Upload করুন'],
        ]);
});

it('shows a user-guide file in the panel with GitHub anchors and links to the other files', function () {
    $this->actingAs(featureSearchSuperAdmin());

    $this->get(UserGuide::urlFor('features/01-academic-structure'))
        ->assertOk()
        ->assertSee('id="১১৪-মার্কস-এন্ট্রি"', false)
        ->assertSee('user-guide?file=features%2F07-document-management', false);
});

it('refuses a user-guide file that is not in the guide', function () {
    $this->actingAs(featureSearchSuperAdmin());

    $this->get(UserGuide::getUrl(['file' => '../../.env']))->assertNotFound();
});

it('finds a student by name or Student ID and opens the profile', function () {
    $this->actingAs(featureSearchSuperAdmin());

    $class = Classes::create(['name' => 'Class Nine', 'order' => 9, 'is_active' => true]);
    $student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'name' => 'Rahim Uddin'])->id,
        'roll_no' => 7,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);

    $byName = collect($this->getJson(route('filament.admin.feature-search', ['q' => 'Rahim']))->json('results'))->firstWhere('kind', 'student');

    expect($byName)
        ->title->toBe('Rahim Uddin')
        ->group->toBe('শিক্ষার্থী')
        ->breadcrumb->toContain('Class Nine')->toContain('Roll 7')
        ->url->toBe(StudentProfileResource::getUrl('view', ['record' => $student]));

    $byId = $this->getJson(route('filament.admin.feature-search', ['q' => $student->fresh()->student_id_no]))->json('results.0');

    expect($byId['title'])->toBe('Rahim Uddin');
});

it('does not find students for a user who may not see them', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->assignRole('staff');
    $this->actingAs($staff);

    $class = Classes::create(['name' => 'Class Nine', 'order' => 9, 'is_active' => true]);
    StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'name' => 'Rahim Uddin'])->id,
        'roll_no' => 7,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);

    expect(collect($this->getJson(route('filament.admin.feature-search', ['q' => 'Rahim']))->json('results'))->pluck('kind'))
        ->not->toContain('student');
});

it('remembers a search that found nothing, once per text', function () {
    $admin = featureSearchSuperAdmin();
    $this->actingAs($admin);

    $this->postJson(route('filament.admin.feature-search.misses'), ['q' => '  Bus Route '])->assertNoContent();
    $this->postJson(route('filament.admin.feature-search.misses'), ['q' => 'bus   route'])->assertNoContent();

    expect(FeatureSearchMiss::sole())
        ->query->toBe('bus route')
        ->times->toBe(2)
        ->last_user_id->toBe($admin->id);
});

it('needs a signed-in user to remember a search that found nothing', function () {
    $this->postJson(route('filament.admin.feature-search.misses'), ['q' => 'bus'])->assertUnauthorized();
});

it('shows the searches that found nothing only to the super admin', function () {
    FeatureSearchMiss::factory()->create(['query' => 'bus route', 'times' => 3]);

    $this->actingAs(featureSearchSuperAdmin());
    Livewire::test(FeatureSearchMisses::class)->assertOk()->assertSee('bus route');

    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->assignRole('staff');
    $this->actingAs($staff);
    $this->get(FeatureSearchMisses::getUrl())->assertForbidden();
});
