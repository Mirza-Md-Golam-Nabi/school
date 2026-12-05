<?php

namespace App\Actions;

use App\Models\StaffProfile;

/**
 * Puts a staff member's login back to the default password. Staff never
 * verify an email address, so an admin resets a forgotten password here.
 */
class ResetStaffPasswordAction
{
    public const DEFAULT_PASSWORD = ResetStudentPasswordAction::DEFAULT_PASSWORD;

    public function handle(StaffProfile $profile): void
    {
        $profile->user->update([
            'password' => self::DEFAULT_PASSWORD,
        ]);
    }
}
