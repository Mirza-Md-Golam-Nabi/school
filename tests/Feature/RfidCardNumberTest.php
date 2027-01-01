<?php

use App\Actions\Attendance\BuildCardListPdfAction;
use App\Actions\Attendance\BuildCardNumberSpreadsheetAction;
use App\Actions\Attendance\BuildCardRosterAction;
use App\Actions\Attendance\ImportCardNumbersAction;
use App\Actions\Attendance\SaveCardNumbersAction;
use App\Enums\CardListFilter;
use App\Enums\CardListOrder;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\AttendanceDevices\Pages\EditAttendanceDevice;
use App\Filament\Resources\AttendanceDevices\Pages\ListAttendanceDevices;
use App\Filament\Resources\AttendanceDevices\RelationManagers\DeviceUsersRelationManager;
use App\Filament\Resources\StaffProfiles\Pages\EditStaffProfile;
use App\Filament\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Filament\Resources\StudentProfiles\Pages\EditStudentProfile;
use App\Filament\Resources\TeacherProfiles\Pages\CreateTeacherProfile;
use App\Filament\Resources\TeacherProfiles\Pages\EditTeacherProfile;
use App\Models\AttendanceDevice;
use App\Models\Classes;
use App\Models\DeviceUser;
use App\Models\Group;
use App\Models\RfidCard;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\CardNumber;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The students and dates below are for session 2026.
    $this->travelTo('2026-06-15 10:00:00');

    config(['attendance.auto_enroll' => false]);

    Filament::setCurrentPanel('admin');
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/card-test-'.getmypid().'-*.xlsx') as $file) {
        unlink($file);
    }
});

function cardClass(string $name = 'Class 6', int $order = 6): Classes
{
    return Classes::firstOrCreate(['name' => $name], ['order' => $order, 'is_active' => true]);
}

function cardStudent(Classes $class, int $rollNo, string $name = 'Rahim', array $state = []): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['name' => $name, 'user_type' => UserType::Student, 'is_active' => true])->id,
        'name_bn' => $name,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => 2026,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
        ...$state,
    ]);
}

function giveCard(Model $person, ?string $number): array
{
    return app(SaveCardNumbersAction::class)->handle([['person' => $person, 'card_number' => $number]]);
}

function cardOf(Model $person): ?string
{
    return $person->fresh()->cardNumber();
}

function cardPeopleList(AttendanceDevice $device): Testable
{
    return Livewire::test(DeviceUsersRelationManager::class, ['ownerRecord' => $device, 'pageClass' => EditAttendanceDevice::class]);
}

function cardSyncPlan(AttendanceDevice $device): array
{
    return test()->withToken('sync-token')->getJson(route('api.device.sync-plan'))->assertSuccessful()->json('users');
}

function cardSyncReport(array $users): void
{
    test()->withToken('sync-token')->postJson(route('api.device.sync-report'), ['users' => $users])->assertSuccessful();
}

function cardWorkbook(string $contents): Spreadsheet
{
    file_put_contents($path = sys_get_temp_dir().'/card-test-'.getmypid().'-'.uniqid().'.xlsx', $contents);

    return IOFactory::load($path);
}

/**
 * Fills the Card Number column of the downloaded file, by ID.
 *
 * @param  array<string, string|int>  $numbers
 */
function filledCardFile(array $numbers, array $audiences = ['all'], CardListFilter $filter = CardListFilter::Everyone): string
{
    $workbook = cardWorkbook(app(BuildCardNumberSpreadsheetAction::class)->handle($audiences, $filter));

    foreach ($workbook->getAllSheets() as $sheet) {
        $cardColumn = $sheet->getHighestColumn();

        foreach (range(2, $sheet->getHighestRow()) as $row) {
            $id = $sheet->getCell("A{$row}")->getValue();

            if (array_key_exists($id, $numbers)) {
                is_int($numbers[$id])
                    ? $sheet->setCellValueExplicit("{$cardColumn}{$row}", $numbers[$id], DataType::TYPE_NUMERIC)
                    : $sheet->setCellValueExplicit("{$cardColumn}{$row}", $numbers[$id], DataType::TYPE_STRING);
            }
        }
    }

    (new Xlsx($workbook))->save($path = sys_get_temp_dir().'/card-test-'.getmypid().'-'.uniqid().'.xlsx');

    return $path;
}

