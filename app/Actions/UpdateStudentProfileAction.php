<?php

namespace App\Actions;

use App\Enums\AddressType;
use App\Models\StudentProfile;

class UpdateStudentProfileAction
{
    public function handle(StudentProfile $profile, array $data): StudentProfile
    {
        // Email is system-generated and read-only - never accept updates to it here.
        $userData = [
            'name' => CreateStudentProfileAction::displayName($data),
        ];

        if (filled($data['password'] ?? null)) {
            $userData['password'] = $data['password'];
        }

        $profile->user->update($userData);

        $profile->update(CreateStudentProfileAction::profileData($data));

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

        $this->saveOptionalSubjects($profile, $data);

        return $profile;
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
}
