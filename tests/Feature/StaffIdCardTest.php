<?php

use App\Actions\BuildStaffIdCardsPdfAction;
use App\Enums\EmploymentStatus;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\StaffIdCardField;
use App\Enums\StudentIdCardTemplate;
use App\Enums\UserType;
use App\Filament\Admin\Pages\Auth\EditProfile;
use App\Filament\Pages\MyIdCard;
use App\Filament\Pages\StaffIdCardPhoto;
use App\Filament\Pages\StaffIdCards;
use App\Models\StaffProfile;
use App\Models\User;
use App\Support\StaffIdCardLayout;
use App\Support\TeacherIdCardLayout;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $userAttributes
 */
function makeIdCardTestStaff(array $attributes = [], array $userAttributes = []): StaffProfile
{
    $user = User::factory()->create([
        'user_type' => UserType::Staff,
        'is_active' => true,
        ...$userAttributes,
    ]);

    return StaffProfile::factory()->create(['user_id' => $user->id, ...$attributes]);
}

function makeStaffCardTestAdmin(): User
{
    return grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
}

it('builds a pdf for every active staff member', function () {
    makeIdCardTestStaff(['designation' => 'Office Assistant', 'joining_date' => '2020-01-01']);
    makeIdCardTestStaff(['status' => EmploymentStatus::Terminated]);

    expect(app(BuildStaffIdCardsPdfAction::class)->handle())->toStartWith('%PDF');
});

it('refuses to build a pdf when there is no active staff member', function () {
    makeIdCardTestStaff(['status' => EmploymentStatus::Resigned]);

    expect(fn () => app(BuildStaffIdCardsPdfAction::class)->handle())
        ->toThrow(NotFoundHttpException::class);
});

it('prints the staff card sheet with the staff role, details and qr', function () {
    $staff = makeIdCardTestStaff(['designation' => 'Accountant', 'joining_date' => '2018-03-01'], ['name' => 'Nasir Ahmed', 'phone' => '01811000000']);

    $html = view('documents.employee-id-card-sheet', [
        'role' => 'STAFF',
        'school' => ['name' => 'Test School', 'address' => '', 'logo' => null, 'signature' => null],
        'frontBackground' => 'front.svg',
        'backBackground' => 'back.svg',
        'cardWidth' => 54.0,
        'cardHeight' => 85.6,
        'frontFields' => StaffIdCardLayout::frontFields(),
        'backFields' => StaffIdCardLayout::backFields(),
        'issueDate' => StaffIdCardLayout::issueDate(),
        'cards' => collect([['person' => $staff->load(['user', 'addresses']), 'photo' => 'photo.png', 'x' => 0, 'y' => 0]]),
    ])->render();

    expect($html)
        ->toContain('Nasir Ahmed')
        ->toContain('STAFF ID CARD')
        ->toContain('Accountant')
        ->toContain('01811000000')
        ->toContain('SINCE')
        ->toContain($staff->idCardNumber())
        ->toContain('type="QR"');
});

it('gives staff an id number that cannot clash with a student or teacher id', function () {
    $staff = makeIdCardTestStaff();

    expect($staff->idCardNumber())->toStartWith('S')
        ->and(StaffIdCardField::IdNo->valueFor($staff))->toBe($staff->idCardNumber());
});

it('lets admins download every staff card and view a single one', function () {
    $staff = makeIdCardTestStaff();
    $admin = makeStaffCardTestAdmin();

    $this->actingAs($admin)->get(route('staff-id-cards.download'))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', 'attachment; filename="staff-id-cards.pdf"');

    $this->actingAs($admin)->get(route('staff-id-cards.view'))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', 'inline; filename="staff-id-cards.pdf"');

    $this->actingAs($admin)->get(route('staff-id-cards.staff.view', ['staff' => $staff->id]))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', "inline; filename=\"staff-id-card-{$staff->id}.pdf\"");
});

it('keeps staff cards away from people outside the admin panel', function () {
    $staff = makeIdCardTestStaff();
    $teacher = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);

    $this->actingAs($teacher)->get(route('staff-id-cards.staff.view', ['staff' => $staff->id]))
        ->assertForbidden();

    $this->actingAs($teacher)->get(route('staff-id-cards.download'))
        ->assertForbidden();
});

it('keeps the staff card design separate from the teacher card design', function () {
    expect(StaffIdCardLayout::template())->toBe(StudentIdCardTemplate::Emerald);

    $this->actingAs(makeStaffCardTestAdmin());

    Livewire::test(StaffIdCards::class)
        ->call('selectTemplate', StudentIdCardTemplate::Sunset->value)
        ->call('submitDesign')
        ->assertNotified();

    expect(StaffIdCardLayout::template())->toBe(StudentIdCardTemplate::Sunset)
        ->and(TeacherIdCardLayout::template())->toBe(StudentIdCardTemplate::Midnight);
});

it('renders the staff id card page with each staff member and a link to their card', function () {
    $staff = makeIdCardTestStaff([], ['name' => 'Rafiq Mia']);
    StaffIdCardLayout::submitDesign(StudentIdCardTemplate::Emerald, null);

    $this->actingAs(makeStaffCardTestAdmin())->get(StaffIdCards::getUrl())
        ->assertSuccessful()
        ->assertSee('Rafiq Mia')
        ->assertSee('Staff Name')
        ->assertSee(route('staff-id-cards.staff.view', ['staff' => $staff->id]), false);
});

