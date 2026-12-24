<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Enums\MarksheetLogoPosition;
use App\Models\Marksheet;
use App\Models\SchoolSetting;
use App\Support\MarksheetLayout;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * What the institute's marksheets print: logo, watermark, rank, QR code,
 * student download, and the marks table's columns and page orientation.
 */
class MarksheetSettings extends InstituteSettingsPage
{
    protected static ?string $slug = 'institute-settings/marksheet';

    protected static ?string $navigationLabel = 'Marksheet Settings';

    protected static ?string $title = 'Marksheet Settings';

    protected static ?int $navigationSort = 5;

    protected function formState(): array
    {
        return [
            'marksheet_use_logo' => (bool) SchoolSetting::get('marksheet_use_logo', '1'),
            MarksheetLayout::LOGO_POSITION_SETTING => MarksheetLayout::logoPosition()->value,
            'marksheet_use_watermark' => (bool) SchoolSetting::get('marksheet_use_watermark', '0'),
            'marksheet_watermark_text' => SchoolSetting::get('marksheet_watermark_text', ''),
            'marksheet_footer_text' => SchoolSetting::get('marksheet_footer_text', ''),
            Marksheet::TITLE_WIDTH_SETTING => Marksheet::titleWidth(),
            Marksheet::SHOW_RANK_SETTING => Marksheet::showsRank(),
            Marksheet::HIDE_FAILED_RANK_SETTING => Marksheet::hidesFailedStudentsRank(),
            Marksheet::SHOW_QR_SETTING => Marksheet::showsQrCode(),
            Marksheet::STUDENT_DOWNLOAD_SETTING => Marksheet::studentsCanDownload(),
            ...MarksheetLayout::schoolFormState(),
        ];
    }

