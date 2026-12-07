<?php

namespace App\Console\Commands;

use App\Enums\BatchYear;
use App\Enums\ClassLevel;
use App\Models\Classes;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use App\Support\AcademicSession;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('students:fill-batch-session {--dry-run : Only show what would be filled, save nothing}')]
#[Description('Fills the fixed SSC/HSC batch session of Class 9-12 students from their session year - for data entered before batch sessions existed. Already filled students are never changed.')]
class FillBatchSession extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('Dry run - nothing will be saved.');
        }

        $classes = Classes::withTrashed()->orderBy('order')->get()->keyBy('id');

        $this->markBatchClasses($classes, $dryRun);
        $batchClasses = $classes->filter(fn (Classes $class): bool => $class->hasBatchSession());

        if ($batchClasses->isEmpty()) {
            $this->warn('No class has a Batch Session set - set it on Class 9-12 (Classes → Edit → Batch Session) and run again.');

            return self::SUCCESS;
        }

        $students = StudentProfile::withTrashed()
            ->whereNull('batch_session_year')
            ->whereNotNull('session_year')
            ->whereIn('current_class_id', $batchClasses->keys())
            ->get();

        $histories = StudentClassHistory::query()
            ->whereIn('student_id', $students->modelKeys())
            ->get()
            ->groupBy('student_id');

        $summary = [];

        DB::transaction(function () use ($students, $classes, $histories, $dryRun, &$summary): void {
            foreach ($students as $student) {
                $class = $classes->get($student->current_class_id);
                $batchSession = $this->batchSessionFor($student, $class, $histories->get($student->id) ?? new Collection, $classes);

                $key = $class->name.'|'.$batchSession;
                $summary[$key] ??= [$class->name, AcademicSession::batchLabel($batchSession), 0];
                $summary[$key][2]++;

                if (! $dryRun) {
                    $student->forceFill(['batch_session_year' => $batchSession])->saveQuietly();
                }
            }
        });

        if ($summary === []) {
            $this->info('Every Class 9-12 student already has a batch session - nothing to fill.');

            return self::SUCCESS;
        }

        $this->table(['Class', 'Batch Session', 'Students'], array_values($summary));
        $this->info(($dryRun ? 'Would fill' : 'Filled')." the batch session of {$students->count()} student(s).");

        return self::SUCCESS;
    }

    /**
     * When no class has a Batch Session yet (a school set up before the
     * setting existed), marks the stages' classes by level and order: the
     * first two group classes of the secondary level (Class 9, 10) and the
     * first two college classes (Class 11, 12). Admins can change it later.
     */
    /**
     * @param  Collection<int, Classes>  $classes
     */
    private function markBatchClasses(Collection $classes, bool $dryRun): void
    {
        if ($classes->contains(fn (Classes $class): bool => $class->hasBatchSession())) {
            return;
        }

        $stages = [
            $classes->filter(fn (Classes $class): bool => $class->level === ClassLevel::Secondary && $class->has_group)->take(2),
            $classes->filter(fn (Classes $class): bool => $class->level === ClassLevel::College)->take(2),
        ];

        foreach ($stages as $stageClasses) {
            foreach ($stageClasses->values() as $index => $class) {
                $batchYear = $index === 0 ? BatchYear::First : BatchYear::Second;

                $this->line("  {$class->name}: Batch Session → {$batchYear->getLabel()}");

                if (! $dryRun) {
                    $class->update(['batch_year' => $batchYear]);
                } else {
                    $class->batch_year = $batchYear;
                }
            }
        }
    }

    /**
     * The session the student entered the stage in: the earliest year they
     * were in the stage's first-year class (a repeater keeps that batch),
     * else the regular batch of their current academic year.
     *
     * @param  Collection<int, StudentClassHistory>  $histories
     * @param  Collection<int, Classes>  $classes
     */
    private function batchSessionFor(StudentProfile $student, Classes $class, Collection $histories, Collection $classes): int
    {
        $firstYearSession = $histories
            ->filter(function (StudentClassHistory $history) use ($class, $classes): bool {
                $historyClass = $classes->get($history->class_id);

                return $historyClass?->batch_year === BatchYear::First
                    && $historyClass->level === $class->level
                    && $historyClass->order <= $class->order;
            })
            ->min('session_year');

        return $firstYearSession !== null
            ? (int) $firstYearSession
            : $class->batchSessionForAcademicYear($student->session_year);
    }
}