it('saves the staff card fields, issue date and qr setting from the card fields modal', function () {
    $this->actingAs(makeStaffCardTestAdmin());

    Livewire::test(StaffIdCards::class)
        ->mountAction('configureCardFields')
        ->set('mountedActions.0.data.front_fields', ['designation', 'id_no'])
        ->set('mountedActions.0.data.front_order', ['a' => ['field' => 'designation'], 'b' => ['field' => 'id_no']])
        ->set('mountedActions.0.data.back_fields', ['phone'])
        ->set('mountedActions.0.data.back_order', ['c' => ['field' => 'phone']])
        ->set('mountedActions.0.data.issue_date', '2026-01-01')
        ->set('mountedActions.0.data.show_qr_code', false)
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(StaffIdCardLayout::frontFields())->toBe([StaffIdCardField::Designation, StaffIdCardField::IdNo])
        ->and(StaffIdCardLayout::backFields())->toBe([StaffIdCardField::Phone])
        ->and(StaffIdCardLayout::issueDate()->toDateString())->toBe('2026-01-01')
        ->and(StaffIdCardLayout::showsQrCode())->toBeFalse();
});

it('shows the staff member a preview of their card and saves the photo position', function () {
    Storage::fake('public');

    $avatar = UploadedFile::fake()->image('staff.jpg', 300, 450)->store('staff', 'public');
    $staff = makeIdCardTestStaff(['designation' => 'Office Assistant'], ['name' => 'Rahima Khatun', 'avatar' => $avatar]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($staff->user);

    Livewire::test(MyIdCard::class)
        ->assertSuccessful()
        ->assertSee('Rahima Khatun')
        ->assertSee('Office Assistant')
        ->assertSee('STAFF ID CARD')
        ->assertSee(route('staff-id-cards.staff.view', ['staff' => $staff->id]), false)
        ->call('savePhotoPosition', 20, 80, 1.5)
        ->assertNotified();

    expect($staff->refresh()->id_card_photo_position)->toBe(['x' => 20, 'y' => 80, 'zoom' => 1.5])
        ->and(app(BuildStaffIdCardsPdfAction::class)->handle($staff))->toStartWith('%PDF');

    Livewire::test(MyIdCard::class)->call('resetPhotoPosition');

    expect($staff->refresh()->id_card_photo_position)->toBeNull();
});

it('lets an admin set a staff member\'s photo position, which the staff member can still change later', function () {
    Storage::fake('public');

    $avatar = UploadedFile::fake()->image('staff.jpg', 300, 450)->store('staff', 'public');
    $staff = makeIdCardTestStaff(['designation' => 'Office Assistant'], ['name' => 'Rahima Khatun', 'avatar' => $avatar]);

    Filament::setCurrentPanel('admin');
    $this->actingAs(makeStaffCardTestAdmin());

    StaffIdCardLayout::submitDesign(StudentIdCardTemplate::Midnight, null);

    Livewire::test(StaffIdCards::class)
        ->assertSee(StaffIdCardPhoto::getUrlForProfile($staff), false);

    Livewire::withQueryParams(['profile' => $staff->id])
        ->test(StaffIdCardPhoto::class)
        ->assertSuccessful()
        ->assertSee('ID Card Photo - Rahima Khatun')
        ->assertSee('STAFF ID CARD')
        ->assertSee(route('staff-id-cards.staff.view', ['staff' => $staff->id]), false)
        ->call('savePhotoPosition', 10, 60, 2)
        ->assertNotified('ছবির পজিশন সেভ হয়েছে।');

    expect($staff->refresh()->id_card_photo_position)->toBe(['x' => 10, 'y' => 60, 'zoom' => 2]);

    $this->actingAs($staff->user);

    Livewire::test(MyIdCard::class)->call('savePhotoPosition', 30, 40, 1.2);

    expect($staff->refresh()->id_card_photo_position)->toBe(['x' => 30, 'y' => 40, 'zoom' => 1.2]);
});

it('keeps the staff id card photo page from users who cannot edit staff profiles', function () {
    Permission::firstOrCreate(['name' => ProfilePermission::VIEW_STAFF_PROFILES->value, 'guard_name' => 'web']);
    $viewer = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $viewer->givePermissionTo(ProfilePermission::VIEW_STAFF_PROFILES->value);

    Filament::setCurrentPanel('admin');
    $this->actingAs($viewer);

    expect(StaffIdCardPhoto::canAccess())->toBeFalse();
});

it('hides the my id card page from admin panel users without a staff profile', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(makeStaffCardTestAdmin());

    expect(MyIdCard::canAccess())->toBeFalse();
});

it('lets a staff member open only their own card pdf', function () {
    $staff = makeIdCardTestStaff();
    $otherStaff = makeIdCardTestStaff();

    $this->actingAs($staff->user)->get(route('staff-id-cards.staff.view', ['staff' => $staff->id]))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', "inline; filename=\"staff-id-card-{$staff->id}.pdf\"");

    $this->actingAs($staff->user)->get(route('staff-id-cards.staff.view', ['staff' => $otherStaff->id]))
        ->assertForbidden();
});

it('resets the saved photo position when the staff member changes their profile photo', function () {
    Storage::fake('public');

    $staff = makeIdCardTestStaff(['id_card_photo_position' => ['x' => 10, 'y' => 10, 'zoom' => 2]]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($staff->user);

    // Saving without touching the photo keeps the position.
    Livewire::test(EditProfile::class)
        ->fillForm(['name' => 'Updated Name'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->refresh()->id_card_photo_position)->not->toBeNull();

    Livewire::test(EditProfile::class)
        ->fillForm(['avatar' => UploadedFile::fake()->image('new.jpg', 300, 300)])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->refresh()->id_card_photo_position)->toBeNull();
});
