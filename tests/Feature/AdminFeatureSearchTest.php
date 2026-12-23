<?php

use App\Actions\SearchAdminFeaturesAction;
use App\Enums\FeatureSearchEntryKind;
use App\Enums\PermissionRegistry;
use App\Enums\Permissions\FeePermission;
use App\Enums\UserType;
use App\Filament\Admin\Pages\Dashboard;
use App\Models\Permission;
use App\Models\User;
use App\Support\FeatureSearch\AdminFeatureKeywords;
use App\Support\FeatureSearch\AdminFeaturePlaces;
use App\Support\FeatureSearch\FeatureSearchEntry;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    $results = app(SearchAdminFeaturesAction::class)->handle('exam mark', [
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
        ->breadcrumb->toBe('Institute Settings › Institute Settings › Marksheet Columns & Page')
        ->url->toContain('/admin/institute-settings?fs-target=Marksheet+Columns+%26+Page');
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
