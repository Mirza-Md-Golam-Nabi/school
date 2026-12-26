<?php

namespace App\Filament\Resources\StaffProfiles\Schemas;

use App\Enums\BloodGroup;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Religion;
use App\Filament\Resources\TeacherProfiles\Schemas\TeacherProfileForm;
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

class StaffProfileForm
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

                        TeacherProfileForm::avatarField('staff')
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
                                        $set('has_profile', $user->staffProfile !== null);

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
                                    (bool) $get('has_profile') => '⚠️ এই ইমেইলে ইতিমধ্যে staff profile আছে - সেটি আপডেট হবে',
                                    (bool) $get('user_found') => 'ℹ️ এই ইমেইলে account আছে - profile তৈরি হবে',
                                    default => null,
                                }),

                            TextInput::make('name')
                                ->label('Full Name')
                                ->required(),

                            TeacherProfileForm::phoneField(),

                            TextInput::make('password')
                                ->label('Password')
                                ->password()
                                ->revealable()
                                ->required(fn (string $operation, Get $get): bool => $operation === 'create' && ! (bool) $get('user_found'))
                                ->helperText(fn (string $operation, Get $get): ?string => match (true) {
                                    $operation === 'edit' => 'খালি রাখলে password পরিবর্তন হবে না',
                                    (bool) $get('user_found') => 'ব্যবহারকারী পাওয়া গেছে - password পরিবর্তন হবে না',
                                    default => null,
                                }),
                        ]),

                        static::signatureField(),
                    ]),

                Section::make('Professional Information')
                    ->icon('heroicon-o-briefcase')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('designation')
                                ->label('Designation'),

                            DatePicker::make('joining_date')
                                ->label('Joining Date'),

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
                    ]),

                Section::make('Personal Information')
                    ->icon('heroicon-o-identification')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(3)->schema([
                            Select::make('gender')
                                ->label('Gender')
                                ->options(Gender::class)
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
                    ]),

                Section::make('Address')
                    ->icon('heroicon-o-map-pin')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('present_address')
                            ->label('Present Address')
                            ->rows(3)
                            ->required()
                            ->columnSpanFull(),

                        Toggle::make('same_address')
                            ->label('Permanent address is same as present address')
                            ->live()
                            ->columnSpanFull(),

                        Textarea::make('permanent_address')
                            ->label('Permanent Address')
                            ->rows(3)
                            ->required(fn (Get $get): bool => ! (bool) $get('same_address'))
                            ->hidden(fn (Get $get): bool => (bool) $get('same_address'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * The signature of a staff member or admin, printed on the documents they
     * sign (e.g. Received By on a fee payment slip).
     */
    public static function signatureField(): FileUpload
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
}
