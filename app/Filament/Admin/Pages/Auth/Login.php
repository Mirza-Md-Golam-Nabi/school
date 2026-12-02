<?php

namespace App\Filament\Admin\Pages\Auth;

use App\Models\StaffProfile;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();

        $user = User::where('email', $data['email'])->first();

        if ($user && ! $user->isActive()) {
            throw ValidationException::withMessages([
                'data.email' => 'Your account is inactive. Please contact support.',
            ]);
        }

        return parent::authenticate();
    }

    public function mount(): void
    {
        parent::mount();

        // "Remember me" starts ticked so users on their own device stay logged in.
        // A link from the ID card's QR carries the card token, so the email is
        // already typed in and the user only enters the password.
        $emailFromCard = StaffProfile::loginIdentifierForIdCardToken(request()->query('card'));

        $this->form->fill(app()->isLocal() && $emailFromCard === null
            ? [
                'email' => 'super_admin@school.com',
                'password' => 'password',
                'remember' => true,
            ]
            : ['email' => $emailFromCard, 'remember' => true]);
    }
}
