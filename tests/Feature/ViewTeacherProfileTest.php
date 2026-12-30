<?php

use App\Enums\UserType;
use App\Filament\Resources\TeacherProfiles\Pages\ListTeacherProfiles;
use App\Filament\Resources\TeacherProfiles\Pages\ViewTeacherProfile;
use App\Filament\Resources\TeacherProfiles\TeacherProfileResource;
use App\Models\Classes;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Support\AcademicSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $this->teacher = TeacherProfile::factory()->create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'name' => 'Jasim Uddin', 'phone' => '01711000111', 'email' => 'jasim@example.com']),
        'designation' => 'Senior Teacher',
        'department' => 'Science',
        'joining_date' => '2020-01-15',
    ]);
});

it('lists phone and email with copy buttons in place of designation, department and joining date', function () {
    $this->actingAs(grantSuperAdmin($this->admin));

    Livewire::test(ListTeacherProfiles::class)
        ->assertTableColumnExists('user.phone')
        ->assertTableColumnExists('user.email')
        ->assertTableColumnDoesNotExist('designation')
        ->assertTableColumnDoesNotExist('department')
        ->assertTableColumnDoesNotExist('joining_date')
        ->assertSeeInOrder(['01711000111', 'Copy phone', 'jasim@example.com', 'Copy email'])
        ->assertSeeHtml("writeText('01711000111')")
        ->assertSeeHtml("writeText('jasim@example.com')");
});

it('finds a teacher by phone or email', function (string $search) {
    $this->actingAs(grantSuperAdmin($this->admin));
    $other = TeacherProfile::factory()->create();

    Livewire::test(ListTeacherProfiles::class)
        ->searchTable($search)
        ->assertCanSeeTableRecords([$this->teacher])
        ->assertCanNotSeeTableRecords([$other]);
})->with(['01711000111', 'jasim@example.com']);

it('shows no copy button when a teacher has no phone', function () {
    $this->actingAs(grantSuperAdmin($this->admin));
    $this->teacher->user->update(['phone' => null]);

    Livewire::test(ListTeacherProfiles::class)->assertDontSee('Copy phone')->assertSee('Copy email');
});

it('opens the view page when a row is clicked', function () {
    $this->actingAs(grantSuperAdmin($this->admin));

    $table = Livewire::test(ListTeacherProfiles::class)->instance()->getTable();

    expect($table->getRecordUrl($this->teacher))->toBe(TeacherProfileResource::getUrl('view', ['record' => $this->teacher]));
});

it('shows the whole profile with the current classes and an edit button', function () {
    $class = Classes::create(['name' => 'Class Eight', 'order' => 8]);
    $subject = Subject::create(['name' => 'Physics Special']);
    TeacherSubject::create(['teacher_id' => $this->teacher->id, 'subject_id' => $subject->id, 'class_id' => $class->id, 'session_year' => AcademicSession::currentYearFor()]);

    $this->actingAs(grantSuperAdmin($this->admin))
        ->get(TeacherProfileResource::getUrl('view', ['record' => $this->teacher]))
        ->assertOk()
        ->assertSee(['View Jasim Uddin', $this->teacher->idCardNumber(), 'Senior Teacher', 'Science', '15 Jan 2020', '01711000111', 'Copy phone', 'jasim@example.com', 'Copy email', 'Class Eight', 'Physics Special'])
        ->assertSee(TeacherProfileResource::getUrl('edit', ['record' => $this->teacher]), false);
});

it('hides the edit button from someone who may only view teachers', function () {
    Permission::findOrCreate('view_teacher_profiles', 'web');
    $this->admin->givePermissionTo('view_teacher_profiles');
    $this->actingAs($this->admin);

    Livewire::test(ViewTeacherProfile::class, ['record' => $this->teacher->id])
        ->assertOk()
        ->assertActionHidden('edit');
});
