<?php

use App\Models\Group;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The Commerce group is now called Business Studies (ব্যবসায় শিক্ষা). Groups
     * are found by name, so the existing row is renamed instead of a new one
     * being created. Skipped when a Business Studies group already exists.
     */
    public function up(): void
    {
        $this->renameGroup(from: 'Commerce', to: 'Business Studies');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->renameGroup(from: 'Business Studies', to: 'Commerce');
    }

    private function renameGroup(string $from, string $to): void
    {
        if (Group::withTrashed()->where('name', $to)->exists()) {
            return;
        }

        Group::withTrashed()
            ->where('name', $from)
            ->toBase()
            ->update(['name' => $to]);
    }
};
