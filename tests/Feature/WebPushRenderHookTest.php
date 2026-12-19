<?php

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('renders the webpush subscribe script for an authenticated admin', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    test()->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('serviceWorker', false)
        ->assertSee('/push-subscriptions', false);
});

it('does not render the webpush subscribe script for a guest on the login page', function () {
    // The login page does register the service worker - for the PWA install
    // button (PwaInstallTest) - so check for markers only the push script has.
    test()->get('/admin/login')
        ->assertOk()
        ->assertDontSee('/push-subscriptions', false)
        ->assertDontSee('PushManager', false);
});

it('asks students and teachers to turn on notifications with a daily popup and a bar that stays', function (UserType $type, string $panel) {
    Role::firstOrCreate(['name' => $type->roleName(), 'guard_name' => 'web']);
    $user = User::factory()->create(['user_type' => $type, 'is_active' => true, 'must_change_password' => false]);
    $user->assignRole($type->roleName());

    test()->actingAs($user)
        ->get("/{$panel}")
        ->assertOk()
        ->assertSee('class="push-bar"', false)
        ->assertSee('<dialog class="push-dialog"', false)
        ->assertSee('const hasPopup = true;', false)
        ->assertDontSee('class="push-btn" data-push-later', false);
})->with([
    'student' => [UserType::Student, 'student'],
    'teacher' => [UserType::Teacher, 'teacher'],
]);

it('gives admins only the bar, which they can put off', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));

    test()->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('class="push-bar"', false)
        ->assertSee('const hasPopup = false;', false)
        ->assertSee('class="push-btn" data-push-later', false);
});
