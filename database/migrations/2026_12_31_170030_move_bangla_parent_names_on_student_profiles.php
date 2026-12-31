<?php

use App\Models\StudentProfile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;

return new class extends Migration
{
    private const PARENTS = ['father', 'mother'];

    /**
     * Until now one column held the name in either language. Names written in
     * Bangla letters move to the new Bangla column; the rest stay as English.
     */
    public function up(): void
    {
        $this->eachStudent(function (StudentProfile $student): void {
            foreach (self::PARENTS as $parent) {
                $name = $student->{"{$parent}_name"};

                if (blank($student->{"{$parent}_name_bn"}) && preg_match('/\p{Bengali}/u', (string) $name)) {
                    $student->forceFill(["{$parent}_name_bn" => $name, "{$parent}_name" => null]);
                }
            }
        });
    }

    /**
     * Put a Bangla name back where there is no English one, so dropping the
     * Bangla columns loses no name that was there before.
     */
    public function down(): void
    {
        $this->eachStudent(function (StudentProfile $student): void {
            foreach (self::PARENTS as $parent) {
                if (blank($student->{"{$parent}_name"})) {
                    $student->forceFill(["{$parent}_name" => $student->{"{$parent}_name_bn"}, "{$parent}_name_bn" => null]);
                }
            }
        });
    }

    /**
     * @param  callable(StudentProfile): void  $change
     */
    private function eachStudent(callable $change): void
    {
        StudentProfile::query()
            ->withTrashed()
            ->select(['id', 'father_name', 'father_name_bn', 'mother_name', 'mother_name_bn'])
            ->chunkById(500, function (Collection $students) use ($change): void {
                foreach ($students as $student) {
                    $change($student);
                    $student->saveQuietly();
                }
            });
    }
};