    protected function formComponents(): array
    {
        return [
            Section::make('Marksheet')
                ->columns(2)
                ->schema([
                    Toggle::make('marksheet_use_logo')
                        ->label('Show Institute Logo')
                        ->live(),
                    Select::make(MarksheetLayout::LOGO_POSITION_SETTING)
                        ->label('Logo Position')
                        ->options(MarksheetLogoPosition::class)
                        ->required()
                        ->selectablePlaceholder(false)
                        ->helperText('মার্কশিটের উপরে লোগো কোথায় বসবে। পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।')
                        ->visible(fn (Get $get): bool => (bool) $get('marksheet_use_logo')),
                    Toggle::make('marksheet_use_watermark')
                        ->label('Show Watermark')
                        ->live(),
                    TextInput::make('marksheet_watermark_text')
                        ->label('Watermark Text')
                        ->visible(fn (Get $get) => $get('marksheet_use_watermark'))
                        ->columnSpanFull(),
                    TextInput::make('marksheet_footer_text')
                        ->label('Footer Text')
                        ->columnSpanFull(),
                    TextInput::make(Marksheet::TITLE_WIDTH_SETTING)
                        ->label('Title Box Width')
                        ->integer()
                        ->minValue(Marksheet::MIN_TITLE_WIDTH)
                        ->maxValue(Marksheet::MAX_TITLE_WIDTH)
                        ->suffix('mm')
                        ->required()
                        ->helperText('মার্কশিটের মাঝখানের "MARKSHEET / পরীক্ষার নাম" বক্সটা কত চওড়া হবে ('.Marksheet::MIN_TITLE_WIDTH.' - '.Marksheet::MAX_TITLE_WIDTH.' mm, ডিফল্ট '.Marksheet::DEFAULT_TITLE_WIDTH.')। পরীক্ষার নাম ভেঙে গেলে বাড়ান। Portrait মার্কশিটে ডানে গ্রেড টেবিলের জন্য জায়গা রাখতে বক্স '.Marksheet::MAX_PORTRAIT_TITLE_WIDTH.' mm-এর বেশি চওড়া হয় না। পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।'),
                    Toggle::make(Marksheet::SHOW_RANK_SETTING)
                        ->label('Show Class & Section Rank')
                        ->live()
                        ->helperText('বন্ধ করলে মার্কশিটে "Class Rank" ও "Section Rank" লেখা থাকবে কিন্তু ঘর খালি থাকবে, আর QR কোড স্ক্যান করা যাচাইয়ের পেজেও মেধাক্রম দেখাবে না। মার্কশিটে পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য, যাচাইয়ের পেজে সাথে সাথে।'),
                    Toggle::make(Marksheet::HIDE_FAILED_RANK_SETTING)
                        ->label('Hide Rank of Failed Students')
                        ->visible(fn (Get $get): bool => (bool) $get(Marksheet::SHOW_RANK_SETTING))
                        ->helperText('চালু করলে যে শিক্ষার্থী ফেল করেছে শুধু তার মার্কশিটে "Class Rank" ও "Section Rank"-এর ঘর খালি থাকবে, আর তার QR কোড স্ক্যান করা যাচাইয়ের পেজেও মেধাক্রম দেখাবে না। পাস করা শিক্ষার্থীর মেধাক্রম আগের মতোই দেখাবে। মার্কশিটে পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য, যাচাইয়ের পেজে সাথে সাথে।'),
                    Toggle::make(Marksheet::SHOW_QR_SETTING)
                        ->label('Show Verification QR Code')
                        ->helperText('স্ক্যান করলে বা কোড দিয়ে প্রতিষ্ঠানের রেকর্ডে থাকা আসল ফলাফল দেখা যায় - জাল মার্কশিট ধরা পড়ে। পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।'),
                    Toggle::make(Marksheet::STUDENT_DOWNLOAD_SETTING)
                        ->label('Students Can Download Their Marksheet')
                        ->helperText('চালু থাকলে ফল প্রকাশের পর শিক্ষার্থী নিজের প্যানেলের Exam Results থেকে নিজের মার্কশিট PDF ডাউনলোড করতে পারে - শুধু বর্তমান ক্লাসের পরীক্ষার, এবং মার্কশিট জেনারেট করা থাকলে। বন্ধ করলে সাথে সাথে বাটন লুকিয়ে যায়।'),
                ]),

            Section::make('Marksheet Columns & Page')
                ->description('মার্কশিটের নম্বরের টেবিলের কলামের নাম, কোন কলাম লুকানো থাকবে, কত-এর মধ্যে (৮০/১০০) দেখাবে কিনা, রূপান্তরিত নম্বরের দশমিক দেখাবে কিনা ও পৃষ্ঠার দিক - পুরো প্রতিষ্ঠানের ডিফল্ট। নাম খালি রাখলে ডিফল্ট নাম ছাপা হবে। কোনো ক্লাস চাইলে Classes → Edit → Marksheet থেকে নিজের জন্য আলাদা করতে পারে। CQ / MCQ / Practical-এর নাম নম্বর বসানোর পেজেও দেখাবে। পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।')
                ->collapsible()
                ->schema(MarksheetLayout::formComponents(forClass: false)),
        ];
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set('marksheet_use_logo', $data['marksheet_use_logo'] ? '1' : '0');

        // Hidden, so left as it was, while the logo is switched off.
        if (filled($logoPosition = $data[MarksheetLayout::LOGO_POSITION_SETTING] ?? null)) {
            SchoolSetting::set(MarksheetLayout::LOGO_POSITION_SETTING, $logoPosition instanceof BackedEnum ? $logoPosition->value : $logoPosition);
        }

        SchoolSetting::set('marksheet_use_watermark', $data['marksheet_use_watermark'] ? '1' : '0');
        SchoolSetting::set('marksheet_watermark_text', $data['marksheet_watermark_text'] ?? '');
        SchoolSetting::set('marksheet_footer_text', $data['marksheet_footer_text'] ?? '');
        SchoolSetting::set(Marksheet::TITLE_WIDTH_SETTING, (string) (int) $data[Marksheet::TITLE_WIDTH_SETTING]);
        SchoolSetting::set(Marksheet::SHOW_RANK_SETTING, ($data[Marksheet::SHOW_RANK_SETTING] ?? false) ? '1' : '0');

        if (array_key_exists(Marksheet::HIDE_FAILED_RANK_SETTING, $data)) {
            SchoolSetting::set(Marksheet::HIDE_FAILED_RANK_SETTING, $data[Marksheet::HIDE_FAILED_RANK_SETTING] ? '1' : '0');
        }

        SchoolSetting::set(Marksheet::SHOW_QR_SETTING, ($data[Marksheet::SHOW_QR_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(Marksheet::STUDENT_DOWNLOAD_SETTING, ($data[Marksheet::STUDENT_DOWNLOAD_SETTING] ?? false) ? '1' : '0');
        MarksheetLayout::saveSchoolSettings($data);
    }
}
