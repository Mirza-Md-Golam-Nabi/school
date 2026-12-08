<?php

namespace App\Filament\Admin\Pages\Auth;

use App\Actions\UpdateOwnStaffProfileAction;
use App\Filament\Resources\TeacherProfiles\Schemas\TeacherProfileForm;
use App\Models\StaffProfile;
use App\Models\User;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditProfile extends BaseEditProfile
{
    /**
     * Form-এর যে key-গুলো user-এ নয়, staff profile-এ সেভ হয়।
     *
     * @var array<int, string>
     */
    private const ADDRESS_FIELDS = ['present_address', 'permanent_address', 'same_address'];

    public function form(Schema $schema): Schema
    {
        if ($this->staffProfile() === null) {
            return $schema->components([
                $this->getAvatarFormComponent('admin'),
                $this->getSignatureFormComponent(),
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
            ]);
        }

        return $schema->inlineLabel(false)->components([
            Section::make('Account Information')
                ->icon('heroicon-o-user-circle')
                ->columnSpanFull()
                ->schema([
                    $this->getAvatarFormComponent('staff')
                        ->helperText('এই ছবিটাই আপনার ID কার্ডে ছাপা হবে।'),

                    $this->getSignatureFormComponent(),

                    Grid::make(['default' => 1, 'md' => 3])
                        ->columnSpanFull()
                        ->schema([
                            $this->getNameFormComponent(),

                            $this->getEmailFormComponent()
                                ->disabled()
                                ->dehydrated(false)
                                ->helperText('ইমেইল পরিবর্তন করা যাবে না - প্রয়োজনে admin-এর সাথে যোগাযোগ করুন।'),

                            TeacherProfileForm::phoneField(),
                        ]),

                    Grid::make(['default' => 1, 'md' => 2])
                        ->columnSpanFull()
                        ->schema([
                            $this->getPasswordFormComponent(),
                            $this->getPasswordConfirmationFormComponent(),
                        ]),
                ]),

            Section::make('Professional Information')
                ->icon('heroicon-o-briefcase')
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])
                        ->columnSpanFull()
                        ->schema([
                            TextInput::make('designation')
                                ->label('Designation')
                                ->maxLength(255),

                            DatePicker::make('joining_date')
                                ->label('Joining Date'),
                        ]),
                ]),

            TeacherProfileForm::personalInformationSection(),

            TeacherProfileForm::addressSection(),
        ]);
    }

    private function getAvatarFormComponent(string $directory): FileUpload
    {
        return FileUpload::make('avatar')
            ->label('Profile Photo')
            ->image()
            ->disk('public')
            ->directory($directory)
            ->acceptedFileTypes(['image/jpeg', 'image/png'])
            ->avatar()
            ->imageEditor()
            ->circleCropper()
            ->columnSpanFull()
            ->getUploadedFileNameForStorageUsing(function ($file, $livewire) {
                return auth()->id().'_'.time().'.'.$file->getClientOriginalExtension();
            });
    }

    /**
     * The admin's or staff member's own signature, printed on the documents
     * they sign (e.g. Received By on a fee payment slip).
     */
    private function getSignatureFormComponent(): FileUpload
    {
        return FileUpload::make('signature')
            ->label('Signature')
            ->image()
            ->disk('public')
            ->directory('signatures')
            ->visibility('public')
            ->acceptedFileTypes(['image/jpeg', 'image/png'])
            ->imageEditor()
            ->maxSize(1024)
            ->columnSpanFull()
            ->helperText('সাদা ব্যাকগ্রাউন্ডে স্বাক্ষরের ছবি (PNG/JPG, সর্বোচ্চ 1MB) - পেমেন্ট স্লিপ ইত্যাদি ডকুমেন্টে ব্যবহার হবে।');
    }

    /**
     * The personal, professional and address details live on the staff
     * profile, not the user, so they are loaded into the form by hand.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $profile = $this->staffProfile()?->loadMissing('addresses');

        if ($profile === null) {
            return $data;
        }

        $data = [
            ...$data,
            ...Arr::only($profile->attributesToArray(), UpdateOwnStaffProfileAction::EDITABLE_FIELDS),
        ];

        $present = $profile->addresses->firstWhere('type', 'present');
        $permanent = $profile->addresses->firstWhere('type', 'permanent');

        $data['same_address'] = (bool) ($present?->is_same ?? false);
        $data['present_address'] = $present?->address;
        $data['permanent_address'] = $permanent?->address;

        return $data;
    }

    /**
     * Save a staff member's details onto their staff profile. Their email is
     * never saved - the field is locked, since staff never verify one.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $profile = $this->staffProfile();

        if ($profile === null) {
            return parent::handleRecordUpdate($record, $data);
        }

        $profileFields = [...UpdateOwnStaffProfileAction::EDITABLE_FIELDS, ...self::ADDRESS_FIELDS];
        $profileData = Arr::only($data, $profileFields);
        $data = Arr::except($data, ['email', ...$profileFields]);

        if (array_key_exists('phone', $data) && blank($data['phone'])) {
            $data['phone'] = null;
        }

        /** @var User $record */
        $photoChanged = array_key_exists('avatar', $data) && $data['avatar'] !== $record->avatar;

        $record = parent::handleRecordUpdate($record, $data);

        app(UpdateOwnStaffProfileAction::class)->handle($profile, $profileData);

        // A new photo has a different shape, so the old placement no longer fits it.
        if ($photoChanged) {
            $profile->update(['id_card_photo_position' => null]);
        }

        return $record;
    }

    private function staffProfile(): ?StaffProfile
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user->staffProfile;
    }
}
