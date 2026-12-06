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
     * level's list but must resolve to a single Subject record. The earlier
     * level's entry wins, but a `paper_of` from a later level is kept
     * (Bangla 1st Paper is a plain secondary subject, a Bangla paper in college).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function subjects(): array
    {
        $subjects = collect([
            ...SubjectDefinitions::primary(),
            ...SubjectDefinitions::secondary(),
            ...SubjectDefinitions::college(),
        ]);

        $paperOf = $subjects
            ->filter(fn (array $subject): bool => isset($subject['paper_of']))
            ->pluck('paper_of', 'name');

        return $subjects
            ->unique('name')
            ->map(fn (array $subject): array => $paperOf->has($subject['name'])
                ? [...$subject, 'paper_of' => $paperOf->get($subject['name'])]
                : $subject)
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

        $this->linkPapersToMainSubjects();
    }

    /**
     * A paper seeded on an earlier run (or by `create:subject --secondary`)
     * with a blank "Paper Of" gets its main subject; one already set is kept.
     */
    private function linkPapersToMainSubjects(): void
    {
        $mainSubjectIds = Subject::pluck('id', 'name');

        foreach (self::subjects() as $subject) {
            $mainSubjectId = isset($subject['paper_of']) ? $mainSubjectIds->get($subject['paper_of']) : null;

            if ($mainSubjectId === null) {
                continue;
            }

            Subject::query()
                ->where('name', $subject['name'])
                ->whereNull('parent_subject_id')
                ->whereKeyNot($mainSubjectId)
                ->update(['parent_subject_id' => $mainSubjectId]);
        }
    }
}
