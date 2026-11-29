<?php

namespace App\Filament\Resources\StudentProfiles\Concerns;

use App\Actions\ResetStudentPasswordAction;
use App\Models\StudentProfile;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

trait HasResetPasswordAction
{
    public function resetPasswordAction(string $color = 'danger'): Action
    {
        return Action::make('resetPassword')
            ->label('Reset Password')
            ->icon('heroicon-o-key')
            ->color($color)
            ->requiresConfirmation()
            ->modalHeading('Password Reset করবেন?')
            ->modalDescription('Password ডিফল্ট মানে ফিরিয়ে দেওয়া হবে এবং Recovery PIN মুছে যাবে। Student এরপর ডিফল্ট password দিয়ে login করতে পারবে।')
            ->action(function (): void {
                /** @var StudentProfile $profile */
                $profile = $this->getRecord();

                app(ResetStudentPasswordAction::class)->handle($profile);

                Notification::make()
                    ->title('Password reset হয়েছে')
                    ->body('Default password: '.ResetStudentPasswordAction::DEFAULT_PASSWORD)
                    ->success()
                    ->send();
            });
    }
}
