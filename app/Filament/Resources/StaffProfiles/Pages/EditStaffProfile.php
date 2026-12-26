<?php

namespace App\Filament\Resources\StaffProfiles\Pages;

use App\Actions\ResetStaffPasswordAction;
use App\Actions\UpdateStaffProfileAction;
use App\Filament\Concerns\ReissuesIdCardQr;
use App\Filament\Resources\StaffProfiles\StaffProfileResource;
use App\Models\StaffProfile;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditStaffProfile extends EditRecord
{
    use ReissuesIdCardQr;

    protected static string $resource = StaffProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->resetPasswordAction(),
            $this->reissueIdCardQrAction(),
            DeleteAction::make()
                ->modalHeading(fn (StaffProfile $record): string => "Delete \"{$record->user?->name}\"?"),
            ForceDeleteAction::make()
                ->modalHeading(fn (StaffProfile $record): string => "Permanently delete \"{$record->user?->name}\"?"),
            RestoreAction::make()
                ->modalHeading(fn (StaffProfile $record): string => "Restore \"{$record->user?->name}\"?"),
        ];
    }

    /**
     * Staff never verify an email, so a forgotten password is put back to the
     * default here - only by an admin or super admin, never by another staff.
     */
    private function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Reset Password')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->visible(function (): bool {
                /** @var User|null $user */
                $user = auth()->user();

                return (bool) ($user?->isAdmin() || $user?->isSuperAdmin() || $user?->hasRole('super-admin'));
            })
            ->requiresConfirmation()
            ->modalHeading('Password Reset করবেন?')
            ->modalDescription('Password ডিফল্ট মানে ফিরিয়ে দেওয়া হবে। Staff এরপর ডিফল্ট password দিয়ে login করতে পারবে।')
            ->action(function (): void {
                /** @var StaffProfile $profile */
                $profile = $this->getRecord();

                app(ResetStaffPasswordAction::class)->handle($profile);

                Notification::make()
                    ->title('Password reset হয়েছে')
                    ->body('Default password: '.ResetStaffPasswordAction::DEFAULT_PASSWORD)
                    ->success()
                    ->send();
            });
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StaffProfile $profile */
        $profile = $this->getRecord()->loadMissing('user', 'addresses');

        $data['name'] = $profile->user?->name;
        $data['email'] = $profile->user?->email;
        $data['phone'] = $profile->user?->phone;
        $data['avatar'] = $profile->user?->avatar;
        $data['signature'] = $profile->user?->signature;

        $present = $profile->addresses->firstWhere('type', 'present');
        $permanent = $profile->addresses->firstWhere('type', 'permanent');

        $data['same_address'] = (bool) ($present?->is_same ?? false);
        $data['present_address'] = $present?->address;
        $data['permanent_address'] = $permanent?->address;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UpdateStaffProfileAction::class)->handle($record, $data);
    }
}
