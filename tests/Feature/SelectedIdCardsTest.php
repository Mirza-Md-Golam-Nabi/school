<?php

use App\Actions\BuildClassStudentIdCardsPdfAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\StudentIdCardTemplate;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\StaffIdCards;
use App\Filament\Pages\StudentIdCards;
use App\Filament\Pages\TeacherIdCards;
use App\Http\Requests\PrintIdCardsRequest;
use App\Models\Classes;
use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\StaffIdCardLayout;
use App\Support\StudentIdCardLayout;
use App\Support\TeacherIdCardLayout;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
});

function makeSelectionTestClass(string $name, int $order): Classes
{
    return Classes::create(['name' => $name, 'order' => $order, 'is_active' => true]);
}

function makeSelectionTestStudent(Classes $class, int $rollNo, StudentStatus $status = StudentStatus::Active): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true, 'name' => "{$class->name} Roll {$rollNo}"])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => $status,
    ]);
}

/**
 * @param  class-string<TeacherProfile|StaffProfile>  $model
 */
function makeSelectionTestEmployee(string $model, string $name, EmploymentStatus $status = EmploymentStatus::Active): TeacherProfile|StaffProfile
{
    $user = User::factory()->create([
        'user_type' => $model === TeacherProfile::class ? UserType::Teacher : UserType::Staff,
        'is_active' => true,
        'name' => $name,
    ]);

    return $model::factory()->create(['user_id' => $user->id, 'status' => $status, 'designation' => 'Member']);
}

/**
 * Collect the names on every card sheet rendered from now on.
 *
 * @return ArrayObject<int, string>
 */
function recordPrintedCardNames(): ArrayObject
{
    $names = new ArrayObject;

    View::composer(['documents.student-id-card-sheet', 'documents.employee-id-card-sheet'], function ($view) use ($names): void {
        foreach ($view->getData()['cards'] as $card) {
            $names->append(($card['student'] ?? $card['person'])->user->name);
        }
    });

    return $names;
}

dataset('employee cards', [
    'teacher' => [TeacherProfile::class, TeacherIdCards::class, TeacherIdCardLayout::class, 'teacher'],
    'staff' => [StaffProfile::class, StaffIdCards::class, StaffIdCardLayout::class, 'staff'],
]);

it('prints only the picked active teachers or staff', function (string $model, string $page, string $layout, string $kind) {
    $picked = makeSelectionTestEmployee($model, 'Picked One');
    makeSelectionTestEmployee($model, 'Not Picked');
    $left = makeSelectionTestEmployee($model, 'Already Left', EmploymentStatus::Resigned);
    $names = recordPrintedCardNames();

    $this->actingAs($this->admin)
        ->get(route("{$kind}-id-cards.download", ['ids' => [$picked->id, $left->id]]))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', "attachment; filename=\"{$kind}-id-cards-selected.pdf\"");

    expect($names->getArrayCopy())->toBe(['Picked One']);

    $this->get(route("{$kind}-id-cards.view", ['ids' => [$left->id]]))->assertNotFound();
})->with('employee cards');

it('never falls back to every card when the selection is empty or invalid', function (string $model, string $page, string $layout, string $kind) {
    makeSelectionTestEmployee($model, 'Somebody');

    $this->actingAs($this->admin);

    $this->getJson(route("{$kind}-id-cards.download").'?ids=')->assertUnprocessable();
    $this->getJson(route("{$kind}-id-cards.download", ['ids' => ['abc']]))->assertUnprocessable();
    $this->getJson(route("{$kind}-id-cards.download", ['ids' => range(1, PrintIdCardsRequest::MAX_CARDS + 1)]))->assertUnprocessable();
})->with('employee cards');

it('searches and picks teachers or staff on the page', function (string $model, string $page, string $layout, string $kind) {
    $karim = makeSelectionTestEmployee($model, 'Karim Uddin');
    $rahima = makeSelectionTestEmployee($model, 'Rahima Khatun');
    $layout::submitDesign(StudentIdCardTemplate::Midnight, null);

    $this->actingAs($this->admin);

    Livewire::test($page)
        ->assertDontSee('Download Selected')
        ->set('employeeSearch', 'karim')
        ->assertSee('Karim Uddin')
        ->assertDontSee('Rahima Khatun')
        ->call('selectShownEmployees')
        ->assertSet('selectedIds', [(string) $karim->id])
        ->set('employeeSearch', '')
        ->assertSee('Rahima Khatun')
        ->assertSeeHtml(e(route("{$kind}-id-cards.download", ['ids' => [$karim->id]])))
        ->call('selectShownEmployees')
        ->assertSet('selectedIds', [(string) $karim->id, (string) $rahima->id])
        ->call('clearIdCardSelection')
        ->assertSet('selectedIds', [])
        ->assertDontSee('Download Selected');
})->with('employee cards');

