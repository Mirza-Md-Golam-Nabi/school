<?php

namespace Database\Seeders;

use App\Actions\SaveStudentOptionalSubjectsAction;
use App\Enums\AddressType;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\Helpers\LocationData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class StudentSeeder extends Seeder
{
    private string $hashedPassword;

    public function __construct(
        private readonly SaveStudentOptionalSubjectsAction $saveStudentOptionalSubjects,
    ) {}

    /** @var array<int, string> */
    private array $maleNames = [
        'Md. Rakibul Islam', 'Md. Shakil Ahmed', 'Md. Tanvir Hasan', 'Md. Imran Hossain',
        'Md. Arafat Rahman', 'Md. Sabbir Ahmed', 'Md. Nayeem Islam', 'Md. Fahim Faisal',
        'Md. Rezaul Karim', 'Md. Shariar Kabir', 'Md. Mahmudul Hasan', 'Md. Asraful Alam',
        'Md. Jahidul Islam', 'Md. Robiul Awal', 'Md. Kamrul Hasan', 'Md. Sohel Rana',
        'Md. Nazmul Huda', 'Md. Anisur Rahman', 'Md. Golam Mostafa', 'Md. Aminul Islam',
        'Md. Habibur Rahman', 'Md. Zahidul Islam', 'Md. Mizanur Rahman', 'Md. Firoz Kabir',
        'Md. Delwar Hossain', 'Md. Shafiul Alam', 'Md. Rasel Mia', 'Md. Ibrahim Khalil',
        'Md. Foysal Ahmed', 'Md. Emran Hossain',
    ];

    /** @var array<int, string> */
    private array $femaleNames = [
        'Fatema Akter', 'Nusrat Jahan', 'Sumaiya Islam', 'Tania Sultana',
        'Marium Khatun', 'Jannatul Ferdous', 'Rima Akter', 'Sabrina Yasmin',
        'Nasrin Sultana', 'Shirin Akter', 'Rehana Parvin', 'Salma Khatun',
        'Sultana Razia', 'Ayesha Siddika', 'Rupa Akter', 'Rina Khatun',
        'Farzana Yeasmin', 'Tahmina Akter', 'Kohinoor Khatun', 'Shahana Parvin',
        'Mahmuda Khatun', 'Shabnam Sultana', 'Taslima Khatun', 'Rowshan Ara',
        'Afsana Mimi', 'Sharmin Sultana', 'Lubna Yasmin', 'Nazma Khatun',
        'Ismat Ara', 'Tasnim Jahan',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->hashedPassword = Hash::make('password');

        DB::transaction(function () {
            $classes = Classes::with(['sections', 'groups'])
                ->active()
                ->orderBy('order')
                ->get();

            $email = UserType::Student->value.'@school.com';
            $user = User::where('email', $email)->first();

            if ($user) {
                $this->createStudentProfile($user);
            }

            foreach ($classes as $class) {
                // A class seeded on an earlier run keeps its students - otherwise a new random
                // count would add more students (and change exam results) on every re-run.
                // A class filled by another seeder (Class 11-12 from Students\*StudentSeeder) gets no random students.
                if (User::where('email', 'like', sprintf('class_%02d_%%@school.com', $class->order))->exists()
                    || $this->hasOtherStudents($class, $user)) {
                    continue;
                }

                $studentCount = fake()->numberBetween(5, 10);

                // College (Class 11-12) session starts mid-year, so it can differ from the school session.
                $sessionYear = $class->currentSessionYear();

                for ($rollNo = 1; $rollNo <= $studentCount; $rollNo++) {
                    $this->createStudent($class, $rollNo, $sessionYear);
                }
            }
        });
    }

    /**
     * Whether the class already has students besides the demo student account.
     */
    private function hasOtherStudents(Classes $class, ?User $demoStudent): bool
    {
        return StudentProfile::query()
            ->where('current_class_id', $class->id)
            ->when($demoStudent, fn ($query) => $query->where('user_id', '!=', $demoStudent->id))
            ->exists();
    }

    private function createStudentProfile(User $user): void
    {
        if ($user->studentProfile) {
            return;
        }

        $firstClass = Classes::active()->orderBy('order')->first();

        $profile = $user->studentProfile()->create([
            'roll_no' => 20,
            'current_class_id' => $firstClass?->id,
            'session_year' => $firstClass?->currentSessionYear() ?? (int) now()->format('Y'),
            'gender' => Gender::Male,
        ]);

        $this->ensureStudentIdNo($profile);
    }

    /**
     * The Student ID (used to log in) is normally set by StudentProfile's
     * `created` event, which DatabaseSeeder's WithoutModelEvents switches off.
     */
    private function ensureStudentIdNo(StudentProfile $profile): void
    {
        if (blank($profile->student_id_no)) {
            $profile->forceFill(['student_id_no' => StudentProfile::makeStudentIdNo($profile->id)])->saveQuietly();
        }
    }

    private function createStudent(Classes $class, int $rollNo, int $sessionYear): void
    {
        $isMale = fake()->boolean();
        $name = $isMale
            ? fake()->randomElement($this->maleNames)
            : fake()->randomElement($this->femaleNames);

        $email = sprintf('class_%02d_%02d@school.com', $class->order, $rollNo);

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'email_verified_at' => now(),
                'password' => $this->hashedPassword,
                'user_type' => UserType::Student,
                'is_active' => true,
            ]
        );

        if (! $user->hasRole('student')) {
            $user->assignRole('student');
        }

        if ($user->studentProfile) {
            return;
        }

        $profile = $user->studentProfile()->create([
            'roll_no' => $rollNo,
            'current_class_id' => $class->id,
            'current_section_id' => $class->sections->isNotEmpty() ? $class->sections->random()->id : null,
            // Groups in turn by roll (not at random), so every group of the class gets students.
            'current_group_id' => $class->groups->isNotEmpty() ? $class->groups->values()->get(($rollNo - 1) % $class->groups->count())->id : null,
            'session_year' => $sessionYear,
            'gender' => $isMale ? Gender::Male : Gender::Female,
            'nationality' => 'Bangladeshi',
            'status' => StudentStatus::Active,
        ]);

        $this->ensureStudentIdNo($profile);
        $this->assignOptionalSubjects($profile, $class);

        $isSameAddress = fake()->boolean(70);

        $profile->addresses()->create([
            'type' => AddressType::Present,
            'address' => $this->randomAddress(),
            'is_same' => $isSameAddress,
        ]);

        if (! $isSameAddress) {
            $profile->addresses()->create([
                'type' => AddressType::Permanent,
                'address' => $this->randomAddress(),
                'is_same' => false,
            ]);
        }
    }

    /**
     * A grouped class's student (Class 9-12) picks as many main optional
     * subjects as their class + group requires (Main Subject Count - e.g.
     * HSC Humanities 3) from the group's main list, and one 4th subject from
     * the 4th list - the same lists the student profile form, Excel import
     * and promotion use, so a Science-only subject never ends up with a
     * Business Studies/Humanities student. A group with no main list (SSC Business Studies/
     * Humanities) only gets the 4th subject.
     */
    private function assignOptionalSubjects(StudentProfile $profile, Classes $class): void
    {
        $groupId = $profile->current_group_id ? (int) $profile->current_group_id : null;

        if (! $groupId) {
            return;
        }

        $mainOptions = ClassGroupSubject::mainOptionalSubjectOptions($class->id, $groupId)->keys();
        $mainCount = min(ClassGroup::mainOptionalCount($class->id, $groupId), $mainOptions->count());
        $mainSubjectIds = $mainCount > 0 ? $mainOptions->random($mainCount)->values()->all() : [];

        $extraOptions = ClassGroupSubject::extraOptionalSubjectOptions($class->id, $groupId)->keys()->diff($mainSubjectIds);
        $extraSubjectId = $extraOptions->isNotEmpty() ? $extraOptions->random() : null;

        if ($mainSubjectIds === [] && $extraSubjectId === null) {
            return;
        }

        $this->saveStudentOptionalSubjects->handle($profile, $class->id, $groupId, $mainSubjectIds, $extraSubjectId);
    }

    private function randomAddress(): string
    {
        return sprintf(
            'House #%d, Road #%d, %s, %s',
            fake()->numberBetween(1, 50),
            fake()->numberBetween(1, 20),
            fake()->randomElement(LocationData::areas()),
            fake()->randomElement(LocationData::districts())
        );
    }
}
