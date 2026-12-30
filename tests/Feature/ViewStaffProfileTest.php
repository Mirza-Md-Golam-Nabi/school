<?php

use App\Enums\UserType;
use App\Filament\Resources\StaffProfiles\Pages\ListStaffProfiles;
use App\Filament\Resources\StaffProfiles\Pages\ViewStaffProfile;
use App\Filament\Resources\StaffProfiles\StaffProfileResource;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $this->staff = StaffProfile::factory()->create([
        'user_id' => User::factory()->create(['user_type' => UserType::Staff, 'name' => 'Rahima Khatun', 'phone' => '01711000222', 'email' => 'rahima@example.com', 'signature' => 'signatures/rahima.png']),
        'designation' => 'Accountant',
        'joining_date' => '2021-03-10',
    ]);
});

it('lists phone and email with copy buttons in place of designation and joining date', function () {
    $this->actingAs(grantSuperAdmin($this->admin));

    Livewire::test(ListStaffProfiles::class)
        ->assertTableColumnDoesNotExist('designation')
        ->assertTableColumnDoesNotExist('joining_date')
        ->assertSeeInOrder(['01711000222', 'Copy phone', 'rahima@example.com', 'Copy email'])
        ->assertSeeHtml("writeText('01711000222')")
        ->assertSeeHtml("writeText('rahima@example.com')");
});

it('finds a staff member by phone or email', function (string $search) {
    $this->actingAs(grantSuperAdmin($this->admin));
    $other = StaffProfile::factory()->create();

    Livewire::test(ListStaffProfiles::class)
        ->searchTable($search)
        ->assertCanSeeTableRecords([$this->staff])
        ->assertCanNotSeeTableRecords([$other]);
})->with(['01711000222', 'rahima@example.com']);

it('opens the view page when a row is clicked', function () {
    $this->actingAs(grantSuperAdmin($this->admin));

    $table = Livewire::test(ListStaffProfiles::class)->instance()->getTable();

    expect($table->getRecordUrl($this->staff))->toBe(StaffProfileResource::getUrl('view', ['record' => $this->staff]));
});

it('shows the whole profile with an edit button and no teacher-only parts', function () {
    Storage::fake('public')->put('signatures/rahima.png', 'x');

    $this->actingAs(grantSuperAdmin($this->admin))
        ->get(StaffProfileResource::getUrl('view', ['record' => $this->staff]))
        ->assertOk()
        ->assertSee(['View Rahima Khatun', 'Staff ID: '.$this->staff->idCardNumber(), 'Accountant', '10 Mar 2021', '01711000222', 'rahima@example.com', 'signatures/rahima.png'])
        ->assertSee(StaffProfileResource::getUrl('edit', ['record' => $this->staff]), false)
        ->assertDontSee('Classes & Subjects')
        ->assertDontSee('Qualification');
});

it('hides the edit button from someone who may only view staff', function () {
    Permission::findOrCreate('view_staff_profiles', 'web');
    $this->admin->givePermissionTo('view_staff_profiles');
    $this->actingAs($this->admin);

    Livewire::test(ViewStaffProfile::class, ['record' => $this->staff->id])
        ->assertOk()
        ->assertActionHidden('edit');
});
