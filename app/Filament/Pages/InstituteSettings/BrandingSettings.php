<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Models\SchoolSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The logo, seal and head signatory printed on the institute's documents.
 */
class BrandingSettings extends InstituteSettingsPage
{
    protected static ?string $slug = 'institute-settings/logo-seal-signature';

    protected static ?string $navigationLabel = 'Logo, Seal & Signature';

    protected static ?string $title = 'Logo, Seal & Signature';

    protected static ?int $navigationSort = 2;

    protected function formState(): array
    {
        return [
            'school_logo' => SchoolSetting::get('school_logo') ?: null,
            'school_seal' => SchoolSetting::get('school_seal') ?: null,
            'principal_signature' => SchoolSetting::get('principal_signature') ?: null,
            SchoolSetting::HEAD_TITLE_SETTING => SchoolSetting::get(SchoolSetting::HEAD_TITLE_SETTING) ?: SchoolSetting::DEFAULT_HEAD_TITLE,
            SchoolSetting::HEAD_TITLE_BN_SETTING => SchoolSetting::get(SchoolSetting::HEAD_TITLE_BN_SETTING) ?: SchoolSetting::DEFAULT_HEAD_TITLE_BN,
        ];
    }

    protected function formComponents(): array
    {
        return [
            Section::make('Logo & Seal')
                ->description('Used across generated documents (admit cards, marksheets, transfer certificates, ID cards).')
                ->columns(2)
                ->schema([
                    self::documentImage('school_logo', 'Institute Logo'),
                    self::documentImage('school_seal', 'Institute Seal / Stamp'),
                ]),

            Section::make('Head Signatory')
                ->columns(2)
                ->schema([
                    TextInput::make(SchoolSetting::HEAD_TITLE_SETTING)
                        ->label('Head Signatory Title (English)')
                        ->placeholder(SchoolSetting::DEFAULT_HEAD_TITLE)
                        ->datalist(['Principal', 'Head Teacher', 'Headmaster', 'Headmistress', 'Superintendent'])
                        ->maxLength(60)
                        ->required()
                        ->helperText('মার্কশিট, টেবুলেশন শিট, এডমিট কার্ড, ID কার্ড ইত্যাদিতে প্রধানের স্বাক্ষরের নিচে এই পদবি ছাপা হবে'),
                    TextInput::make(SchoolSetting::HEAD_TITLE_BN_SETTING)
                        ->label('Head Signatory Title (বাংলা)')
                        ->placeholder(SchoolSetting::DEFAULT_HEAD_TITLE_BN)
                        ->maxLength(60)
                        ->helperText('বাংলা ভাষার ডকুমেন্টে ছাপা হবে - খালি রাখলে ইংরেজি পদবি ছাপা হবে'),
                    self::documentImage('principal_signature', 'Head Signatory\'s Signature'),
                ]),
        ];
    }

    private static function documentImage(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->disk('public')
            ->directory('school-settings/documents')
            ->visibility('public')
            ->imageEditor()
            ->hintAction(self::downloadAction($name, $label));
    }

    /**
     * Downloads the saved image under a readable name. The path comes from the
     * setting, never from the form, so a changed request cannot ask for another file.
     */
    private static function downloadAction(string $name, string $label): Action
    {
        return Action::make('download')
            ->label('Download')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->visible(fn (): bool => self::savedImagePath($name) !== null)
            ->action(function () use ($name, $label): ?StreamedResponse {
                $path = self::savedImagePath($name);

                return $path === null ? null : Storage::disk('public')->download(
                    $path,
                    Str::slug($label).'.'.pathinfo($path, PATHINFO_EXTENSION),
                );
            });
    }

    private static function savedImagePath(string $name): ?string
    {
        $path = SchoolSetting::get($name);

        return filled($path) && Storage::disk('public')->exists($path) ? $path : null;
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set('school_logo', $data['school_logo'] ?? '');
        SchoolSetting::set('school_seal', $data['school_seal'] ?? '');
        SchoolSetting::set('principal_signature', $data['principal_signature'] ?? '');
        SchoolSetting::set(SchoolSetting::HEAD_TITLE_SETTING, $data[SchoolSetting::HEAD_TITLE_SETTING]);
        SchoolSetting::set(SchoolSetting::HEAD_TITLE_BN_SETTING, $data[SchoolSetting::HEAD_TITLE_BN_SETTING] ?? '');
    }
}
