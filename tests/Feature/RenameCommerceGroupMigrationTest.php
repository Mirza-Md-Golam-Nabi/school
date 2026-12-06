<?php

use App\Models\Group;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function renameCommerceGroupMigration(): Migration
{
    return require database_path('migrations/2026_12_06_115019_rename_commerce_group_to_business_studies.php');
}

it('renames the existing commerce group to business studies, keeping its id', function () {
    $group = Group::create(['name' => 'Commerce', 'name_bn' => 'ব্যবসায় শিক্ষা', 'is_active' => true]);

    renameCommerceGroupMigration()->up();

    expect($group->fresh()->name)->toBe('Business Studies')
        ->and(Group::where('name', 'Commerce')->exists())->toBeFalse();
});

it('leaves the commerce group alone when a business studies group already exists', function () {
    Group::create(['name' => 'Business Studies', 'is_active' => true]);
    $commerce = Group::create(['name' => 'Commerce', 'is_active' => true]);

    renameCommerceGroupMigration()->up();

    expect($commerce->fresh()->name)->toBe('Commerce')
        ->and(Group::where('name', 'Business Studies')->count())->toBe(1);
});

it('renames business studies back to commerce on rollback', function () {
    $group = Group::create(['name' => 'Business Studies', 'is_active' => true]);

    renameCommerceGroupMigration()->down();

    expect($group->fresh()->name)->toBe('Commerce');
});
