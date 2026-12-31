<?php

namespace App\Actions;

use App\Enums\AddressType;
use App\Enums\UserType;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateStudentProfileAction
{
    /**
     * @param  string|null  $hashedPassword  An already-hashed default password to store
     *                                       instead of hashing "password" again - bulk
     *                                       callers hash it once and pass it to every call.
     */
    public function handle(array $data, ?string $hashedPassword = null): StudentProfile
    {
        $password = $hashedPassword ?? 'password';

        return DB::transaction(function () use ($data, $password) {
            $birthCertificateNo = $data['birth_certificate_no'] ?? null;

            $existingProfile = filled($birthCertificateNo)
                ? StudentProfile::where('birth_certificate_no', $birthCertificateNo)->first()
                : null;

            if ($existingProfile) {
                return $this->replaceExistingProfile($existingProfile, $data, $password);
            }

            // Students log in with their Student ID; the email is only an internal unique
            // value. It depends on the student_profiles primary key, which only exists after
            // the profile row is inserted - so the user is created with a placeholder first.
            $user = User::create([
                'name' => $this->displayName($data),
                'email' => sprintf('pending-%s@placeholder.internal', Str::uuid()),
                'password' => $password,
                'user_type' => UserType::Student,
                'is_active' => true,
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);

            $user->assignRole('student');
            event(new Registered($user));

            $profile = $user->studentProfile()->create(self::profileData($data));

            $user->update(['email' => sprintf('std%05d@school.com', $profile->id)]);

            $this->saveAddresses($profile, $data);
            $this->saveOptionalSubjects($profile, $data);

            $profile->setAttribute('generated_student_id', $profile->student_id_no);
            $profile->setAttribute('generated_password', 'password');

            return $profile;
        });
    }

    /**
     * A birth certificate number matching an existing profile means this is the
     * same real student re-enrolling, not a new admission - update that profile
     * (and its user's name) in place instead of creating a duplicate account,
     * keeping the existing Student ID rather than generating a new one. The
     * password is reset to the default and must be changed again on next
     * login, the same as the "Reset Password" action on the edit page.
     */
    private function replaceExistingProfile(StudentProfile $existingProfile, array $data, string $password): StudentProfile
    {
        $existingProfile->user?->update([
            'name' => $this->displayName($data),
            'password' => $password,
            'must_change_password' => true,
            'pin' => null,
        ]);
        $existingProfile->update(self::profileData($data));

        $this->saveAddresses($existingProfile, $data);
        $this->saveOptionalSubjects($existingProfile, $data);

        $existingProfile->setAttribute('generated_student_id', $existingProfile->idCardNumber());
        $existingProfile->setAttribute('generated_password', 'password');

        return $existingProfile;
    }

    /**
     * Excel-এর update ফাইল থেকে একজন বিদ্যমান student-এর তথ্য বদলায়। password, PIN,
     * ছবি আর status যেমন ছিল তেমনই থাকে; roll, class, section ও session দিয়ে student
     * চেনা হয় বলে সেগুলোও বদলায় না। খালি মান মানে সেই তথ্য মুছে ফেলা।
     *
     * @param  array<string, mixed>  $data
     */
    public function updateFromSpreadsheet(StudentProfile $profile, array $data): StudentProfile
    {
        return DB::transaction(function () use ($profile, $data): StudentProfile {
            $profile->user?->update(['name' => self::displayName($data)]);

            $profile->update(Arr::except(self::profileData($data), [
                'photo', 'father_photo', 'mother_photo', 'guardian_photo', 'status',
                'roll_no', 'current_class_id', 'current_section_id', 'session_year', 'batch_session_year',
            ]));

            $data['current_class_id'] = $profile->current_class_id;

            $this->saveAddresses($profile, $data);
            $this->saveOptionalSubjects($profile, $data);

            return $profile;
        });
    }

    private function saveAddresses(StudentProfile $profile, array $data): void
    {
        $isSame = (bool) ($data['same_address'] ?? false);

        $profile->addresses()->delete();

        if (filled($data['present_address'] ?? null)) {
            $profile->addresses()->create([
                'type' => AddressType::Present,
                'address' => $data['present_address'],
                'is_same' => $isSame,
            ]);
        }

        if (! $isSame && filled($data['permanent_address'] ?? null)) {
            $profile->addresses()->create([
                'type' => AddressType::Permanent,
                'address' => $data['permanent_address'],
                'is_same' => false,
            ]);
        }
    }

    /**
     * Persist this student's main (one or more) / extra optional subject choices for their
     * current class. Group ছাড়া বা group সিলেক্ট না থাকলে আগের কোনো
     * selection থাকলে মুছে ফেলা হয় (আর প্রযোজ্য নয়)।
     */
    private function saveOptionalSubjects(StudentProfile $profile, array $data): void
    {
        $classId = $data['current_class_id'] ?? null;
        $groupId = $data['current_group_id'] ?? null;

        if (! $classId || ! $groupId) {
            $profile->optionalSubjects()->delete();

            return;
        }

        // অন্য কোনো (আগের) ক্লাসের জন্য নয়, শুধু বর্তমান ক্লাসের selection রাখা হবে
        $profile->optionalSubjects()->where('class_id', '!=', $classId)->delete();

        app(SaveStudentOptionalSubjectsAction::class)->handle(
            $profile,
            (int) $classId,
            (int) $groupId,
            $data['main_optional_subject_ids'] ?? null,
            $data['extra_optional_subject_id'] ?? null,
        );
    }

    /**
     * The name shown everywhere (users.name): the English name when given,
     * otherwise the Bangla name, so a student never ends up nameless.
     *
     * @param  array<string, mixed>  $data
     */
    public static function displayName(array $data): string
    {
        return filled($data['name'] ?? null) ? $data['name'] : (string) $data['name_bn'];
    }

    /**
     * The student_profiles columns from form or spreadsheet data. A parent's
     * name missing from $data is left out rather than cleared, so an Excel
     * file made before the Bangla name columns existed never wipes those names.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function profileData(array $data): array
    {
        return [
            'name_bn' => $data['name_bn'] ?? null,
            'photo' => $data['photo'] ?? null,
            'roll_no' => $data['roll_no'] ?? null,
            'registration_no' => $data['registration_no'] ?? null,
            'birth_certificate_no' => $data['birth_certificate_no'] ?? null,
            'current_class_id' => $data['current_class_id'] ?? null,
            'current_section_id' => $data['current_section_id'] ?? null,
            'current_group_id' => $data['current_group_id'] ?? null,
            'session_year' => $data['session_year'] ?? null,
            'batch_session_year' => $data['batch_session_year'] ?? null,
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'blood_group' => $data['blood_group'] ?? null,
            'religion' => $data['religion'] ?? null,
            'nationality' => $data['nationality'] ?? 'Bangladeshi',
            ...Arr::only($data, ['father_name_bn', 'father_name', 'mother_name_bn', 'mother_name']),
            'father_occupation' => $data['father_occupation'] ?? null,
            'father_photo' => $data['father_photo'] ?? null,
            'mother_occupation' => $data['mother_occupation'] ?? null,
            'mother_photo' => $data['mother_photo'] ?? null,
            'guardian_name' => $data['guardian_name'] ?? null,
            'guardian_relation' => $data['guardian_relation'] ?? null,
            'guardian_occupation' => $data['guardian_occupation'] ?? null,
            'guardian_phone' => $data['guardian_phone'] ?? null,
            'guardian_photo' => $data['guardian_photo'] ?? null,
            'admission_date' => $data['admission_date'] ?? null,
            'status' => $data['status'] ?? null,
        ];
    }
}
