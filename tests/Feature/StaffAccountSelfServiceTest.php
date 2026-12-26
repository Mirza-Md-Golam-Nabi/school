<?php

use App\Actions\ResetStaffPasswordAction;
use App\Enums\AddressType;
use App\Enums\BloodGroup;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\UserType;
use App\Filament\Admin\Pages\Auth\EditProfile;
use App\Filament\Admin\Pages\Auth\RequestPasswordReset;
use App\Filament\Resources\StaffProfiles\Pages\CreateStaffProfile;
use App\Filament\Resources\StaffProfiles\Pages\EditStaffProfile;
use App\Models\SchoolAccount;
use App\Models\StaffProfile;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('staff');
    Permission::findOrCreate('view_staff_profiles');
    Permission::findOrCreate('edit_staff_profiles');
});

function makeStaffUser(array $attributes = []): User
{
    $user = User::factory()->create([
        'user_type' => UserType::Staff,
        'is_active' => true,
        'email_verified_at' => null,
        ...$attributes,
    ]);
    $user->assignRole('staff');

    return $user;
}

it('creates a staff account that needs no email verification', function () {
    Notification::fake();
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    Livewire::test(CreateStaffProfile::class)
        ->fillForm([
            'email' => 'new.staff@example.com',
            'name' => 'New Staff',
            'password' => 'secret123',
            'status' => EmploymentStatus::Active->value,
            'gender' => Gender::Male->value,
            'nationality' => 'Bangladeshi',
            'present_address' => 'Dhaka',
            'same_address' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'new.staff@example.com')->sole();

    expect($user->email_verified_at)->not->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue();

    Notification::assertNothingSent();
});

it('lets an unverified staff member open the admin panel', function () {
    $user = makeStaffUser();
    StaffProfile::factory()->create(['user_id' => $user->id]);

    expect($user->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user)
        ->get(Filament::getPanel('admin')->getProfileUrl())
        ->assertOk();
});

it('still requires email verification for a teacher', function () {
    $teacher = User::factory()->create(['user_type' => UserType::Teacher, 'email_verified_at' => null]);

    expect($teacher->hasVerifiedEmail())->toBeFalse();
});

it('lets an admin reset a staff password to the default', function () {
    $staff = makeStaffUser(['password' => 'old-secret']);
    $profile = StaffProfile::factory()->create(['user_id' => $staff->id]);
    $profile->addresses()->create(['type' => AddressType::Present, 'address' => 'Dhaka', 'is_same' => true]);

    $admin = User::factory()->create(['user_type' => UserType::Admin]);
    $admin->givePermissionTo(['view_staff_profiles', 'edit_staff_profiles']);
    $this->actingAs($admin);

    Livewire::test(EditStaffProfile::class, ['record' => $profile->getRouteKey()])
        ->assertActionVisible('resetPassword')
        ->callAction('resetPassword')
        ->assertNotified();

    expect(Hash::check(ResetStaffPasswordAction::DEFAULT_PASSWORD, $staff->refresh()->password))->toBeTrue();
});

it('hides the staff password reset from another staff member', function () {
    $profile = StaffProfile::factory()->create(['user_id' => makeStaffUser()->id]);
    $profile->addresses()->create(['type' => AddressType::Present, 'address' => 'Dhaka', 'is_same' => true]);

    $this->actingAs(makeStaffUser()->givePermissionTo(['view_staff_profiles', 'edit_staff_profiles']));

    Livewire::test(EditStaffProfile::class, ['record' => $profile->getRouteKey()])
        ->assertActionHidden('resetPassword');
});

it('lets a staff member update their full profile but not their email', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $user = makeStaffUser(['email' => 'staff@school.com']);
    $staff = StaffProfile::factory()->create([
        'user_id' => $user->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
        'default_school_account_id' => $account->id,
    ]);
    $staff->addresses()->create(['type' => AddressType::Present, 'address' => 'Old Address', 'is_same' => true]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->assertSchemaStateSet(['email' => 'staff@school.com', 'present_address' => 'Old Address', 'same_address' => true])
        ->assertFormFieldDisabled('email')
        ->fillForm([
            'email' => 'hacked@school.com',
            'name' => 'New Name',
            'phone' => '01712345678',
            'designation' => 'Office Assistant',
            'joining_date' => '2020-01-01',
            'gender' => Gender::Female->value,
            'date_of_birth' => '1990-05-12',
            'blood_group' => BloodGroup::OPlus->value,
            'nationality' => 'Bangladeshi',
            'present_address' => 'Mirpur, Dhaka',
            'same_address' => false,
            'permanent_address' => 'Cumilla',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();
    $staff->refresh();

    expect($user->email)->toBe('staff@school.com')
        ->and($user->name)->toBe('New Name')
        ->and($user->phone)->toBe('01712345678')
        ->and($staff->designation)->toBe('Office Assistant')
        ->and($staff->joining_date->toDateString())->toBe('2020-01-01')
        ->and($staff->gender)->toBe(Gender::Female)
        ->and($staff->date_of_birth->toDateString())->toBe('1990-05-12')
        ->and($staff->blood_group)->toBe(BloodGroup::OPlus)
        ->and($staff->status)->toBe(EmploymentStatus::Active)
        ->and($staff->default_school_account_id)->toBe($account->id)
        ->and($staff->addresses()->where('type', AddressType::Present)->value('address'))->toBe('Mirpur, Dhaka')
        ->and($staff->addresses()->where('type', AddressType::Permanent)->value('address'))->toBe('Cumilla');
});

it('keeps the simple profile form for an admin', function () {
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'email' => 'admin@school.com']);

    Filament::setCurrentPanel('admin');
    $this->actingAs($admin);

    Livewire::test(EditProfile::class)
        ->assertFormFieldEnabled('email')
        ->assertFormFieldDoesNotExist('designation');
});

it('lets an admin and a staff member upload their own signature', function (UserType $userType) {
    Storage::fake('public');

    $user = $userType === UserType::Staff
        ? makeStaffUser()
        : User::factory()->create(['user_type' => UserType::Admin]);

    if ($userType === UserType::Staff) {
        StaffProfile::factory()->create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);
    }

    Filament::setCurrentPanel('admin');
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm(['signature' => UploadedFile::fake()->image('signature.png', 300, 100)])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();

    expect($user->signature)->toStartWith('signatures/')
        ->and($user->documentSignaturePath())->toBe($user->signature);
    Storage::disk('public')->assertExists($user->signature);
})->with([UserType::Admin, UserType::Staff]);

