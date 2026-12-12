<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Permissions\AcademicPermission;
use App\Enums\UserType;
use App\Filament\Teacher\Pages\ExamAttendanceTotals as TeacherExamAttendanceTotals;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Permission;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');

    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => true,
    ]);
});

/**
 * A teacher with the teacher role and Mark Attendance, teaching a subject
 * in the class (so the exam is in their Exams list).
 */
function resultActionsTeacher(Classes $class): TeacherProfile
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $user->assignRole(UserType::Teacher->roleName());

    Permission::firstOrCreate(['name' => 'mark_attendance', 'guard_name' => 'web']);
    $user->givePermissionTo('mark_attendance');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $teacher = TeacherProfile::create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    TeacherSubject::create([
        'teacher_id' => $teacher->id,
        'class_id' => $class->id,
        'subject_id' => Subject::create(['name' => 'Bangla '.str()->random(4), 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true])->id,
        'session_year' => now()->year,
    ]);

    return $teacher;
}

it('gives the teacher role the send exam notifications permission by default', function () {
    expect(Role::findByName(UserType::Teacher->roleName(), 'web')->hasPermissionTo(AcademicPermission::SEND_EXAM_NOTIFICATIONS->value))->toBeTrue();
});

it('shows the class teacher Calculate Rankings, Send Result and Attendance Totals on their class exam', function () {
    $teacher = resultActionsTeacher($this->class);
    $this->class->update(['class_teacher_id' => $teacher->id]);
    $this->actingAs($teacher->user);

    Livewire::test(ViewExam::class, ['record' => $this->exam->getRouteKey()])
        ->assertActionVisible('calculateRankings')
        ->assertActionVisible('sendResult')
        ->assertActionVisible('attendanceTotals')
        ->assertActionHasUrl('attendanceTotals', TeacherExamAttendanceTotals::getUrl(['examId' => $this->exam->id]));
});

it('hides the result actions from a teacher who is not the class teacher', function () {
    $teacher = resultActionsTeacher($this->class);
    $this->actingAs($teacher->user);

    Livewire::test(ViewExam::class, ['record' => $this->exam->getRouteKey()])
        ->assertActionHidden('calculateRankings')
        ->assertActionHidden('sendResult')
        ->assertActionHidden('attendanceTotals');
});

it('lets the class teacher calculate rankings on a published exam', function () {
    $teacher = resultActionsTeacher($this->class);
    $this->class->update(['class_teacher_id' => $teacher->id]);
    $this->actingAs($teacher->user);

    Livewire::test(ViewExam::class, ['record' => $this->exam->getRouteKey()])
        ->callAction('calculateRankings')
        ->assertNotified('Rankings Calculate সম্পন্ন');
});

it('lets the class teacher send the result', function () {
    $teacher = resultActionsTeacher($this->class);
    $this->class->update(['class_teacher_id' => $teacher->id]);
    $this->actingAs($teacher->user);

    Livewire::test(ViewExam::class, ['record' => $this->exam->getRouteKey()])
        ->callAction('sendResult', ['channels' => ['push']])
        ->assertHasNoFormErrors()
        ->assertNotified();
});

it('hides Send Result from a class teacher whose role lost the permission', function () {
    Role::findByName(UserType::Teacher->roleName(), 'web')->revokePermissionTo(AcademicPermission::SEND_EXAM_NOTIFICATIONS->value);

    $teacher = resultActionsTeacher($this->class);
    $this->class->update(['class_teacher_id' => $teacher->id]);
    $this->actingAs($teacher->user);

    Livewire::test(ViewExam::class, ['record' => $this->exam->getRouteKey()])
        ->assertActionHidden('sendResult')
        ->assertActionVisible('calculateRankings');
});
