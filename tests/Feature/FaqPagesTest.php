<?php

use App\Enums\Permissions\FaqPermission;
use App\Enums\UserType;
use App\Filament\Pages\Faqs as AdminFaqs;
use App\Filament\Teacher\Pages\Faqs as TeacherFaqs;
use App\Models\Faq;
use App\Models\Permission;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function faqUser(UserType $type, bool $canViewFaqs = false): User
{
    $user = User::factory()->create(['user_type' => $type, 'is_active' => true]);

    if ($canViewFaqs) {
        Permission::firstOrCreate(['name' => FaqPermission::VIEW_FAQS->value, 'guard_name' => 'web']);
        $user->givePermissionTo(FaqPermission::VIEW_FAQS->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    return $user;
}

beforeEach(function () {
    $this->teacherFaq = Faq::factory()->create(['question' => 'How do I enter marks?', 'category' => 'Marks']);
    $this->adminFaq = Faq::factory()->forAdmins()->create(['question' => 'How do I collect fees?', 'category' => 'Fees']);
});

it('shows admins and super-admins every FAQ without any permission', function (UserType $type) {
    Filament::setCurrentPanel('admin');
    $this->actingAs(faqUser($type));

    expect(AdminFaqs::canAccess())->toBeTrue();

    Livewire::test(AdminFaqs::class)
        ->assertSee('How do I enter marks?')
        ->assertSee('How do I collect fees?');
})->with([
    'admin' => [UserType::Admin],
    'super-admin' => [UserType::SuperAdmin],
]);

it('lets staff open the admin FAQ only with the permission', function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(faqUser(UserType::Staff));
    expect(AdminFaqs::canAccess())->toBeFalse();

    $this->actingAs(faqUser(UserType::Staff, canViewFaqs: true));
    expect(AdminFaqs::canAccess())->toBeTrue();
});

it('lets a teacher see only teacher FAQs, and only with the permission', function () {
    Filament::setCurrentPanel('teacher');

    $this->actingAs(faqUser(UserType::Teacher));
    expect(TeacherFaqs::canAccess())->toBeFalse();

    $this->actingAs(faqUser(UserType::Teacher, canViewFaqs: true));
    expect(TeacherFaqs::canAccess())->toBeTrue();

    Livewire::test(TeacherFaqs::class)
        ->assertSee('How do I enter marks?')
        ->assertDontSee('How do I collect fees?')
        ->assertDontSee('Fees');
});

it('searches and filters the questions by category', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(faqUser(UserType::Admin));

    Livewire::test(AdminFaqs::class)
        ->set('search', 'marks')
        ->assertSee('How do I enter marks?')
        ->assertDontSee('How do I collect fees?')
        ->call('clearFilters')
        ->call('filterCategory', 'Fees')
        ->assertSee('How do I collect fees?')
        ->assertDontSee('How do I enter marks?')
        ->set('search', 'nothing matches this')
        ->assertSee('কোনো প্রশ্ন মেলেনি।');
});

it('shows the answer as safe HTML', function () {
    $faq = Faq::factory()->make(['answer' => "**Step one**\n\n<script>alert(1)</script>"]);

    expect((string) $faq->answerHtml())
        ->toContain('<strong>Step one</strong>')
        ->not->toContain('<script>');
});
