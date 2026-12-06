<?php

namespace Database\Seeders;

use App\Models\Classes;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TeacherSubjectSeeder extends Seeder
{
    /**
     * Run the database seeds. One transaction for every insert - SQLite
     * otherwise commits (and syncs to disk) after each of the ~1,250 rows.
     */
    public function run(): void
    {
        $sessionYear = (int) now()->format('Y');
        $teachers = TeacherProfile::all();
        $subjects = Subject::all();
        $classes = Classes::with('sections')->active()->orderBy('order')->get();

        $assigned = TeacherSubject::query()
            ->where('session_year', $sessionYear)
            ->get(['subject_id', 'class_id', 'section_id'])
            ->mapWithKeys(fn (TeacherSubject $teacherSubject): array => [
                self::assignmentKey($teacherSubject->subject_id, $teacherSubject->class_id, $teacherSubject->section_id) => true,
            ])
            ->all();

        DB::transaction(function () use ($classes, $subjects, $teachers, $sessionYear, $assigned): void {
            foreach ($classes as $class) {
                $sections = $class->sections->isNotEmpty() ? $class->sections : collect([null]);

                foreach ($subjects as $subject) {
                    foreach ($sections as $section) {
                        if (isset($assigned[self::assignmentKey($subject->id, $class->id, $section?->id)])) {
                            continue;
                        }

                        $this->assignTeacher($teachers, $subject->id, $class->id, $section?->id, $sessionYear);
                    }
                }
            }
        });
    }

    private static function assignmentKey(int $subjectId, int $classId, ?int $sectionId): string
    {
        return "{$subjectId}-{$classId}-".($sectionId ?? 'none');
    }

    /**
     * @param  Collection<int, TeacherProfile>  $teachers
     */
    private function assignTeacher(
        Collection $teachers,
        int $subjectId,
        int $classId,
        ?int $sectionId,
        int $sessionYear
    ): void {
        TeacherSubject::create([
            'teacher_id' => $teachers->random()->id,
            'subject_id' => $subjectId,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'session_year' => $sessionYear,
        ]);
    }
}
