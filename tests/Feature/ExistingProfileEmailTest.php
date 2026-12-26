<?php

use App\Actions\CreateStaffProfileAction;
use App\Actions\CreateTeacherProfileAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\UserType;
use App\Filament\Resources\StaffProfiles\Pages\CreateStaffProfile;
use App\Filament\Resources\StaffProfiles\StaffProfileResource;
use App\Filament\Resources\TeacherProfiles\Pages\CreateTeacherProfile;
use App\Filament\Resources\TeacherProfiles\TeacherProfileResource;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('teacher');
    Role::findOrCreate('staff');
});

dataset('profile forms', [
    'teacher' => [TeacherProfile::class, CreateTeacherProfile::class, TeacherProfileResource::class, CreateTeacherProfileAction::class, UserType::Teacher],
    'staff' => [StaffProfile::class, CreateStaffProfile::class, StaffProfileResource::class, CreateStaffProfileAction::class, UserType::Staff],
]);

/**
 * @param  class-string<TeacherProfile|StaffProfile>  $model
 */
function makeProfileWithEmail(string $model, UserType $type): TeacherProfile|StaffProfile
{
    $user = User::factory()->create(['user_type' => $type, 'name' => 'Old <b>Name</b>', 'email' => 'old@example.com', 'phone' => '01700000000']);

    return $model::factory()->create(['user_id' => $user->id, 'designation' => 'Senior']);
}

/**
 * @return array<string, mixed>
 */
function existingEmailFormData(): array
{
    return [
        'email' => 'old@example.com',
        'name' => 'Changed Name',
        'password' => 'secret123',
        'status' => EmploymentStatus::Active->value,
        'gender' => Gender::Male->value,
        'nationality' => 'Bangladeshi',
        'present_address' => 'Dhaka',
        'same_address' => true,
    ];
}

it('refuses to create a profile for an email that has one and links to its edit page', function (string $model, string $page, string $resource, string $action, UserType $type) {
    $profile = makeProfileWithEmail($model, $type);
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin])));

    Livewire::test($page)
        ->fillForm(existingEmailFormData())
        ->assertSee('Edit পেজ খুলুন')
        ->assertSeeHtml($resource::getUrl('edit', ['record' => $profile]))
        ->assertDontSeeHtml('Old <b>Name</b>')
        ->call('create')
        ->assertHasFormErrors(['email']);

    expect($model::count())->toBe(1)
        ->and($profile->refresh()->designation)->toBe('Senior')
        ->and($profile->user->name)->toBe('Old <b>Name</b>')
        ->and($profile->user->phone)->toBe('01700000000');
})->with('profile forms');

it('refuses the email of a deleted profile and asks to restore it', function (string $model, string $page, string $resource, string $action, UserType $type) {
    $profile = makeProfileWithEmail($model, $type);
    $profile->delete();
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin])));

    Livewire::test($page)
        ->fillForm(existingEmailFormData())
        ->assertSee('Restore করুন')
        ->call('create')
        ->assertHasFormErrors(['email']);

    expect($model::withTrashed()->count())->toBe(1);

    $this->get($resource::getUrl('edit', ['record' => $profile]))->assertSuccessful()->assertSee('Restore');
})->with('profile forms');

it('hides the edit link from someone who may only create profiles', function (string $model, string $page, string $resource, string $action, UserType $type) {
    makeProfileWithEmail($model, $type);
    $table = (new $model)->getTable();
    $admin = User::factory()->create(['user_type' => UserType::Admin]);
    $admin->givePermissionTo([Permission::findOrCreate("view_{$table}"), Permission::findOrCreate("create_{$table}")]);
    Permission::findOrCreate("edit_{$table}");
    $this->actingAs($admin);

    Livewire::test($page)
        ->fillForm(existingEmailFormData())
        ->assertSee('Edit পেজে যান')
        ->assertDontSee('Edit পেজ খুলুন');
})->with('profile forms');

it('never makes a second profile from the action itself', function (string $model, string $page, string $resource, string $action, UserType $type) {
    makeProfileWithEmail($model, $type);

    expect(fn () => app($action)->handle(existingEmailFormData()))->toThrow(LogicException::class)
        ->and($model::count())->toBe(1);
})->with('profile forms');