it('reads every way of writing a card number as the same number', function (mixed $written, ?string $expected) {
    expect(CardNumber::normalize($written))->toBe($expected);
})->with([
    'printed with zeros' => ['0001120816', '1120816'],
    'as on the device' => ['1120816', '1120816'],
    'excel number' => [1120816.0, '1120816'],
    'bangla digits' => ['০০০১১২০৮১৬', '1120816'],
    'spaces' => [' 000 1120816 ', '1120816'],
    'no card' => ['0', null],
    'blank' => ['', null],
    'null' => [null, null],
]);

it('refuses a number someone else has, however it is written, and names the holder', function () {
    $rahim = cardStudent(cardClass(), 1, 'Rahim');
    $karim = cardStudent(cardClass(), 2, 'Karim');

    expect(giveCard($rahim, '0001120816')['saved'])->toBe(1)
        ->and(cardOf($rahim))->toBe('1120816')
        ->and(giveCard($karim, '1120816')['errors'][0])->toContain('Rahim (Class 6, Roll 1)')
        ->and(giveCard($karim, '12AB')['errors'][0])->toContain('শুধু সংখ্যা')
        ->and(giveCard($karim, str_repeat('9', 21))['errors'])->toHaveCount(1)
        ->and(giveCard($karim, '4294967296')['errors'][0])->toContain('4294967295')
        ->and(cardOf($karim))->toBeNull()
        ->and(giveCard($rahim, '1120816')['errors'])->toBe([])
        ->and(giveCard($karim, '4294967295')['saved'])->toBe(1);
});

it('lets two people swap cards in one go but saves nothing when any entry is wrong', function () {
    [$rahim, $karim, $salam] = [cardStudent(cardClass(), 1), cardStudent(cardClass(), 2), TeacherProfile::factory()->create()];
    giveCard($rahim, '111');
    giveCard($karim, '222');
    $save = app(SaveCardNumbersAction::class);

    expect($save->handle([
        ['person' => $rahim, 'card_number' => '222'],
        ['person' => $karim, 'card_number' => '333'],
        ['person' => $salam, 'card_number' => '0333'],
    ])['errors'])->toHaveKeys([2])
        ->and(cardOf($rahim))->toBe('111');

    expect($save->handle([['person' => $rahim, 'card_number' => '222'], ['person' => $karim, 'card_number' => '111']])['errors'])->toBe([])
        ->and(cardOf($rahim))->toBe('222')
        ->and(cardOf($karim))->toBe('111');
});

it('hands a leaver\'s card on only after they are off the device', function () {
    $device = AttendanceDevice::factory()->create();
    [$leaver, $newcomer] = [cardStudent(cardClass(), 1, 'Leaver'), cardStudent(cardClass(), 2, 'Newcomer')];
    $enrollment = DeviceUser::factory()->forPerson($leaver)->create(['attendance_device_id' => $device->id, 'last_seen_on_device_at' => now()]);
    giveCard($leaver, '555');
    $leaver->update(['status' => StudentStatus::Dropped]);

    expect(giveCard($newcomer, '555')['errors'][0])->toContain('Leaver')->toContain('ডিভাইস থেকে সরান');

    $enrollment->fresh()->markRemoved();

    expect(giveCard($newcomer, '555')['errors'])->toBe([])
        ->and(cardOf($newcomer))->toBe('555')
        ->and(cardOf($leaver))->toBeNull();
});