it('prints picked students of several classes in class and roll order', function () {
    $eight = makeSelectionTestClass('Eight', 8);
    $six = makeSelectionTestClass('Six', 6);

    $eightFirst = makeSelectionTestStudent($eight, 1);
    $sixSecond = makeSelectionTestStudent($six, 2);
    $sixFirst = makeSelectionTestStudent($six, 1);
    makeSelectionTestStudent($six, 3);
    $inactive = makeSelectionTestStudent($six, 4, StudentStatus::Inactive);
    $names = recordPrintedCardNames();

    $this->actingAs($this->admin)
        ->get(route('student-id-cards.selected.download', ['ids' => [$eightFirst->id, $sixSecond->id, $sixFirst->id, $inactive->id]]))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', 'attachment; filename="student-id-cards-selected.pdf"');

    expect($names->getArrayCopy())->toBe(['Six Roll 1', 'Six Roll 2', 'Eight Roll 1']);

    $this->get(route('student-id-cards.selected.view', ['ids' => [$sixFirst->id]]))
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', 'inline; filename="student-id-cards-selected.pdf"');

    $this->get(route('student-id-cards.selected.view'))->assertNotFound();
});

it('fits picked students of different classes on the same page', function () {
    $students = collect([6, 7, 8, 9])->map(fn (int $order): StudentProfile => makeSelectionTestStudent(
        makeSelectionTestClass("Class {$order}", $order),
        1,
    ));

    $pdf = app(BuildClassStudentIdCardsPdfAction::class)->handleSelected($students->pluck('id')->all());

    expect(preg_match_all('/\/Type\s*\/Page\b/', $pdf))->toBe(1);
});

it('keeps students picked in one class while picking in another', function () {
    $six = makeSelectionTestClass('Six', 6);
    $eight = makeSelectionTestClass('Eight', 8);
    $sixStudent = makeSelectionTestStudent($six, 1);
    $eightStudent = makeSelectionTestStudent($eight, 1);
    StudentIdCardLayout::submitDesign(StudentIdCardTemplate::Royal, null);

    $pick = fn (Classes $class): TestAction => TestAction::make('selectStudents')->arguments(['class' => $class->id]);

    $this->actingAs($this->admin);

    Livewire::test(StudentIdCards::class)
        ->assertSee('Select Students')
        ->callAction($pick($six), ['student_ids' => [$sixStudent->id]])
        ->assertHasNoFormErrors()
        ->callAction($pick($eight), ['student_ids' => [$eightStudent->id]])
        ->assertSet('selectedIds', [(string) $sixStudent->id, (string) $eightStudent->id])
        ->assertSee('Select Students (1)')
        ->assertSeeHtml(e(route('student-id-cards.selected.download', ['ids' => [$sixStudent->id, $eightStudent->id]])))
        ->callAction($pick($six), ['student_ids' => []])
        ->assertSet('selectedIds', [(string) $eightStudent->id])
        ->callAction($pick($six), ['student_ids' => [$eightStudent->id]])
        ->assertHasFormErrors(['student_ids.0'])
        ->assertSet('selectedIds', [(string) $eightStudent->id]);
});

it('shows a warning instead of the download link above the limit', function () {
    makeSelectionTestStudent(makeSelectionTestClass('Six', 6), 1);
    StudentIdCardLayout::submitDesign(StudentIdCardTemplate::Royal, null);

    $this->actingAs($this->admin);

    Livewire::test(StudentIdCards::class)
        ->set('selectedIds', array_map(strval(...), range(1, PrintIdCardsRequest::MAX_CARDS + 1)))
        ->assertSee('একবারে সর্বোচ্চ '.PrintIdCardsRequest::MAX_CARDS)
        ->assertDontSee('Download Selected');
});

it('keeps selected cards away from people outside the admin panel or without permission', function () {
    $student = makeSelectionTestStudent(makeSelectionTestClass('Six', 6), 1);
    $url = route('student-id-cards.selected.download', ['ids' => [$student->id]]);

    $teacher = makeSelectionTestEmployee(TeacherProfile::class, 'Teacher')->user;
    $teacher->givePermissionTo(Permission::findOrCreate(ProfilePermission::VIEW_STUDENT_PROFILES->value));

    $this->actingAs($teacher)->get($url)->assertForbidden();
    $this->actingAs($student->user)->get($url)->assertForbidden();
});
