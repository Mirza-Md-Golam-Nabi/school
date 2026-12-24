<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Enums\WeekDay;
use App\Models\SchoolSetting;
use App\Support\AcademicSession;
use Carbon\Carbon;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;

/**
 * The weekly holidays and the month the college session starts.
 */
class SessionWorkingDaysSettings extends InstituteSettingsPage
{
    protected static ?string $slug = 'institute-settings/session-working-days';

    protected static ?string $navigationLabel = 'Session & Working Days';

    protected static ?string $title = 'Session & Working Days';

    protected static ?int $navigationSort = 3;

    protected function formState(): array
    {
        return [
            'weekend_days' => json_decode(SchoolSetting::get('weekend_days', '["friday"]'), true) ?? ['friday'],
            AcademicSession::COLLEGE_START_MONTH_SETTING => AcademicSession::collegeStartMonth(),
        ];
    }

    protected function formComponents(): array
    {
        return [
            Section::make('Working Days')
                ->schema([
                    CheckboxList::make('weekend_days')
                        ->label('Weekend Days')
                        ->options(WeekDay::options())
                        ->columns([
                            'default' => 2,
                            'sm' => 4,
                            'lg' => 7,
                        ])
                        ->gridDirection('row')
                        ->helperText('Select which days are weekends (non-working days).'),
                ]),

            Section::make('Academic Session')
                ->schema([
                    Select::make(AcademicSession::COLLEGE_START_MONTH_SETTING)
                        ->label('College Session Start Month')
                        ->options(collect(range(1, 12))
                            ->mapWithKeys(fn (int $month): array => [$month => Carbon::create(2000, $month, 1)->format('F')])
                            ->all())
                        ->required()
                        ->helperText('কলেজ (একাদশ-দ্বাদশ) লেভেলের ক্লাসের সেশন এই মাস থেকে শুরু হয় (যেমন জুলাই → সেশন 2026-27)। প্রতিষ্ঠানের বাকি সব ক্লাসের সেশন জানুয়ারি–ডিসেম্বর।'),
                ]),
        ];
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set('weekend_days', json_encode($data['weekend_days'] ?? []));
        SchoolSetting::set(AcademicSession::COLLEGE_START_MONTH_SETTING, (string) (int) $data[AcademicSession::COLLEGE_START_MONTH_SETTING]);
    }
}