it('gives an enroll ID to a person who gets a card but is not on the device yet', function () {
    $student = cardStudent(cardClass(), 1);
    $device = AttendanceDevice::factory()->create();
    config(['attendance.auto_enroll' => true]);

    giveCard($student, '777');

    expect($device->deviceUsers()->sole()->enrollable_id)->toBe($student->id);
});

it('deletes the card with a permanently deleted profile', function () {
    $teacher = TeacherProfile::factory()->create();
    giveCard($teacher, '777');

    $teacher->delete();
    expect(RfidCard::count())->toBe(1);

    $teacher->forceDelete();
    expect(RfidCard::count())->toBe(0);
});

it('sends the saved number to the device and shows it as waiting until the device has it', function () {
    $device = AttendanceDevice::factory()->withToken('sync-token')->create();
    $student = cardStudent(cardClass(), 1);
    $enrollment = DeviceUser::factory()->forPerson($student)->create(['attendance_device_id' => $device->id, 'enroll_id' => '1', 'card_number' => '999']);
    giveCard($student, '0001120816');

    expect(cardSyncPlan($device)[0]['card_number'])->toBe('1120816')
        ->and($enrollment->fresh()->isCardWaitingForSync())->toBeTrue();

    cardPeopleList($device)
        ->assertTableColumnStateSet('card_number', '1120816', $enrollment)
        ->assertSee('Waiting for sync');

    cardSyncReport([['enroll_id' => '1', 'card_number' => 1120816]]);

    expect($enrollment->fresh()->isCardWaitingForSync())->toBeFalse();
    cardPeopleList($device)->assertDontSee('Waiting for sync');
});

it('takes over a card registered on the device only for people who never had a number here', function () {
    $device = AttendanceDevice::factory()->withToken('sync-token')->create();
    [$new, $saved, $cleared, $clash] = array_map(fn (int $roll) => cardStudent(cardClass(), $roll), [1, 2, 3, 4]);

    foreach ([$new, $saved, $cleared, $clash] as $index => $student) {
        DeviceUser::factory()->forPerson($student)->create(['attendance_device_id' => $device->id, 'enroll_id' => (string) ($index + 1)]);
    }

    giveCard($saved, '200');
    giveCard($cleared, '300');
    giveCard($cleared, null);

    cardSyncReport([
        ['enroll_id' => '1', 'card_number' => '00100'],
        ['enroll_id' => '2', 'card_number' => '201'],
        ['enroll_id' => '3', 'card_number' => '300'],
        ['enroll_id' => '4', 'card_number' => '200'],
    ]);

    expect(cardOf($new))->toBe('100')
        ->and(cardOf($saved))->toBe('200')
        ->and(cardOf($cleared))->toBeNull()
        ->and(cardOf($clash))->toBeNull()
        ->and(array_column(cardSyncPlan($device), 'card_number', 'enroll_id'))->toBe([1 => '100', 2 => '200', 3 => null, 4 => null]);
});

it('loads, saves, checks and clears the number on the profile edit forms', function (Closure $person, string $page) {
    $person = $person();
    $other = cardStudent(cardClass('Class 9', 9), 9, 'Other');
    giveCard($other, '900');

    $form = fn () => Livewire::test($page, ['record' => $person->getRouteKey()]);

    $form()->assertFormSet(['card_number' => null])
        ->fillForm(['card_number' => '900'])->call('save')->assertHasFormErrors(['card_number'])
        ->fillForm(['card_number' => '0001120816'])->call('save')->assertHasNoFormErrors();

    expect(cardOf($person))->toBe('1120816');

    $form()->assertFormSet(['card_number' => '1120816'])
        ->fillForm(['card_number' => ''])->call('save')->assertHasNoFormErrors();

    expect(cardOf($person))->toBeNull()
        ->and(RfidCard::count())->toBe(2);
})->with([
    'student' => [fn () => cardStudent(cardClass(), 1), EditStudentProfile::class],
    'teacher' => [fn () => TeacherProfile::factory()->create(), EditTeacherProfile::class],
    'staff' => [function () {
        $staff = StaffProfile::factory()->create();
        $staff->addresses()->createMany([['type' => 'present', 'address' => 'Dhaka'], ['type' => 'permanent', 'address' => 'Dhaka']]);

        return $staff;
    }, EditStaffProfile::class],
]);

