<?php

namespace App\Actions;

use App\Enums\AddressType;
use App\Models\StaffProfile;
use Illuminate\Support\Arr;

class UpdateStaffProfileAction
{
    /**
     * Optional details that live on the staff member's user account. One left
     * out of the data stays as it is; one sent blank is cleared.
     *
     * @var array<int, string>
     */
    public const ACCOUNT_FIELDS = ['phone', 'avatar', 'signature'];

    public function handle(StaffProfile $profile, array $data): StaffProfile
    {
        $userData = [
            'name' => $data['name'],
            'email' => $data['email'],
        ];

        if (filled($data['password'] ?? null)) {
            $userData['password'] = $data['password'];
        }

        foreach (Arr::only($data, self::ACCOUNT_FIELDS) as $field => $value) {
            $userData[$field] = filled($value) ? $value : null;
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
            'joining_date' => $data['joining_date'] ?? null,
            'status' => $data['status'] ?? null,
        ]);

        $this->syncAddresses($profile, $data);

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function syncAddresses(StaffProfile $profile, array $data): void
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