it('sends no forgot-password link to a staff member', function () {
    Notification::fake();
    $staff = makeStaffUser(['email' => 'staff@school.com']);

    Filament::setCurrentPanel('admin');

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'staff@school.com'])
        ->call('request')
        ->assertNotified('Staff-দের password এখান থেকে reset করা যায় না');

    Notification::assertNothingSentTo($staff);
});

it('still sends a forgot-password link to an admin', function () {
    Notification::fake();
    $admin = User::factory()->create(['user_type' => UserType::Admin, 'email' => 'admin@school.com']);

    Filament::setCurrentPanel('admin');

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'admin@school.com'])
        ->call('request');

    Notification::assertSentTo($admin, ResetPassword::class);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function staffFormData(array $overrides = []): array
{
    return [
        'email' => 'new.staff@example.com',
        'name' => 'New Staff',
        'password' => 'secret123',
        'status' => EmploymentStatus::Active->value,
        'gender' => Gender::Male->value,
        'nationality' => 'Bangladeshi',
        'present_address' => 'Dhaka',
        'same_address' => true,
        ...$overrides,
    ];
}

it('lets an admin give a new staff member a phone, photo, signature and salary account', function () {
    Storage::fake('public');
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    Livewire::test(CreateStaffProfile::class)
        ->fillForm(staffFormData([
            'phone' => '01712345678',
            'avatar' => UploadedFile::fake()->image('photo.jpg', 300, 300),
            'signature' => UploadedFile::fake()->image('signature.png', 300, 100),
            'default_school_account_id' => $account->id,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'new.staff@example.com')->sole();

    expect($user->phone)->toBe('01712345678')
        ->and($user->avatar)->toStartWith('staff/')
        ->and($user->signature)->toStartWith('signatures/')
        ->and($user->staffProfile->default_school_account_id)->toBe($account->id);
    Storage::disk('public')->assertExists([$user->avatar, $user->signature]);
});

it('lets an admin change or clear a staff member\'s phone, photo and signature', function () {
    Storage::fake('public');
    $oldPhoto = UploadedFile::fake()->image('old.jpg')->store('staff', 'public');
    $oldSignature = UploadedFile::fake()->image('old.png')->store('signatures', 'public');
    $user = makeStaffUser(['phone' => '01700000000', 'avatar' => $oldPhoto, 'signature' => $oldSignature]);
    $position = ['x' => 10, 'y' => 20, 'zoom' => 2];
    $profile = StaffProfile::factory()->create(['user_id' => $user->id, 'id_card_photo_position' => $position]);
    $profile->addresses()->create(['type' => AddressType::Present, 'address' => 'Dhaka', 'is_same' => true]);

    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    // Another detail changes: the untouched photo, its position and the signature stay.
    Livewire::test(EditStaffProfile::class, ['record' => $profile->getRouteKey()])
        ->assertSchemaStateSet(['phone' => '01700000000'])
        ->fillForm(['phone' => '01811111111'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh())
        ->phone->toBe('01811111111')
        ->avatar->toBe($oldPhoto)
        ->signature->toBe($oldSignature)
        ->and($profile->refresh()->id_card_photo_position)->toBe($position);

    Livewire::test(EditStaffProfile::class, ['record' => $profile->getRouteKey()])
        ->fillForm(['phone' => ''])
        ->set('data.signature', [])
        ->set('data.avatar', [])
        ->fillForm(['avatar' => UploadedFile::fake()->image('new.jpg', 300, 300)])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh())
        ->phone->toBeNull()
        ->signature->toBeNull()
        ->avatar->toStartWith('staff/')
        ->avatar->not->toBe($oldPhoto)
        ->and($profile->refresh()->id_card_photo_position)->toBeNull();
});

it('keeps the phone and photo of an existing account when they are left blank on the create form', function (bool $hasProfile) {
    Storage::fake('public');
    $photo = UploadedFile::fake()->image('old.jpg')->store('staff', 'public');
    $user = makeStaffUser(['email' => 'new.staff@example.com', 'phone' => '01700000000', 'avatar' => $photo]);

    if ($hasProfile) {
        StaffProfile::factory()->create(['user_id' => $user->id]);
    }

    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    Livewire::test(CreateStaffProfile::class)
        ->fillForm(staffFormData(['password' => null, 'user_found' => true]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect($user->refresh())
        ->phone->toBe('01700000000')
        ->avatar->toBe($photo);
})->with(['with a staff profile' => true, 'without a staff profile' => false]);