it('saves the number while creating a teacher or a student', function () {
    Role::findOrCreate('student');
    Role::findOrCreate('teacher');

    Livewire::test(CreateTeacherProfile::class)
        ->fillForm(['email' => 'new.teacher@example.com', 'name' => 'New Teacher', 'password' => 'secret-pass', 'gender' => 'male', 'card_number' => '0042'])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateStudentProfile::class)
        ->fillForm(['name_bn' => 'নতুন ছাত্র', 'roll_no' => 5, 'session_year' => 2026, 'current_class_id' => cardClass()->id, 'gender' => 'male', 'card_number' => '43', 'birth_certificate_no' => '12345678901234567'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(cardOf(TeacherProfile::sole()))->toBe('42')
        ->and(cardOf(StudentProfile::sole()))->toBe('43');
});

it('lists a class in roll order without searching and filters by the sections and groups it has', function () {
    $device = AttendanceDevice::factory()->create();
    $class = cardClass();
    [$a, $b] = [Section::create(['class_id' => $class->id, 'name' => 'A', 'is_active' => true]), Section::create(['class_id' => $class->id, 'name' => 'B', 'is_active' => true])];
    $rollTwo = cardStudent($class, 2, 'Karim', ['current_section_id' => $a->id]);
    $rollOneB = cardStudent($class, 1, 'Salam', ['current_section_id' => $b->id]);
    $rollOneA = cardStudent($class, 1, 'Rahim', ['current_section_id' => $a->id]);
    $linked = cardStudent($class, 3, 'Linked');
    DeviceUser::factory()->forPerson($linked)->create(['attendance_device_id' => $device->id]);
    cardStudent(cardClass('Class 7', 7), 1, 'Elsewhere');

    $plain = cardClass('Class 8', 8);
    $grouped = cardClass('Class 9', 9);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $grouped->groups()->attach($science);
    $inScience = cardStudent($grouped, 1, 'Scientist', ['current_group_id' => $science->id]);
    cardStudent($grouped, 2, 'No Group');

    $options = fn (array $expected) => fn (Select $field): bool => $field->getOptions() === $expected;

    $list = cardPeopleList($device)
        ->mountAction(TestAction::make(CreateAction::class)->table())
        ->set('mountedActions.0.data.person_type', StudentProfile::class)
        ->set('mountedActions.0.data.class_id', $class->id)
        ->assertFormFieldExists('person_id', $options([
            $rollOneA->id => 'Roll 1 - Rahim (A)',
            $rollOneB->id => 'Roll 1 - Salam (B)',
            $rollTwo->id => 'Roll 2 - Karim (A)',
        ]))
        ->assertFormFieldIsVisible('section_id')
        ->assertFormFieldIsHidden('group_id')
        ->set('mountedActions.0.data.section_id', $b->id)
        ->assertFormFieldExists('person_id', $options([$rollOneB->id => 'Roll 1 - Salam (B)']));

    $list->set('mountedActions.0.data.class_id', $plain->id)
        ->assertFormFieldIsHidden('section_id')
        ->assertFormFieldIsHidden('group_id')
        ->set('mountedActions.0.data.class_id', $grouped->id)
        ->assertFormFieldIsHidden('section_id')
        ->assertFormFieldIsVisible('group_id')
        ->set('mountedActions.0.data.group_id', $science->id)
        ->assertFormFieldExists('person_id', $options([$inScience->id => 'Roll 1 - Scientist']));

    $teacher = TeacherProfile::factory()->create();
    $list->set('mountedActions.0.data.person_type', TeacherProfile::class)
        ->assertFormFieldExists('person_id', $options([$teacher->id => $teacher->user->name]));
});

it('saves the card while linking an enroll ID and changes it from the people list', function () {
    $device = AttendanceDevice::factory()->create();
    [$rahim, $karim] = [cardStudent(cardClass(), 1, 'Rahim'), cardStudent(cardClass(), 2, 'Karim')];
    giveCard($rahim, '111');

    cardPeopleList($device)
        ->mountAction(TestAction::make(CreateAction::class)->table())
        ->set('mountedActions.0.data.person_type', StudentProfile::class)
        ->set('mountedActions.0.data.class_id', cardClass()->id)
        ->set('mountedActions.0.data.person_id', $rahim->id)
        ->assertSet('mountedActions.0.data.card_number', '111')
        ->set('mountedActions.0.data.person_id', $karim->id)
        ->assertSet('mountedActions.0.data.card_number', null)
        ->set('mountedActions.0.data.card_number', '111')
        ->callMountedAction()
        ->assertHasFormErrors(['card_number'])
        ->set('mountedActions.0.data.card_number', '00222')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $enrollment = $device->deviceUsers()->sole();
    expect($enrollment->enrollable_id)->toBe($karim->id)
        ->and(cardOf($karim))->toBe('222');

    cardPeopleList($device)
        ->mountAction(TestAction::make(EditAction::class)->table($enrollment))
        ->assertSet('mountedActions.0.data.card_number', '222')
        ->set('mountedActions.0.data.card_number', '333')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(cardOf($karim))->toBe('333');
});

it('puts each class, the teachers and the staff on their own sheet with the saved numbers', function () {
    [$six, $seven] = [cardClass(), cardClass('Class 7', 7)];
    $rollTwo = cardStudent($six, 2, 'Karim');
    $rollOne = cardStudent($six, 1, 'Rahim');
    cardStudent($six, 3, 'Gone', ['status' => StudentStatus::Dropped]);
    cardStudent($seven, 1, 'Seven');
    $teacher = TeacherProfile::factory()->create(['designation' => 'Head Teacher']);
    StaffProfile::factory()->create();
    giveCard($rollTwo, '222');
    $build = app(BuildCardNumberSpreadsheetAction::class);

    $all = cardWorkbook($build->handle(['all'], CardListFilter::Everyone));

    expect($all->getSheetNames())->toBe(['Class 6', 'Class 7', 'Teachers', 'Staff'])
        ->and($all->getSheet(0)->toArray())->toBe([
            ['ID', 'Roll', 'Name', 'Section', 'Group', 'Card Number'],
            ["student-{$rollOne->id}", '1', 'Rahim', null, null, null],
            ["student-{$rollTwo->id}", '2', 'Karim', null, null, '222'],
        ])
        ->and($all->getSheet(0)->getStyle('F2')->getNumberFormat()->getFormatCode())->toBe('@')
        ->and($all->getSheet(2)->toArray()[1])->toBe(["teacher-{$teacher->id}", $teacher->user->name, 'Head Teacher', null]);

    $missing = cardWorkbook($build->handle(["class-{$six->id}", 'teacher'], CardListFilter::WithoutCard));

    expect($missing->getSheetNames())->toBe(['Class 6', 'Teachers'])
        ->and($missing->getSheet(0)->toArray())->toHaveCount(2)
        ->and(app(BuildCardRosterAction::class)->count(["class-{$six->id}", 'teacher'], CardListFilter::WithoutCard))->toBe(2);
});

it('saves the numbers of every sheet and leaves people with an empty cell as they are', function () {
    $student = cardStudent(cardClass(), 1);
    $kept = cardStudent(cardClass(), 2);
    $teacher = TeacherProfile::factory()->create();
    $staff = StaffProfile::factory()->create();
    giveCard($kept, '555');

    $result = app(ImportCardNumbersAction::class)->handle(filledCardFile([
        "student-{$student->id}" => '0001120816',
        "student-{$kept->id}" => '',
        "teacher-{$teacher->id}" => 1120817,
        "staff-{$staff->id}" => '০০৪৪',
    ]));

    expect($result)->toBe(['saved' => 3, 'errors' => []])
        ->and(cardOf($student))->toBe('1120816')
        ->and(cardOf($kept))->toBe('555')
        ->and(cardOf($teacher))->toBe('1120817')
        ->and(cardOf($staff))->toBe('44');
});

it('saves nothing from a file with mistakes and says where each one is', function () {
    $student = cardStudent(cardClass(), 1, 'Rahim');
    $second = cardStudent(cardClass(), 2, 'Karim');
    $teacher = TeacherProfile::factory()->create();

    $result = app(ImportCardNumbersAction::class)->handle(filledCardFile([
        "student-{$student->id}" => '0100',
        "student-{$second->id}" => '12X',
        "teacher-{$teacher->id}" => '100',
    ]));

    expect($result['saved'])->toBe(0)
        ->and($result['errors'])->toHaveCount(2)
        ->and($result['errors'][0])->toStartWith('Class 6, Row 3: ')
        ->and($result['errors'][1])->toStartWith('Teachers, Row 2: ')->toContain('Rahim')
        ->and(RfidCard::count())->toBe(0);
});

it('refuses a file without the needed columns or with a changed ID', function () {
    $student = cardStudent(cardClass(), 1);
    $path = filledCardFile(["student-{$student->id}" => '100']);
    $workbook = IOFactory::load($path);
    $workbook->getActiveSheet()->setCellValue('A2', 'student-99999');
    (new Xlsx($workbook))->save($path);

    expect(app(ImportCardNumbersAction::class)->handle($path)['errors'][0])->toContain('student-99999');

    $workbook->getActiveSheet()->setCellValue('A1', 'Something');
    (new Xlsx($workbook))->save($path);

    expect(app(ImportCardNumbersAction::class)->handle($path)['errors'][0])->toContain('Download Card Excel');
});

it('downloads the Excel and PDF and uploads the file from the devices page', function () {
    $student = cardStudent(cardClass(), 1);
    $path = filledCardFile(["student-{$student->id}" => '0100']);

    Livewire::test(ListAttendanceDevices::class)
        ->mountAction('downloadCardExcel')
        ->assertActionDataSet(['audiences' => ['all'], 'list' => 'without_card'])
        ->assertMountedActionModalSee('১ জনের তথ্য নামবে।')
        ->callMountedAction()
        ->assertFileDownloaded('card-numbers-'.now()->format('Y-m-d').'.xlsx');

    Livewire::test(ListAttendanceDevices::class)
        ->callAction('uploadCardExcel', ['file' => UploadedFile::fake()->createWithContent('cards.xlsx', file_get_contents($path))])
        ->assertNotified('১ জনের কার্ড নম্বর সেভ হয়েছে');

    expect(cardOf($student))->toBe('100');

    Livewire::test(ListAttendanceDevices::class)
        ->mountAction('downloadCardExcel')
        ->assertMountedActionModalSee('সবার কার্ড নম্বর দেওয়া আছে।')
        ->callMountedAction()
        ->assertNoFileDownloaded()
        ->assertNotified('সবার কার্ড নম্বর দেওয়া আছে।');

    Livewire::test(ListAttendanceDevices::class)
        ->mountAction('downloadCardPdf')
        ->assertActionDataSet(['list' => 'everyone'])
        ->callMountedAction()
        ->assertFileDownloaded('card-numbers-'.now()->format('Y-m-d').'.pdf');
});

it('arranges a class section by section, or group by group, on one sheet', function () {
    $class = cardClass('Class 9', 9);
    // Created out of order, so neither ids nor roll numbers alone give the right order.
    [$b, $a] = array_map(fn (string $name) => Section::create(['class_id' => $class->id, 'name' => $name, 'is_active' => true])->id, ['B', 'A']);
    [$arts, $science] = array_map(fn (string $name) => Group::create(['name' => $name, 'is_active' => true])->id, ['Humanities', 'Science']);

    foreach ([
        [1, 'No Section', null, null],
        [1, 'B1 Science', $b, $science],
        [1, 'A1 Arts', $a, $arts],
        [2, 'B2 Arts', $b, $arts],
        [10, 'A10 Science', $a, $science],
        [2, 'A2 Science', $a, $science],
    ] as [$roll, $name, $section, $group]) {
        cardStudent($class, $roll, $name, ['current_section_id' => $section, 'current_group_id' => $group]);
    }

    $names = function (CardListOrder $order): array {
        $workbook = cardWorkbook(app(BuildCardNumberSpreadsheetAction::class)->handle(['all'], CardListFilter::Everyone, $order));
        expect($workbook->getSheetNames())->toBe(['Class 9']);

        return array_column(array_slice($workbook->getSheet(0)->toArray(), 1), 2);
    };

    expect($names(CardListOrder::SectionWise))->toBe(['A1 Arts', 'A2 Science', 'A10 Science', 'B1 Science', 'B2 Arts', 'No Section'])
        ->and($names(CardListOrder::GroupWise))->toBe(['A2 Science', 'A10 Science', 'B1 Science', 'A1 Arts', 'B2 Arts', 'No Section']);

    $tables = [];
    View::composer('documents.card-list', function ($view) use (&$tables): void {
        $tables = $view->getData()['groups'];
    });
    app(BuildCardListPdfAction::class)->handle(['all'], CardListFilter::Everyone, CardListOrder::GroupWise);

    expect($tables[0]['headers'])->toBe(['Roll', 'Name', 'Section', 'Group', 'Enroll ID', 'Card Number'])
        ->and(array_column($tables[0]['rows'], 1))->toBe($names(CardListOrder::GroupWise));
});

it('downloads and uploads only the people of a device from inside that device', function () {
    [$gate, $hall] = [AttendanceDevice::factory()->create(['name' => 'Main Gate']), AttendanceDevice::factory()->create()];
    [$rahim, $karim, $removed] = [cardStudent(cardClass(), 1, 'Rahim'), cardStudent(cardClass(), 2, 'Karim'), cardStudent(cardClass(), 3, 'Removed')];

    foreach ([[$gate, $rahim, '71'], [$hall, $rahim, '81'], [$hall, $karim, '82']] as [$device, $person, $enrollId]) {
        DeviceUser::factory()->forPerson($person)->create(['attendance_device_id' => $device->id, 'enroll_id' => $enrollId]);
    }
    DeviceUser::factory()->forPerson($removed)->create(['attendance_device_id' => $gate->id, 'removed_at' => now()]);

    $sheet = cardWorkbook(app(BuildCardNumberSpreadsheetAction::class)->handle(['all'], CardListFilter::Everyone, device: $gate))->getSheet(0);
    expect($sheet->toArray())->toBe([
        ['ID', 'Roll', 'Name', 'Section', 'Group', 'Enroll ID', 'Card Number'],
        ["student-{$rahim->id}", '1', 'Rahim', null, null, '71', null],
    ]);

    cardPeopleList($gate)
        ->mountAction(TestAction::make('downloadCardExcel')->table())
        ->assertMountedActionModalSee('১ জনের তথ্য নামবে।')
        ->callMountedAction()
        ->assertFileDownloaded('card-numbers-main-gate-'.now()->format('Y-m-d').'.xlsx');

    cardPeopleList($gate)
        ->callAction(TestAction::make('downloadCardPdf')->table())
        ->assertFileDownloaded('card-numbers-main-gate-'.now()->format('Y-m-d').'.pdf');

    $upload = fn (array $numbers) => cardPeopleList($gate)->callAction(
        TestAction::make('uploadCardExcel')->table(),
        ['file' => UploadedFile::fake()->createWithContent('cards.xlsx', file_get_contents(filledCardFile($numbers)))],
    );

    $upload(["student-{$rahim->id}" => '100', "student-{$karim->id}" => '200'])->assertNotified('কিছুই সেভ হয়নি - ফাইলে ১টা ভুল আছে');
    expect(RfidCard::count())->toBe(0);

    // Uploading inside one device never puts its people on another device.
    config(['attendance.auto_enroll' => true]);
    AttendanceDevice::factory()->create();
    $upload(["student-{$rahim->id}" => '100'])->assertNotified('১ জনের কার্ড নম্বর সেভ হয়েছে');

    expect(cardOf($rahim))->toBe('100')
        ->and($rahim->deviceEnrollments()->count())->toBe(2);
});

it('says there is nobody instead of "everyone has a card" for a device without people', function () {
    cardStudent(cardClass(), 1);

    cardPeopleList(AttendanceDevice::factory()->create())
        ->mountAction(TestAction::make('downloadCardExcel')->table())
        ->assertMountedActionModalSee(['এই তালিকায় কেউ নেই।', 'Everyone', 'All Teachers', 'All Staff', 'Section wise', 'Group wise'])
        ->set('mountedActions.0.data.audiences', ['teacher'])
        ->assertMountedActionModalDontSee('Section wise');
});

it('offers the PDF, but not the Excel, for only those who have a card number', function () {
    $student = cardStudent(cardClass(), 1, 'Rahim');
    cardStudent(cardClass(), 2, 'Karim');
    $label = 'Only those with a card number';

    $names = [];
    View::composer('documents.card-list', function ($view) use (&$names): void {
        $names = collect($view->getData()['groups'])->pluck('rows')->collapse()->pluck(1)->all();
    });

    $openPdf = fn () => Livewire::test(ListAttendanceDevices::class)
        ->mountAction('downloadCardPdf')
        ->assertActionDataSet(['list' => 'everyone'])
        ->assertMountedActionModalSee($label)
        ->set('mountedActions.0.data.list', 'with_card');

    $openPdf()->assertMountedActionModalSee('কারও কার্ড নম্বর দেওয়া নেই।')
        ->callMountedAction()
        ->assertNoFileDownloaded();

    giveCard($student, '100');

    $openPdf()->assertMountedActionModalSee('১ জনের তথ্য নামবে।')
        ->callMountedAction()
        ->assertFileDownloaded('card-numbers-'.now()->format('Y-m-d').'.pdf');

    expect($names)->toBe(['Rahim']);

    Livewire::test(ListAttendanceDevices::class)
        ->mountAction('downloadCardExcel')
        ->assertMountedActionModalDontSee($label);
});

it('starts every group of the PDF on a new page', function () {
    cardStudent(cardClass(), 1);
    cardStudent(cardClass('Class 7', 7), 1);
    TeacherProfile::factory()->create();

    $pdf = app(BuildCardListPdfAction::class)->handle(['all'], CardListFilter::Everyone);

    expect($pdf)->toStartWith('%PDF')
        ->and(preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdf))->toBe(3)
        ->and(app(BuildCardListPdfAction::class)->handle(['staff'], CardListFilter::Everyone))->toBeNull();
});

it('offers the card number as a column of the student and teacher list PDFs', function () {
    $class = cardClass();
    giveCard(cardStudent($class, 1), '100');
    cardStudent($class, 2);
    giveCard(TeacherProfile::factory()->create(), '200');
    TeacherProfile::factory()->create();

    $shown = [];
    View::composer(['documents.student-list', 'documents.teacher-list'], function ($view) use (&$shown): void {
        $shown[] = collect($view->getData()['rows'])->pluck('values')->flatten()->sort()->values()->all();
    });

    $this->get(route('student-list.class.download', ['class' => $class, 'columns' => ['card_number']]))->assertSuccessful();
    $this->get(route('teacher-list.download', ['columns' => ['card_number']]))->assertSuccessful();

    expect($shown)->toBe([['-', '100'], ['-', '200']]);
});
