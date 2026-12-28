<?php

use App\Enums\UserType;
use App\Filament\Pages\GradeScaleSettings;
use App\Filament\Pages\InstituteSettings\BrandingSettings;
use App\Filament\Pages\InstituteSettings\CertificateSettingsPage;
use App\Filament\Pages\InstituteSettings\InstituteProfileSettings;
use App\Filament\Pages\InstituteSettings\InstituteSettingsPage;
use App\Filament\Pages\InstituteSettings\MarksheetSettings;
use App\Filament\Pages\InstituteSettings\PrintDocumentSettings;
use App\Filament\Pages\InstituteSettings\ResultSettings;
use App\Filament\Pages\InstituteSettings\SessionWorkingDaysSettings;
use App\Models\AdmitCard;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\SchoolSetting;
use App\Models\User;
use App\Support\AcademicSession;
use App\Support\DocumentLocale;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function settingsViewer(): User
{
    Permission::findOrCreate('view_school_settings', 'web');

    return User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])
        ->givePermissionTo('view_school_settings');
}

it('serves the settings sub-menus at institute-neutral URLs and sends old links to the first one', function () {
    expect(InstituteProfileSettings::getUrl())->toEndWith('/admin/institute-settings/profile');

    test()->get('/admin/school-settings')
        ->assertRedirect('/admin/institute-settings/profile')
        ->assertStatus(301);

    test()->get('/admin/institute-settings')
        ->assertRedirect('/admin/institute-settings/profile');
});

it('lists the seven settings sub-menus under Institute Settings inside the Institute Settings group', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Filament::setCurrentPanel('admin');

    $group = collect(Filament::getNavigation())
        ->first(fn ($group): bool => $group->getLabel() === 'Institute Settings');

    $items = collect($group->getItems())->keyBy(fn (NavigationItem $item): string => $item->getLabel());

    expect($items->keys()->all())->toBe(['Institute Settings', 'Grading Scale', 'Question Bank'])
        ->and(collect($items->get('Institute Settings')->getChildItems())->map->getLabel()->all())->toBe([
            'Institute Profile',
            'Logo, Seal & Signature',
            'Session & Working Days',
            'Result Settings',
            'Marksheet Settings',
            'Print Documents',
            'Certificate Settings',
        ])
        ->and($items->get('Institute Settings')->getUrl())->toBe(InstituteProfileSettings::getUrl());
});

/**
 * The classes of the "Institute Settings" sidebar item on the page at `$url`.
 */
function instituteSettingsSidebarItemClasses(string $url): string
{
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    preg_match('/<li\s+class="([^"]*'.InstituteSettingsPage::HAS_SUB_MENU_CLASS.'[^"]*)"/', test()->get($url)->assertOk()->getContent(), $match);

    return $match[1] ?? '';
}

it('marks Institute Settings in the sidebar as having closed sub-menus on other pages', function () {
    expect(instituteSettingsSidebarItemClasses(GradeScaleSettings::getUrl()))
        ->toContain(InstituteSettingsPage::HAS_SUB_MENU_CLASS)
        ->not->toContain('fi-sidebar-item-has-active-child-items');
});

it('marks Institute Settings in the sidebar as having open sub-menus on a sub-menu page', function () {
    expect(instituteSettingsSidebarItemClasses(ResultSettings::getUrl()))
        ->toContain(InstituteSettingsPage::HAS_SUB_MENU_CLASS)
        ->toContain('fi-sidebar-item-has-active-child-items');
});

it('saves only its own page, leaving the settings of the other sub-menus as they were', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    SchoolSetting::set('school_name', 'Old School');
    SchoolSetting::set('marksheet_footer_text', 'Head Teacher');
    SchoolSetting::set(SchoolSetting::HEAD_TITLE_SETTING, 'Principal');

    Livewire::test(MarksheetSettings::class)
        ->fillForm(['marksheet_footer_text' => 'Principal'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get('marksheet_footer_text'))->toBe('Principal')
        ->and(SchoolSetting::get('school_name'))->toBe('Old School')
        ->and(SchoolSetting::get(SchoolSetting::HEAD_TITLE_SETTING))->toBe('Principal');
});

