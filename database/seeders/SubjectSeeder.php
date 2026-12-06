<?php

namespace Database\Seeders;

use App\Models\Subject;
use App\Support\SubjectDefinitions;
use Illuminate\Database\Seeder;

class SubjectSeeder extends Seeder
{
    /**
     * Every subject across all levels (primary/secondary/college), deduped
     * by name — subjects like Bangla or Physics appear in more than one
     * level's list but must resolve to a single Subject record.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function subjects(): array
    {
        return collect([
            ...SubjectDefinitions::primary(),
            ...SubjectDefinitions::secondary(),
            ...SubjectDefinitions::college(),
        ])
            ->unique('name')
            ->values()
            ->all();
    }

    /**
     * A paper's main subject (`paper_of`) is listed before the paper, so it
     * already exists when the paper is created.
     */
    public function run(): void
    {
        foreach (self::subjects() as $index => $subject) {
            Subject::firstOrCreate(
                ['name' => $subject['name']],
                [
                    // Normally set by Subject's `creating` event, which DatabaseSeeder's
                    // WithoutModelEvents switches off.
                    'sort_order' => $index + 1,
                    'name_bn' => $subject['name_bn'] ?? null,
                    'code' => $subject['code'] ?? null,
                    'parent_subject_id' => isset($subject['paper_of'])
                        ? Subject::where('name', $subject['paper_of'])->value('id')
                        : null,
                    'has_mcq' => $subject['has_mcq'] ?? true,
                    'has_written' => $subject['has_written'] ?? true,
                    'has_practical' => $subject['has_practical'] ?? false,
                    'is_active' => true,
                ]
            );
        }
    }
}
