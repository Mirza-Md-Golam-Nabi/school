<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Enums\LogoSheet;
use App\Enums\MarksheetLogoPosition;
use App\Models\AdmitCard;
use App\Models\FeePayment;
use App\Models\SchoolSetting;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The other printed papers: the admit card, the tabulation sheet and exam
 * report logos, and the fee payment slip's QR code and student access.
 */
class PrintDocumentSettings extends InstituteSettingsPage
{
    protected static ?string $slug = 'institute-settings/print-documents';

    protected static ?string $navigationLabel = 'Print Documents';

    protected static ?string $title = 'Print Documents';

    protected static ?int $navigationSort = 6;

    protected function formState(): array
    {
        return [
            'admit_card_footer_text' => SchoolSetting::get('admit_card_footer_text', ''),
            AdmitCard::SHOW_QR_SETTING => AdmitCard::showsQrCode(),
            ...collect(LogoSheet::cases())->mapWithKeys(fn (LogoSheet $sheet): array => [
                $sheet->showSetting() => $sheet->showsLogo(),
                $sheet->positionSetting() => $sheet->logoPosition()->value,
            ])->all(),
            FeePayment::SHOW_QR_SETTING => FeePayment::showsQrCode(),
            FeePayment::STUDENT_VIEW_SETTING => FeePayment::studentsCanViewSlips(),
        ];
    }

    protected function formComponents(): array
    {
        return [
            Section::make('Admit Card')
                ->schema([
                    TextInput::make('admit_card_footer_text')
                        ->label('Footer Text'),
                    Toggle::make(AdmitCard::SHOW_QR_SETTING)
                        ->label('Show Verification QR Code')
                        ->helperText('স্ক্যান করলে কার্ডটি আসল কিনা দেখা যায় - ছবি, নাম, রোল ও পরীক্ষা। পরিবর্তন নতুন জেনারেট করা কার্ডে প্রযোজ্য।'),
                ]),

            ...array_map(self::logoSheetSection(...), LogoSheet::cases()),

            Section::make('Fee Payment Slip')
                ->schema([
                    Toggle::make(FeePayment::SHOW_QR_SETTING)
                        ->label('Show Verification QR Code')
                        ->helperText('স্ক্যান করলে বা কোড দিয়ে প্রতিষ্ঠানের হিসাবে থাকা আসল পেমেন্ট দেখা যায় - জাল বা ঘষামাজা করা রসিদ ধরা পড়ে।'),
                    Toggle::make(FeePayment::STUDENT_VIEW_SETTING)
                        ->label('Students Can View Their Slips')
                        ->helperText('চালু থাকলে শিক্ষার্থী নিজের প্যানেলের Fee Invoices থেকে নিজের পেমেন্ট স্লিপ দেখতে, প্রিন্ট করতে ও নামাতে পারে।'),
                ]),
        ];
    }

    /**
     * Whether and where the institute's logo prints on one exam sheet.
     */
    private static function logoSheetSection(LogoSheet $sheet): Section
    {
        return Section::make($sheet->getLabel())
            ->columns(2)
            ->schema([
                Toggle::make($sheet->showSetting())
                    ->label('Show Institute Logo')
                    ->live(),
                Select::make($sheet->positionSetting())
                    ->label('Logo Position')
                    ->options(MarksheetLogoPosition::class)
                    ->required()
                    ->selectablePlaceholder(false)
                    ->helperText('PDF-এর উপরে লোগো কোথায় বসবে। পরের ডাউনলোড থেকেই প্রযোজ্য।')
                    ->visible(fn (Get $get): bool => (bool) $get($sheet->showSetting())),
            ]);
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set('admit_card_footer_text', $data['admit_card_footer_text'] ?? '');
        SchoolSetting::set(AdmitCard::SHOW_QR_SETTING, ($data[AdmitCard::SHOW_QR_SETTING] ?? false) ? '1' : '0');

        foreach (LogoSheet::cases() as $sheet) {
            SchoolSetting::set($sheet->showSetting(), ($data[$sheet->showSetting()] ?? false) ? '1' : '0');

            // Hidden, so left as it was, while the logo is switched off.
            if (filled($logoPosition = $data[$sheet->positionSetting()] ?? null)) {
                SchoolSetting::set($sheet->positionSetting(), $logoPosition instanceof BackedEnum ? $logoPosition->value : $logoPosition);
            }
        }

        SchoolSetting::set(FeePayment::SHOW_QR_SETTING, ($data[FeePayment::SHOW_QR_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(FeePayment::STUDENT_VIEW_SETTING, ($data[FeePayment::STUDENT_VIEW_SETTING] ?? false) ? '1' : '0');
    }
}
