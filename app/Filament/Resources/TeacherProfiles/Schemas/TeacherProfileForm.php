<?php

namespace App\Filament\Resources\TeacherProfiles\Schemas;

use App\Enums\BloodGroup;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Religion;
use App\Filament\Resources\Concerns\CardNumberField;
use App\Filament\Resources\StaffProfiles\StaffProfileResource;
use App\Filament\Resources\TeacherProfiles\TeacherProfileResource;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Closure;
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
use Illuminate\Support\HtmlString;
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

                        static::avatarField('teachers')
                            ->columnSpanFull()
                            ->helperText('এই ছবিটাই ID কার্ডে ছাপা হবে। ছবি বদলালে কার্ডের ছবির পজিশন আবার ডিফল্ট হয়ে যাবে।'),

                        Grid::make(3)->schema([
                            static::accountEmailField('teacherProfile', TeacherProfileResource::class, 'teacher'),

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

                            CardNumberField::make(),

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
     * The login email of the teacher and staff forms. On the create form an
     * email that already has this kind of profile - deleted ones included - is
     * refused with a link to its edit page, so nobody's details are overwritten.
     *
     * @param  'teacherProfile'|'staffProfile'  $relation
     * @param  class-string<TeacherProfileResource|StaffProfileResource>  $resource
     */
    public static function accountEmailField(string $relation, string $resource, string $kind): TextInput
    {
        return TextInput::make('email')
            ->label('Email')
            ->email()
            ->required()
            ->live(onBlur: true)
            ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($relation): void {
                $user = filled($state) ? User::where('email', $state)->first() : null;

                $set('user_found', $user !== null);

                if ($user !== null && blank($get('name')) && static::existingProfile($state, $relation) === null) {
                    $set('name', $user->name);
                }
            })
            ->rules(fn (string $operation, $record): array => $operation === 'edit'
                ? [Rule::unique('users', 'email')->ignore($record?->user?->id)]
                : [function (string $attribute, mixed $value, Closure $fail) use ($relation, $kind): void {
                    if (static::existingProfile($value, $relation) !== null) {
                        $fail("এই ইমেইলে আগে থেকেই {$kind} profile আছে - নতুন করে তৈরি করা যাবে না।");
                    }
                }]
            )
            ->helperText(function (string $operation, Get $get, ?string $state) use ($relation, $resource, $kind): HtmlString|string|null {
                if ($operation !== 'create') {
                    return null;
                }

                $profile = static::existingProfile($state, $relation);

                return match (true) {
                    $profile !== null => static::existingProfileNotice($profile, $resource, $kind),
                    (bool) $get('user_found') => 'ℹ️ এই ইমেইলে account আছে - profile তৈরি হবে',
                    default => null,
                };
            });
    }

    private static function existingProfile(?string $email, string $relation): TeacherProfile|StaffProfile|null
    {
        $user = filled($email) ? User::where('email', $email)->first() : null;

        return $user?->{$relation} ?? $user?->{$relation}()->onlyTrashed()->first();
    }

    /**
     * @param  class-string<TeacherProfileResource|StaffProfileResource>  $resource
     */
    private static function existingProfileNotice(TeacherProfile|StaffProfile $profile, string $resource, string $kind): HtmlString
    {
        $name = e($profile->user?->name);

        $notice = $profile->trashed()
            ? "⚠️ এই ইমেইলে {$name}-এর মুছে ফেলা {$kind} profile আছে - নতুন না বানিয়ে সেটা Restore করুন।"
            : "⚠️ এই ইমেইলে {$name}-এর {$kind} profile আছে - তথ্য বদলাতে তার Edit পেজে যান।";

        if ($resource::canEdit($profile)) {
            $url = e($resource::getUrl('edit', ['record' => $profile]));
            $notice .= " <a href=\"{$url}\" class=\"font-medium text-primary-600 underline dark:text-primary-400\">Edit পেজ খুলুন</a>";
        }

        return new HtmlString($notice);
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
