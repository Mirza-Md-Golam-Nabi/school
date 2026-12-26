<?php

namespace App\Actions;

use App\Enums\AddressType;
use App\Models\TeacherProfile;

class UpdateTeacherProfileAction
{
    public function handle(TeacherProfile $profile, array $data): TeacherProfile
    {
        $userData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => filled($data['phone'] ?? null) ? $data['phone'] : null,
        ];

        if (filled($data['password'] ?? null)) {
            $userData['password'] = $data['password'];
        }

        // Left out (e.g. by the spreadsheet import), the photo stays as it is.
        if (array_key_exists('avatar', $data)) {
            $userData['avatar'] = filled($data['avatar']) ? $data['avatar'] : null;
        }

        $profile->user->fill($userData);
        $photoChanged = $profile->user->isDirty('avatar');
        $profile->user->save();

        $profile->update([
            // A new photo has a different shape, so the old placement no longer fits it.
            ...($photoChanged ? ['id_card_photo_position' => null] : []),
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'blood_group' => $data['blood_group'] ?? null,
            'religion' => $data['religion'] ?? null,
            'nationality' => $data['nationality'] ?? 'Bangladeshi',
            'designation' => $data['designation'] ?? null,
            'department' => $data['department'] ?? null,
            'qualification' => $data['qualification'] ?? null,
            'signature' => $data['signature'] ?? null,
            'joining_date' => $data['joining_date'] ?? null,
            'status' => $data['status'] ?? null,
        ]);

        $this->syncAddresses($profile, $data);

        return $profile;
    }

    /**
     * পুরোনো ঠিকানা মুছে present (আর আলাদা হলে permanent) ঠিকানা নতুন করে সেভ করে।
     *
     * @param  array<string, mixed>  $data
     */
    public function syncAddresses(TeacherProfile $profile, array $data): void
    {
        $isSame = (bool) ($data['same_address'] ?? false);

        $profile->addresses()->delete();

        $profile->addresses()->create([
            'type' => AddressType::Present,
            'address' => $data['present_address'],
            'is_same' => $isSame,
        ]);

        if (! $isSame) {
            $profile->addresses()->create([
                'type' => AddressType::Permanent,
                'address' => $data['permanent_address'],
                'is_same' => false,
            ]);
        }
    }
}
