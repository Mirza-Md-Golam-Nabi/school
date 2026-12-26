<?php

namespace App\Filament\Resources\TeacherProfiles\Schemas;

use App\Enums\BloodGroup;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Religion;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class TeacherProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Account Information')
                    ->icon('heroicon-o-user-circle')
                    ->columnSpanFull()
                    ->schema([
                        Hidden::make('user_found')->default(false)->saved(false),
                        Hidden::make('has_profile')->default(false)->saved(false),

                        static::avatarField('teachers')
                            ->columnSpanFull()
                            ->helperText('এই ছবিটাই ID কার্ডে ছাপা হবে। ছবি বদলালে কার্ডের ছবির পজিশন আবার ডিফল্ট হয়ে যাবে।'),

                        Grid::make(3)->schema([
                            TextInput::make('email')
                                ->label('Email')
                                ->email()
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) {
                                    if (blank($state)) {
                                        $set('user_found', false);
                                        $set('has_profile', false);

                                        return;
                                    }

                                    $user = User::where('email', $state)->first();

                                    if ($user) {
                                        $set('user_found', true);
                                        $set('has_profile', $user->teacherProfile !== null);

                                        if (blank($get('name'))) {
                                            $set('name', $user->name);
                                        }
                                    } else {
                                        $set('user_found', false);
                                        $set('has_profile', false);
                                    }
                                })
                                ->rules(fn (string $operation, $record): array => $operation === 'edit'
                                    ? [Rule::unique('users', 'email')->ignore($record?->user?->id)]
                                    : []
                                )
                                ->helperText(fn (string $operation, Get $get): ?string => match (true) {
                                    $operation !== 'create' => null,
                                    (bool) $get('has_profile') => '⚠️ এই ইমেইলে ইতিমধ্যে teacher profile আছে - সেটি আপডেট হবে',
                                    (bool) $get('user_found') => 'ℹ️ এই ইমেইলে account আছে - profile তৈরি হবে',
                                    default => null,
                                }),

                            TextInput::make('name')
                                ->label('Full Name')
                                ->required(),

                            static::phoneField(),

                            TextInput::make('password')
                                ->label('Password')
                                ->password()
                                ->revealable()
                                ->default(fn (string $operation): ?string => $operation === 'create' ? 'password' : null)
                                ->required(fn (string $operation, Get $get): bool => $operation === 'create' && ! (bool) $get('user_found'))
                                ->helperText(fn (string $operation, Get $get): ?string => match (true) {
                                    $operation === 'edit' => 'খালি রাখলে password পরিবর্তন হবে না',
                                    (bool) $get('user_found') => 'ব্যবহারকারী পাওয়া গেছে - password পরিবর্তন হবে না',
                                    default => null,
                                }),
                        ]),
                    ]),

                Section::make('Professional Information')
                    ->icon('heroicon-o-briefcase')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(3)->schema([
                            ...static::professionalDetailFields(),

                            Select::make('status')
                                ->label('Status')
                                ->options(EmploymentStatus::class)
                                ->default(EmploymentStatus::Active->value)
                                ->required(),

                            Select::make('default_school_account_id')
                                ->label('Default Salary Account')
                                ->relationship('defaultSchoolAccount', 'name')
                                ->searchable()
                                ->preload()
                                ->native(false)
                                ->helperText('Salary payment form-এ ডিফল্ট account হিসেবে বসবে'),
                        ]),

                        FileUpload::make('signature')
                            ->label('Signature')
                            ->image()
                            ->disk('public')
                            ->directory('teacher-profiles/signatures')
                            ->visibility('public')
                            ->imageEditor()
                            ->maxSize(1024)
                            ->helperText('সাদা ব্যাকগ্রাউন্ডে স্বাক্ষরের ছবি (PNG/JPG, সর্বোচ্চ 1MB) - মার্কশিট ইত্যাদি ডকুমেন্টে ব্যবহার হবে।'),
                    ]),

                static::personalInformationSection(),

                static::addressSection(),
            ]);
    }

    /**
     * The profile photo of a teacher, staff member or admin, printed on their ID card.
     */
    public static function avatarField(string $directory): FileUpload
    {
        return FileUpload::make('avatar')
            ->label('Profile Photo')
            ->image()
            ->disk('public')
            ->directory($directory)
            ->acceptedFileTypes(['image/jpeg', 'image/png'])
            ->avatar()
            ->imageEditor()
            ->circleCropper();
    }

    public static function phoneField(): TextInput
    {
        return TextInput::make('phone')
            ->label('Phone')
            ->tel()
            ->maxLength(15)
            ->placeholder('01XXXXXXXXX');
    }

    /**
     * যে পেশাগত তথ্য teacher নিজেও প্রোফাইল থেকে বদলাতে পারে (status ও salary account বাদে)।
     *
     * @return array<int, TextInput|DatePicker>
     */
    public static function professionalDetailFields(): array
    {
        return [
            TextInput::make('designation')
                ->label('Designation')
                ->maxLength(255),

            TextInput::make('department')
                ->label('Department')
                ->maxLength(255),

            TextInput::make('qualification')
                ->label('Qualification')
                ->maxLength(255),

            DatePicker::make('joining_date')
                ->label('Joining Date'),
        ];
    }

    public static function personalInformationSection(): Section
    {
        return Section::make('Personal Information')
            ->icon('heroicon-o-identification')
            ->columnSpanFull()
            ->schema([
                Grid::make(3)->schema([
                    Select::make('gender')
                        ->label('Gender')
                        ->options(Gender::class)
                        ->default(Gender::Male)
                        ->required(),

                    DatePicker::make('date_of_birth')
                        ->label('Date of Birth'),

                    Select::make('blood_group')
                        ->label('Blood Group')
                        ->options(BloodGroup::class),

                    Select::make('religion')
                        ->label('Religion')
                        ->options(Religion::class),

                    TextInput::make('nationality')
                        ->label('Nationality')
                        ->default('Bangladeshi')
                        ->required(),
                ]),
            ]);
    }

    public static function addressSection(): Section
    {
        return Section::make('Address')
            ->icon('heroicon-o-map-pin')
            ->columnSpanFull()
            ->schema([
                Textarea::make('present_address')
                    ->label('Present Address')
                    ->rows(3)
                    ->columnSpanFull(),

                Toggle::make('same_address')
                    ->label('Permanent address is same as present address')
                    ->live()
                    ->columnSpanFull(),

                Textarea::make('permanent_address')
                    ->label('Permanent Address')
                    ->rows(3)
                    ->hidden(fn (Get $get): bool => (bool) $get('same_address'))
                    ->columnSpanFull(),
            ]);
    }
}
