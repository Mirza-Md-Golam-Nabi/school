<?php

use App\Actions\Attendance\SaveClassAttendanceAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\LateStudentsSummary;
use App\Filament\Pages\MarkStudentAttendance as AdminMarkStudentAttendance;
use App\Filament\Teacher\Pages\AttendanceReport;
use App\Filament\Teacher\Pages\LateArrivals;
use App\Filament\Teacher\Pages\LateStudents;
use App\Filament\Teacher\Pages\MarkStudentAttendance;
use App\Filament\Teacher\Pages\StudentAttendanceDetail;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Classes;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-09-28 12:00:00');
    AttendanceSetting::current()->update(['entry_time' => '08:00:00', 'late_threshold_minutes' => 15]);
    Permission::firstOrCreate(['name' => 'view_attendance', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'mark_attendance', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

    $this->classTeacher = lateTeacherUser();
    $this->ownClass = Classes::create(['name' => 'Class 5', 'order' => 5, 'is_active' => true, 'class_teacher_id' => $this->classTeacher->teacherProfile->id]);
    $this->otherClass = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true]);
    $this->often = lateTeacherStudent($this->ownClass, 1);
    $this->once = lateTeacherStudent($this->ownClass, 2);
    $this->stranger = lateTeacherStudent($this->otherClass, 1);

    $this->oftenRow = lateTeacherRow($this->often, '2026-09-20', '08:30:00');
    lateTeacherRow($this->often, '2026-09-21', '08:50:00');
    lateTeacherRow($this->often, '2026-08-10', '09:00:00');
    lateTeacherRow($this->often, '2026-09-22', '08:00:00', AttendanceStatus::Present);
    lateTeacherRow($this->once, '2026-09-21', '08:20:00');
    $this->strangerRow = lateTeacherRow($this->stranger, '2026-09-21', '08:20:00');
});

function lateTeacherUser(): User
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    TeacherProfile::factory()->create(['user_id' => $user->id]);

    return $user->fresh();
}

function lateTeacherStudent(Classes $class, int $roll): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'session_year' => 2026,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function lateTeacherRow(StudentProfile $student, string $date, string $entryTime, AttendanceStatus $status = AttendanceStatus::Late): Attendance
{
    return Attendance::create([
        'attendable_type' => $student->getMorphClass(),
        'attendable_id' => $student->id,
        'date' => $date,
        'class_id' => $student->current_class_id,
        'status' => $status,
        'source' => AttendanceSource::Device,
        'entry_time' => $entryTime,
    ]);
}

function actAsTeacherInPanel(User $user): void
{
    Filament::setCurrentPanel('teacher');
    test()->actingAs($user);
}

function lateReportUrl(Classes $class): string
{
    return route('attendance-report.class.download', ['class' => $class, 'year' => 2026, 'month' => 9]);
}

it('totals the late days of each student, most often late first', function () {
    Filament::setCurrentPanel('admin');
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Livewire::test(LateStudentsSummary::class)
        ->assertCanSeeTableRecords([$this->often, $this->once, $this->stranger])
        ->assertTableColumnStateSet('late_days', 2, $this->often)
        ->assertTableColumnFormattedStateSet('average_entry_minutes', '40 min', $this->often)
        ->assertTableColumnFormattedStateSet('last_late_date', '21 Sep 2026 (Mon)', $this->often)
        ->filterTable('class_id', $this->ownClass->id)
        ->assertCanSeeTableRecords([$this->often, $this->once], inOrder: true)
        ->assertCanNotSeeTableRecords([$this->stranger])
        ->filterTable('date_range', ['from' => '2026-08-01', 'until' => '2026-08-31'])
        ->assertCanSeeTableRecords([$this->often])
        ->assertCanNotSeeTableRecords([$this->once])
        ->assertTableColumnStateSet('late_days', 1, $this->often)
        ->sortTable('average_entry_minutes')
        ->searchTable($this->often->user->name)
        ->assertCanSeeTableRecords([$this->often]);
});

it('lists the dates and arrival times of one student', function () {
    actAsTeacherInPanel($this->classTeacher);

    Livewire::test(LateStudents::class)
        ->mountAction(TestAction::make('lateDates')->table($this->often))
        ->assertMountedActionModalSee(['20 Sep 2026 (Sun)', '08:30 AM', '30 min', '21 Sep 2026 (Mon)', '50 min'])
        ->assertMountedActionModalDontSee('10 Aug 2026');
});

it('shows a class teacher only their own class late arrivals, without any attendance permission', function () {
    actAsTeacherInPanel($this->classTeacher);

    test()->get(LateArrivals::getUrl())->assertOk();
    test()->get(LateStudents::getUrl())->assertOk();

    Livewire::test(LateArrivals::class)
        ->assertCanSeeTableRecords([$this->oftenRow])
        ->assertCanNotSeeTableRecords([$this->strangerRow]);

    Livewire::test(LateStudents::class)
        ->assertCanSeeTableRecords([$this->often, $this->once])
        ->assertCanNotSeeTableRecords([$this->stranger])
        ->set('tableFilters.class_id.value', $this->otherClass->id)
        ->assertCanNotSeeTableRecords([$this->stranger]);
});

