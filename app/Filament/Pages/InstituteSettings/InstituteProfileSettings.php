<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Models\SchoolSetting;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * The institute's name, code, address, EIIN and established year.
 */
class InstituteProfileSettings extends InstituteSettingsPage
{
    protected static ?string $slug = 'institute-settings/profile';

    protected static ?string $navigationLabel = 'Institute Profile';

    protected static ?string $title = 'Institute Profile';

    protected static ?int $navigationSort = 1;

    protected function formState(): array
    {
        return [
            'school_name' => SchoolSetting::get('school_name', ''),
            SchoolSetting::SCHOOL_NAME_BN_SETTING => SchoolSetting::get(SchoolSetting::SCHOOL_NAME_BN_SETTING, ''),
            SchoolSetting::SCHOOL_CODE_SETTING => SchoolSetting::schoolCode(),
            'school_address' => SchoolSetting::get('school_address', ''),
            SchoolSetting::SCHOOL_ADDRESS_BN_SETTING => SchoolSetting::get(SchoolSetting::SCHOOL_ADDRESS_BN_SETTING, ''),
            SchoolSetting::EIIN_SETTING => SchoolSetting::get(SchoolSetting::EIIN_SETTING, ''),
            'school_established_year' => SchoolSetting::get('school_established_year') ?: null,
        ];
    }

    protected function formComponents(): array
    {
        return [
            Section::make('Name & Code')
                ->schema([
                    TextInput::make('school_name')
                        ->label('Institute Name')
                        ->required(),
                    TextInput::make(SchoolSetting::SCHOOL_NAME_BN_SETTING)
                        ->label('Institute Name (বাংলা)')
                        ->maxLength(255)
                        ->helperText('বাংলা ভাষার ডকুমেন্টে (যেমন সিট প্ল্যান) ছাপা হবে - খালি রাখলে ইংরেজি নাম ছাপা হবে'),
                    TextInput::make(SchoolSetting::SCHOOL_CODE_SETTING)
                        ->label('Institute Code')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(999)
                        ->required()
                        ->helperText('৮ ডিজিটের Student ID-র প্রথম ৩ ডিজিট (যেমন: 101 → 10100025)। শুধু নতুন student-এর ID-তে প্রযোজ্য - আগে তৈরি ID বদলাবে না।'),
                ]),

            Section::make('Address & EIIN')
                ->description('মার্কশিট, প্রবেশপত্র, ট্রান্সফার সার্টিফিকেট, ID কার্ড ইত্যাদি ডকুমেন্টে প্রতিষ্ঠানের নামের নিচে ছাপা হয়।')
                ->columns(2)
                ->schema([
                    Textarea::make('school_address')
                        ->label('Institute Address')
                        ->rows(2)
                        ->columnSpanFull(),
                    Textarea::make(SchoolSetting::SCHOOL_ADDRESS_BN_SETTING)
                        ->label('Institute Address (বাংলা)')
                        ->rows(2)
                        ->helperText('বাংলা ভাষার ডকুমেন্টে ছাপা হবে - খালি রাখলে ইংরেজি ঠিকানা ছাপা হবে')
                        ->columnSpanFull(),
                    TextInput::make(SchoolSetting::EIIN_SETTING)
                        ->label('EIIN Number')
                        ->maxLength(20)
                        ->regex('/^\s*[0-9]+\s*$/')
                        ->validationMessages(['regex' => 'EIIN নাম্বারে শুধু সংখ্যা দিন।'])
                        ->helperText('ডকুমেন্টে প্রতিষ্ঠানের নামের নিচে "EIIN: …" হিসেবে ছাপা হবে'),
                    TextInput::make('school_established_year')
                        ->label('Established Year')
                        ->numeric()
                        ->minValue(1800)
                        ->maxValue((int) now()->format('Y'))
                        ->placeholder(now()->year),
                ]),
        ];
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set('school_name', $data['school_name']);
        SchoolSetting::set(SchoolSetting::SCHOOL_NAME_BN_SETTING, trim((string) ($data[SchoolSetting::SCHOOL_NAME_BN_SETTING] ?? '')));
        SchoolSetting::set(SchoolSetting::SCHOOL_CODE_SETTING, (string) (int) $data[SchoolSetting::SCHOOL_CODE_SETTING]);
        SchoolSetting::set('school_address', $data['school_address'] ?? '');
        SchoolSetting::set(SchoolSetting::SCHOOL_ADDRESS_BN_SETTING, trim((string) ($data[SchoolSetting::SCHOOL_ADDRESS_BN_SETTING] ?? '')));
        SchoolSetting::set(SchoolSetting::EIIN_SETTING, trim((string) ($data[SchoolSetting::EIIN_SETTING] ?? '')));
        SchoolSetting::set('school_established_year', $data['school_established_year'] ?? '');
    }
}
