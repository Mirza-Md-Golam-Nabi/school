<?php

use App\Enums\Gender;
use App\Enums\Permissions\CommunicationPermission;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\NotificationStatus;
use App\Models\Classes;
use App\Models\Permission;
use App\Models\StudentProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function notificationStatusStudent(Classes $class, StudentStatus $status = StudentStatus::Active): User
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    StudentProfile::create([
        'user_id' => $user->id,
        'current_class_id' => $class->id,
        'roll_no' => $user->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => $status,
    ]);

    return $user;
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->classOne = Classes::create(['name' => 'Class One', 'order' => 1]);
    $this->classTwo = Classes::create(['name' => 'Class Two', 'order' => 2]);
    $this->studentOff = notificationStatusStudent($this->classOne);
    $this->studentOn = notificationStatusStudent($this->classTwo);
    $this->studentOn->updatePushSubscription('https://push.example.com/one', 'key', 'token');
    $this->studentOn->updatePushSubscription('https://push.example.com/two', 'key', 'token');
    $this->teacherOff = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $this->admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
});

it('lists the teachers and students whose notifications are off first', function () {
    $this->actingAs($this->admin);

    Livewire::test(NotificationStatus::class)
        ->assertCanSeeTableRecords([$this->studentOff, $this->teacherOff])
        ->assertCanNotSeeTableRecords([$this->studentOn, $this->admin])
        ->assertSee('Teachers: 0 of 1 on')
        ->assertSee('Students: 1 of 2 on')
        ->filterTable('notifications', true)
        ->assertCanSeeTableRecords([$this->studentOn])
        ->assertCanNotSeeTableRecords([$this->studentOff, $this->teacherOff])
        ->assertTableColumnStateSet('push_subscriptions_count', 2, $this->studentOn)
        ->assertTableColumnStateSet('notification_status', 'On', $this->studentOn);
});

it('filters by type and class', function () {
    $this->actingAs($this->admin);

    Livewire::test(NotificationStatus::class)
        ->filterTable('notifications', null)
        ->filterTable('user_type', UserType::Teacher->value)
        ->assertCanSeeTableRecords([$this->teacherOff])
        ->assertCanNotSeeTableRecords([$this->studentOff, $this->studentOn])
        ->removeTableFilter('user_type')
        ->filterTable('class_id', $this->classTwo->id)
        ->assertCanSeeTableRecords([$this->studentOn])
        ->assertCanNotSeeTableRecords([$this->studentOff, $this->teacherOff]);
});

it('leaves out people who are no longer at the school', function () {
    $left = notificationStatusStudent($this->classOne, StudentStatus::Transferred);
    $switchedOff = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => false]);
    $this->actingAs($this->admin);

    Livewire::test(NotificationStatus::class)
        ->filterTable('notifications', null)
        ->assertCanNotSeeTableRecords([$left, $switchedOff]);
});

it('opens for staff only when they may create notices', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);

    $this->actingAs($staff);
    expect(NotificationStatus::canAccess())->toBeFalse();

    Permission::firstOrCreate(['name' => CommunicationPermission::CREATE_NOTICES->value, 'guard_name' => 'web']);
    $staff->givePermissionTo(CommunicationPermission::CREATE_NOTICES->value);

    $this->actingAs($staff->fresh());
    expect(NotificationStatus::canAccess())->toBeTrue();
});
