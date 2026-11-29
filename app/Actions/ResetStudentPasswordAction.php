<?php

namespace App\Actions;

use App\Models\StudentProfile;

/**
 * Puts a student's login back to the default password and clears the
 * recovery PIN. Used by admins and by the class teacher alike.
 */
class ResetStudentPasswordAction
{
    public const DEFAULT_PASSWORD = 'password';

    public function handle(StudentProfile $profile): void
    {
        $profile->user->update([
            'password' => self::DEFAULT_PASSWORD,
            'pin' => null,
        ]);
    }
}
