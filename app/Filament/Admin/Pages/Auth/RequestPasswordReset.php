<?php

namespace App\Filament\Admin\Pages\Auth;

use App\Enums\UserType;
use App\Models\User;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    /**
     * Staff never verify an email, so no reset link is mailed to them - an
     * admin resets a staff password from the staff profile instead.
     */
    public function request(): void
    {
        $email = $this->form->getState()['email'] ?? null;

        $isStaff = filled($email) && User::query()
            ->where('email', $email)
            ->where('user_type', UserType::Staff)
            ->exists();

        if ($isStaff) {
            Notification::make()
                ->title('Staff-দের password এখান থেকে reset করা যায় না')
                ->body('Password reset করতে admin-এর সাথে যোগাযোগ করুন।')
                ->warning()
                ->send();

            return;
        }

        parent::request();
    }
}