it('saves the school established year and marksheet document settings', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(InstituteProfileSettings::class)
        ->fillForm([
            'school_name' => 'Test School',
            'school_established_year' => 2000,
        ])
        ->call('save')
        ->assertNotified();

    Livewire::test(MarksheetSettings::class)
        ->fillForm([
            'marksheet_use_logo' => true,
            'marksheet_use_watermark' => true,
            'marksheet_watermark_text' => 'ORIGINAL',
            'marksheet_footer_text' => 'Principal',
        ])
        ->call('save')
        ->assertNotified();

    expect(SchoolSetting::get('school_established_year'))->toBe('2000')
        ->and(SchoolSetting::get('marksheet_use_logo'))->toBe('1')
        ->and(SchoolSetting::get('marksheet_use_watermark'))->toBe('1')
        ->and(SchoolSetting::get('marksheet_watermark_text'))->toBe('ORIGINAL')
        ->and(SchoolSetting::get('marksheet_footer_text'))->toBe('Principal');
});

it('loads previously saved settings back into the form', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    SchoolSetting::set('school_established_year', '1998');
    SchoolSetting::set('marksheet_footer_text', 'Head Teacher');

    Livewire::test(InstituteProfileSettings::class)
        ->assertSchemaStateSet(['school_established_year' => '1998']);

    Livewire::test(MarksheetSettings::class)
        ->assertSchemaStateSet(['marksheet_footer_text' => 'Head Teacher']);
});

it('opens every settings sub-menu for an admin', function (string $page) {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    test()->get($page::getUrl())->assertOk();
})->with([
    InstituteProfileSettings::class,
    BrandingSettings::class,
    SessionWorkingDaysSettings::class,
    ResultSettings::class,
    MarksheetSettings::class,
    PrintDocumentSettings::class,
    CertificateSettingsPage::class,
]);

it('saves the school EIIN number and prints it as an EIIN line', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    expect(SchoolSetting::eiinLine())->toBe('');

    Livewire::test(InstituteProfileSettings::class)
        ->fillForm([
            'school_name' => 'Test School',
            SchoolSetting::EIIN_SETTING => ' 123456 ',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get(SchoolSetting::EIIN_SETTING))->toBe('123456')
        ->and(SchoolSetting::eiinLine())->toBe('EIIN: 123456');

    Livewire::test(InstituteProfileSettings::class)
        ->assertSchemaStateSet([SchoolSetting::EIIN_SETTING => '123456']);
});

it('shows the admit card QR code by default and lets the school turn it off', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    expect(AdmitCard::showsQrCode())->toBeTrue();

    Livewire::test(PrintDocumentSettings::class)
        ->assertSchemaStateSet([AdmitCard::SHOW_QR_SETTING => true])
        ->fillForm([
            AdmitCard::SHOW_QR_SETTING => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get(AdmitCard::SHOW_QR_SETTING))->toBe('0')
        ->and(AdmitCard::showsQrCode())->toBeFalse();
});

it('shows the marksheet QR code by default and lets the school turn it off', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    expect(Marksheet::showsQrCode())->toBeTrue();

    Livewire::test(MarksheetSettings::class)
        ->assertSchemaStateSet([Marksheet::SHOW_QR_SETTING => true])
        ->fillForm([
            Marksheet::SHOW_QR_SETTING => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get(Marksheet::SHOW_QR_SETTING))->toBe('0')
        ->and(Marksheet::showsQrCode())->toBeFalse();
});

it('shows the rank and a 64mm title box by default and lets the school change both', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(MarksheetSettings::class)
        ->assertSchemaStateSet([
            Marksheet::SHOW_RANK_SETTING => true,
            Marksheet::TITLE_WIDTH_SETTING => Marksheet::DEFAULT_TITLE_WIDTH,
        ])
        ->fillForm([
            Marksheet::SHOW_RANK_SETTING => false,
            Marksheet::TITLE_WIDTH_SETTING => 90,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Marksheet::showsRank())->toBeFalse()
        ->and(Marksheet::titleWidth())->toBe(90);
});

it('shows failed students\' ranks by default and lets the school hide them', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(MarksheetSettings::class)
        ->assertSchemaStateSet([
            Marksheet::HIDE_FAILED_RANK_SETTING => false,
        ])
        ->fillForm([
            Marksheet::HIDE_FAILED_RANK_SETTING => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Marksheet::hidesFailedStudentsRank())->toBeTrue()
        ->and(Marksheet::showsRank())->toBeTrue();
});