it('keeps the late pages and the report away from a teacher who is not a class teacher', function () {
    $teacher = lateTeacherUser();
    $teacher->givePermissionTo('view_attendance');
    actAsTeacherInPanel($teacher);

    foreach ([LateArrivals::class, LateStudents::class, AttendanceReport::class] as $page) {
        expect($page::canAccess())->toBeFalse();
        test()->get($page::getUrl())->assertForbidden();
    }

    test()->get(lateReportUrl($this->ownClass))->assertForbidden();
});

it('lets a class teacher download the report of their own class only', function () {
    $this->classTeacher->givePermissionTo('view_attendance');
    actAsTeacherInPanel($this->classTeacher);

    test()->get(AttendanceReport::getUrl())->assertOk();
    test()->get(lateReportUrl($this->ownClass))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    test()->get(lateReportUrl($this->otherClass))->assertForbidden();

    Livewire::test(AttendanceReport::class)
        ->assertSchemaStateSet(['class_ids' => [$this->ownClass->id], 'month' => 9, 'session_year' => 2026])
        ->callAction('download')
        ->assertDispatched('download-attendance-reports', urls: [lateReportUrl($this->ownClass)])
        ->fillForm(['class_ids' => [$this->otherClass->id]])
        ->callAction('download')
        ->assertHasFormErrors(['class_ids.0']);
});

it('still opens every class report to an admin-panel user with the permission', function () {
    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    test()->actingAs($staff);
    test()->get(lateReportUrl($this->otherClass))->assertForbidden();

    $staff->givePermissionTo('view_attendance');
    test()->get(lateReportUrl($this->otherClass))->assertOk();
});

it('marks late students on the marking page of both panels', function (string $page, string $panel) {
    Filament::setCurrentPanel($panel);
    $this->classTeacher->givePermissionTo('mark_attendance');
    test()->actingAs($this->classTeacher);

    Livewire::withQueryParams(['classId' => $this->ownClass->id, 'date' => '2026-09-21'])
        ->test($page)
        ->assertSee('LP 08:50 AM')
        ->assertSee('Late: 2')
        ->assertSee(route("filament.{$panel}.pages.student-attendance-detail", ['studentId' => $this->often->id]));
})->with([
    'admin' => [AdminMarkStudentAttendance::class, 'admin'],
    'teacher' => [MarkStudentAttendance::class, 'teacher'],
]);

it('shows the late total and arrival times in a student history', function () {
    $this->classTeacher->givePermissionTo('view_attendance');
    actAsTeacherInPanel($this->classTeacher);

    Livewire::withQueryParams(['studentId' => $this->often->id])
        ->test(StudentAttendanceDetail::class)
        ->assertViewHas('lateCount', 2)
        ->assertSee('08:50 AM')
        ->assertSee('(50 min late)')
        ->assertSee(route('filament.teacher.pages.student-attendance'));
});

it('keeps a late arrival late when the list is saved while late arrivals are not counted', function () {
    AttendanceSetting::current()->update(['count_late_students' => false]);
    $this->classTeacher->givePermissionTo('mark_attendance');
    actAsTeacherInPanel($this->classTeacher);

    Livewire::withQueryParams(['classId' => $this->ownClass->id, 'date' => '2026-09-20'])
        ->test(MarkStudentAttendance::class)
        ->assertSet('presentIds', [(string) $this->often->id])
        ->call('save');

    expect($this->oftenRow->fresh())
        ->status->toBe(AttendanceStatus::Late)
        ->entry_time->toBe('08:30:00');
});

it('still turns a late arrival absent when it is unticked', function () {
    app(SaveClassAttendanceAction::class)->handle(
        classId: $this->ownClass->id,
        class: $this->ownClass,
        date: '2026-09-20',
        students: collect([$this->often->load('user')]),
        presentIds: [],
        markedBy: $this->classTeacher->id,
        markedByName: $this->classTeacher->name,
    );

    expect($this->oftenRow->fresh()->status)->toBe(AttendanceStatus::Absent);
});

it('keeps the teacher and staff attendance PDFs away from a teacher holding the attendance permission', function (string $route, array $parameters) {
    $url = route($route, ['year' => 2026, 'month' => 9, ...$parameters]);
    $this->classTeacher->givePermissionTo('view_attendance');

    test()->actingAs($this->classTeacher)->get($url)->assertForbidden();

    $staff = User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]);
    $staff->givePermissionTo('view_attendance');

    expect(test()->actingAs($staff)->get($url)->status())->not->toBe(403);
})->with([
    'teachers sheet' => ['attendance-report.teachers.download', []],
    'teachers and staff report' => ['attendance-report.employees.download', ['people' => ['teacher-1']]],
]);