it('refuses a marksheet title width outside the allowed range', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(MarksheetSettings::class)
        ->fillForm([
            Marksheet::TITLE_WIDTH_SETTING => 300,
        ])
        ->call('save')
        ->assertHasFormErrors([Marksheet::TITLE_WIDTH_SETTING => 'max']);
});

it('defaults the college session start month to July and saves a new one', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(SessionWorkingDaysSettings::class)
        ->assertSchemaStateSet([AcademicSession::COLLEGE_START_MONTH_SETTING => 7])
        ->fillForm([
            AcademicSession::COLLEGE_START_MONTH_SETTING => 6,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get(AcademicSession::COLLEGE_START_MONTH_SETTING))->toBe('6')
        ->and(AcademicSession::collegeStartMonth())->toBe(6);
});

it('rejects an EIIN number that is not digits only', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(InstituteProfileSettings::class)
        ->fillForm([
            'school_name' => 'Test School',
            SchoolSetting::EIIN_SETTING => '12AB',
        ])
        ->call('save')
        ->assertHasFormErrors([SchoolSetting::EIIN_SETTING => 'regex'])
        ->assertNotNotified();
});

it('saves the বাংলা school name and address and prints them only in বাংলা documents', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(InstituteProfileSettings::class)
        ->fillForm([
            'school_name' => 'Test School',
            'school_address' => 'Dhaka',
            SchoolSetting::SCHOOL_NAME_BN_SETTING => ' টেস্ট স্কুল ',
            SchoolSetting::SCHOOL_ADDRESS_BN_SETTING => 'ঢাকা',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get(SchoolSetting::SCHOOL_NAME_BN_SETTING))->toBe('টেস্ট স্কুল')
        ->and(SchoolSetting::schoolName())->toBe('Test School')
        ->and(SchoolSetting::schoolAddress())->toBe('Dhaka')
        ->and(DocumentLocale::using('bn', fn (): string => SchoolSetting::schoolName()))->toBe('টেস্ট স্কুল')
        ->and(DocumentLocale::using('bn', fn (): string => SchoolSetting::schoolAddress()))->toBe('ঢাকা');

    Livewire::test(InstituteProfileSettings::class)
        ->assertSchemaStateSet([
            SchoolSetting::SCHOOL_NAME_BN_SETTING => 'টেস্ট স্কুল',
            SchoolSetting::SCHOOL_ADDRESS_BN_SETTING => 'ঢাকা',
        ]);
});

it('falls back to the english school name and address in বাংলা when no বাংলা ones are set', function () {
    SchoolSetting::set('school_name', 'Test School');
    SchoolSetting::set('school_address', 'Dhaka');

    expect(DocumentLocale::using('bn', fn (): string => SchoolSetting::schoolName()))->toBe('Test School')
        ->and(DocumentLocale::using('bn', fn (): string => SchoolSetting::schoolAddress()))->toBe('Dhaka');
});

it('shows the result publish date by default and lets the school turn it off', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    test()->actingAs($admin);

    Livewire::test(ResultSettings::class)
        ->assertSchemaStateSet([Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING => true])
        ->fillForm([
            Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Exam::showsResultPublishedDate())->toBeFalse();
});

it('downloads the saved logo, seal and signature, even with view permission only', function (string $setting, string $fileName) {
    Storage::fake('public');
    Storage::disk('public')->put('school-settings/documents/01abc.png', 'saved-image');
    SchoolSetting::set($setting, 'school-settings/documents/01abc.png');
    test()->actingAs(settingsViewer());

    Livewire::test(BrandingSettings::class)
        ->callAction(TestAction::make('download')->schemaComponent($setting))
        ->assertFileDownloaded($fileName, 'saved-image');
})->with([
    ['school_logo', 'institute-logo.png'],
    ['school_seal', 'institute-seal-stamp.png'],
    ['principal_signature', 'head-signatorys-signature.png'],
]);

it('hides the download button when no image is saved or its file is missing', function (string $path) {
    Storage::fake('public');
    SchoolSetting::set('school_logo', $path);
    test()->actingAs(settingsViewer());

    Livewire::test(BrandingSettings::class)
        ->assertActionDoesNotExist(TestAction::make('download')->schemaComponent('school_logo'));
})->with(['', 'school-settings/documents/missing.png']);
