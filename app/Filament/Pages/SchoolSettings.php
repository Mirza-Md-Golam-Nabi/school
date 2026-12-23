<?php

namespace App\Filament\Pages;

use App\Actions\SyncClassSubjectMergesAction;
use App\Enums\LogoSheet;
use App\Enums\MarksheetLogoPosition;
use App\Enums\MergedAbsentRule;
use App\Enums\MergedComponentPassRule;
use App\Enums\MergedPassRule;
use App\Enums\MeritRankOrder;
use App\Enums\ResultRounding;
use App\Enums\WeekDay;
use App\Filament\Concerns\HasSchoolSettingsPermission;
use App\Models\AdmitCard;
use App\Models\Exam;
use App\Models\FeePayment;
use App\Models\Marksheet;
use App\Models\ResultRule;
use App\Models\SchoolSetting;
use App\Models\SubjectMerge;
use App\Support\AcademicSession;
use App\Support\CommonAttendanceSteps;
use App\Support\MarksheetLayout;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class SchoolSettings extends Page
{
    use HasSchoolSettingsPermission;

    protected string $view = 'filament.pages.school-settings';

    /**
     * Institute-neutral URL so the same page fits schools, colleges and madrasas.
     */
    protected static ?string $slug = 'institute-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Institute Settings';

    protected static ?string $navigationLabel = 'Institute Settings';

    protected static ?string $title = 'Institute Settings';

    public function mount(): void
    {
        $weekendRaw = SchoolSetting::get('weekend_days', '["friday"]');

        $this->form->fill([
            'school_name' => SchoolSetting::get('school_name', ''),
            SchoolSetting::SCHOOL_NAME_BN_SETTING => SchoolSetting::get(SchoolSetting::SCHOOL_NAME_BN_SETTING, ''),
            SchoolSetting::SCHOOL_CODE_SETTING => SchoolSetting::schoolCode(),
            'weekend_days' => json_decode($weekendRaw, true) ?? ['friday'],
            AcademicSession::COLLEGE_START_MONTH_SETTING => AcademicSession::collegeStartMonth(),
            'school_logo' => SchoolSetting::get('school_logo') ?: null,
            'school_address' => SchoolSetting::get('school_address', ''),
            SchoolSetting::SCHOOL_ADDRESS_BN_SETTING => SchoolSetting::get(SchoolSetting::SCHOOL_ADDRESS_BN_SETTING, ''),
            SchoolSetting::EIIN_SETTING => SchoolSetting::get(SchoolSetting::EIIN_SETTING, ''),
            'school_established_year' => SchoolSetting::get('school_established_year') ?: null,
            'school_seal' => SchoolSetting::get('school_seal') ?: null,
            'principal_signature' => SchoolSetting::get('principal_signature') ?: null,
            SchoolSetting::HEAD_TITLE_SETTING => SchoolSetting::get(SchoolSetting::HEAD_TITLE_SETTING) ?: SchoolSetting::DEFAULT_HEAD_TITLE,
            SchoolSetting::HEAD_TITLE_BN_SETTING => SchoolSetting::get(SchoolSetting::HEAD_TITLE_BN_SETTING) ?: SchoolSetting::DEFAULT_HEAD_TITLE_BN,
            'admit_card_footer_text' => SchoolSetting::get('admit_card_footer_text', ''),
            AdmitCard::SHOW_QR_SETTING => AdmitCard::showsQrCode(),
            'marksheet_use_watermark' => (bool) SchoolSetting::get('marksheet_use_watermark', '0'),
            'marksheet_watermark_text' => SchoolSetting::get('marksheet_watermark_text', ''),
            'marksheet_use_logo' => (bool) SchoolSetting::get('marksheet_use_logo', '1'),
            'marksheet_footer_text' => SchoolSetting::get('marksheet_footer_text', ''),
            Marksheet::SHOW_QR_SETTING => Marksheet::showsQrCode(),
            Marksheet::SHOW_RANK_SETTING => Marksheet::showsRank(),
            Marksheet::HIDE_FAILED_RANK_SETTING => Marksheet::hidesFailedStudentsRank(),
            Marksheet::STUDENT_DOWNLOAD_SETTING => Marksheet::studentsCanDownload(),
            Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING => Exam::showsResultPublishedDate(),
            Marksheet::TITLE_WIDTH_SETTING => Marksheet::titleWidth(),
            MarksheetLayout::LOGO_POSITION_SETTING => MarksheetLayout::logoPosition()->value,
            ...MarksheetLayout::schoolFormState(),
            ...collect(LogoSheet::cases())->mapWithKeys(fn (LogoSheet $sheet): array => [
                $sheet->showSetting() => $sheet->showsLogo(),
                $sheet->positionSetting() => $sheet->logoPosition()->value,
            ])->all(),
            FeePayment::SHOW_QR_SETTING => FeePayment::showsQrCode(),
            ResultRule::DEFAULT_FULL_MARKS_SETTING => SchoolSetting::get(ResultRule::DEFAULT_FULL_MARKS_SETTING, ResultRule::DEFAULT_FULL_MARKS),
            MeritRankOrder::SETTING => MeritRankOrder::forClass(null)->value,
            CommonAttendanceSteps::OUT_OF_SETTING => CommonAttendanceSteps::outOf() + 0,
            CommonAttendanceSteps::PASS_MARKS_SETTING => CommonAttendanceSteps::passMarks() + 0,
            CommonAttendanceSteps::STEPS_SETTING => array_map(
                fn (array $step): array => ['min_percent' => $step['min_percent'] + 0, 'marks' => $step['marks'] + 0],
                CommonAttendanceSteps::steps(),
            ),
            ...array_combine(
                [SubjectMerge::PASS_RULE_SETTING, SubjectMerge::COMPONENT_PASS_RULE_SETTING, SubjectMerge::ABSENT_RULE_SETTING, SubjectMerge::ROUNDING_SETTING],
                array_map(fn (BackedEnum $rule): string => $rule->value, array_values(SubjectMerge::defaultRules())),
            ),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->disabled(! static::canEditSettings())
            ->components([
                Section::make('General')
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

                Section::make('Working Days')
                    ->schema([
                        CheckboxList::make('weekend_days')
                            ->label('Weekend Days')
                            ->options(WeekDay::options())
                            ->columns([
                                'default' => 2,  // mobile
                                'sm' => 4,        // tablet
                                'lg' => 7,        // laptop+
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

                Section::make('Branding')
                    ->description('Used across generated documents (admit cards, marksheets, transfer certificates, ID cards).')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('school_logo')
                            ->label('Institute Logo')
                            ->image()
                            ->disk('public')
                            ->directory('school-settings/documents')
                            ->visibility('public')
                            ->imageEditor(),
                        FileUpload::make('school_seal')
                            ->label('Institute Seal / Stamp')
                            ->image()
                            ->disk('public')
                            ->directory('school-settings/documents')
                            ->visibility('public')
                            ->imageEditor(),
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
                        FileUpload::make('principal_signature')
                            ->label('Head Signatory\'s Signature')
                            ->image()
                            ->disk('public')
                            ->directory('school-settings/documents')
                            ->visibility('public')
                            ->imageEditor(),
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

                Section::make('Result')
                    ->schema([
                        TextInput::make(ResultRule::DEFAULT_FULL_MARKS_SETTING)
                            ->label('Result Full Marks')
                            ->helperText('রেজাল্টের নিয়মে (Result Rules) পূর্ণমান না দিলে রেজাল্ট এই মানে তৈরি হবে')
                            ->numeric()
                            ->minValue(1)
                            ->required(),
                        Select::make(MeritRankOrder::SETTING)
                            ->label('Merit Position Order')
                            ->options(MeritRankOrder::class)
                            ->required()
                            ->helperText('মেরিট পজিশন কোনটা দেখে সাজানো হবে - প্রথমটা দিয়ে সাজানো হয়, সেটা সমান হলে দ্বিতীয়টা দেখা হয়। পাস করা শিক্ষার্থীরা সবসময় ফেল করাদের উপরে থাকে। কোনো ক্লাস চাইলে Classes → Edit থেকে নিজের জন্য আলাদা করতে পারে। পরিবর্তন পরের বার মেরিট পজিশন হিসাব করার সময় প্রযোজ্য।'),
                        Toggle::make(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING)
                            ->label('Show Result Published Date')
                            ->helperText('চালু থাকলে মার্কশিট, টেবুলেশন শিট, রেজাল্ট রিপোর্ট ও মার্কশিট যাচাইয়ের পেজে "Result Published: 23 December 2026"-এর মতো ফল প্রকাশের তারিখ দেখায় (পরীক্ষার "Result Published On" থেকে)। মার্কশিটে পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।'),
                    ]),

                Section::make('Attendance Marks')
                    ->description('রেজাল্টের নিয়মে (Result Rules) উপস্থিতির নম্বরের সাধারণ ধাপ - সব ক্লাস ও সব নিয়মের জন্য একবার লিখুন। নিয়মের উপস্থিতি অংশে "Use the common steps from Institute Settings" চালু থাকলে এই টেবিল থেকে নম্বর বসবে।')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make(CommonAttendanceSteps::OUT_OF_SETTING)
                            ->label('Steps Written For (marks)')
                            ->helperText('ধাপের নম্বরগুলো কত নম্বরের হিসাবে লেখা (যেমন ১০)। কোনো নিয়মে উপস্থিতির নম্বর আলাদা হলে (যেমন ৫) সব ধাপ ও পাস নম্বর অনুপাতে বসবে।')
                            ->numeric()
                            ->minValue(1)
                            ->live(onBlur: true)
                            ->required(),

                        TextInput::make(CommonAttendanceSteps::PASS_MARKS_SETTING)
                            ->label('Attendance Pass Marks')
                            ->helperText('নিয়মে উপস্থিতিতে "আলাদা পাস লাগবে" চালু থাকলে এর কম নম্বর পেলে সব বিষয়ে ফেল।')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(fn (Get $get): float => (float) ($get(CommonAttendanceSteps::OUT_OF_SETTING) ?: CommonAttendanceSteps::DEFAULT_OUT_OF))
                            ->required(),

                        Repeater::make(CommonAttendanceSteps::STEPS_SETTING)
                            ->label('Attendance Steps')
                            ->helperText('সবচেয়ে উঁচু যে ধাপে পৌঁছায় সেই নম্বর পাবে। যেমন ৯০% = ১০ আর ৮০% = ৯ হলে ৮৫% উপস্থিত শিক্ষার্থী পাবে ৯। সব ধাপের নিচে হলে ০।')
                            ->schema([
                                TextInput::make('min_percent')
                                    ->label('Present at least')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->suffix('%')
                                    ->required(),

                                TextInput::make('marks')
                                    ->label('Marks')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(fn (Get $get): float => (float) ($get('../../'.CommonAttendanceSteps::OUT_OF_SETTING) ?: CommonAttendanceSteps::DEFAULT_OUT_OF))
                                    ->required(),
                            ])
                            ->columns(2)
                            ->minItems(1)
                            ->addActionLabel('Add Step')
                            ->columnSpanFull(),
                    ]),

                Section::make('Merged Subjects')
                    ->description('দুইটা সাবজেক্ট মিলে একটা বিষয় (যেমন: বাংলা ১ম + ২য় পত্র = বাংলা) - সব মার্জের ডিফল্ট নিয়ম। কোনো মার্জে চাইলে ক্লাস বা পরীক্ষা থেকে আলাদা নিয়ম দেওয়া যায়।')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Select::make(SubjectMerge::PASS_RULE_SETTING)
                            ->label('Pass Rule')
                            ->options(MergedPassRule::class)
                            ->required(),
                        Select::make(SubjectMerge::COMPONENT_PASS_RULE_SETTING)
                            ->label('MCQ / CQ / Practical Pass')
                            ->helperText('শুধু যৌথ নম্বরে পাশের নিয়মে খাটে')
                            ->options(MergedComponentPassRule::class)
                            ->required(),
                        Select::make(SubjectMerge::ABSENT_RULE_SETTING)
                            ->label('Absent In One Paper')
                            ->options(MergedAbsentRule::class)
                            ->required(),
                        Select::make(SubjectMerge::ROUNDING_SETTING)
                            ->label('Rounding')
                            ->helperText('যৌথ নম্বর (১০০-তে) রাউন্ড হয়, গ্রেড আসে রাউন্ড করা নম্বর থেকে')
                            ->options(ResultRounding::class)
                            ->required(),
                    ]),

                Section::make('Admit Card')
                    ->schema([
                        TextInput::make('admit_card_footer_text')
                            ->label('Footer Text'),
                        Toggle::make(AdmitCard::SHOW_QR_SETTING)
                            ->label('Show Verification QR Code')
                            ->helperText('স্ক্যান করলে কার্ডটি আসল কিনা দেখা যায় - ছবি, নাম, রোল ও পরীক্ষা। পরিবর্তন নতুন জেনারেট করা কার্ডে প্রযোজ্য।'),
                    ]),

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

                ...array_map(self::logoSheetSection(...), LogoSheet::cases()),

                Section::make('Fee Payment Slip')
                    ->schema([
                        Toggle::make(FeePayment::SHOW_QR_SETTING)
                            ->label('Show Verification QR Code')
                            ->helperText('স্ক্যান করলে বা কোড দিয়ে প্রতিষ্ঠানের হিসাবে থাকা আসল পেমেন্ট দেখা যায় - জাল বা ঘষামাজা করা রসিদ ধরা পড়ে।'),
                    ]),
            ])
            ->statePath('data');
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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save Settings')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (): bool => static::canEditSettings())
                ->action('save'),
        ];
    }

    public function save(): void
    {
        $this->authorizeSettingsEdit();

        $data = $this->form->getState();

        SchoolSetting::set('school_name', $data['school_name']);
        SchoolSetting::set(SchoolSetting::SCHOOL_NAME_BN_SETTING, trim((string) ($data[SchoolSetting::SCHOOL_NAME_BN_SETTING] ?? '')));
        SchoolSetting::set(SchoolSetting::SCHOOL_CODE_SETTING, (string) (int) $data[SchoolSetting::SCHOOL_CODE_SETTING]);
        SchoolSetting::set('weekend_days', json_encode($data['weekend_days'] ?? []));
        SchoolSetting::set(AcademicSession::COLLEGE_START_MONTH_SETTING, (string) (int) $data[AcademicSession::COLLEGE_START_MONTH_SETTING]);
        SchoolSetting::set('school_logo', $data['school_logo'] ?? '');
        SchoolSetting::set('school_address', $data['school_address'] ?? '');
        SchoolSetting::set(SchoolSetting::SCHOOL_ADDRESS_BN_SETTING, trim((string) ($data[SchoolSetting::SCHOOL_ADDRESS_BN_SETTING] ?? '')));
        SchoolSetting::set(SchoolSetting::EIIN_SETTING, trim((string) ($data[SchoolSetting::EIIN_SETTING] ?? '')));
        SchoolSetting::set('school_established_year', $data['school_established_year'] ?? '');
        SchoolSetting::set('school_seal', $data['school_seal'] ?? '');
        SchoolSetting::set('principal_signature', $data['principal_signature'] ?? '');
        SchoolSetting::set(SchoolSetting::HEAD_TITLE_SETTING, $data[SchoolSetting::HEAD_TITLE_SETTING]);
        SchoolSetting::set(SchoolSetting::HEAD_TITLE_BN_SETTING, $data[SchoolSetting::HEAD_TITLE_BN_SETTING] ?? '');
        SchoolSetting::set('admit_card_footer_text', $data['admit_card_footer_text'] ?? '');
        SchoolSetting::set(AdmitCard::SHOW_QR_SETTING, ($data[AdmitCard::SHOW_QR_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set('marksheet_use_watermark', $data['marksheet_use_watermark'] ? '1' : '0');
        SchoolSetting::set('marksheet_watermark_text', $data['marksheet_watermark_text'] ?? '');
        SchoolSetting::set('marksheet_use_logo', $data['marksheet_use_logo'] ? '1' : '0');
        if (filled($logoPosition = $data[MarksheetLayout::LOGO_POSITION_SETTING] ?? null)) {
            SchoolSetting::set(MarksheetLayout::LOGO_POSITION_SETTING, $logoPosition instanceof BackedEnum ? $logoPosition->value : $logoPosition);
        }
        SchoolSetting::set('marksheet_footer_text', $data['marksheet_footer_text'] ?? '');
        SchoolSetting::set(Marksheet::SHOW_QR_SETTING, ($data[Marksheet::SHOW_QR_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(Marksheet::SHOW_RANK_SETTING, ($data[Marksheet::SHOW_RANK_SETTING] ?? false) ? '1' : '0');
        if (array_key_exists(Marksheet::HIDE_FAILED_RANK_SETTING, $data)) {
            SchoolSetting::set(Marksheet::HIDE_FAILED_RANK_SETTING, $data[Marksheet::HIDE_FAILED_RANK_SETTING] ? '1' : '0');
        }
        SchoolSetting::set(Marksheet::STUDENT_DOWNLOAD_SETTING, ($data[Marksheet::STUDENT_DOWNLOAD_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING, ($data[Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(Marksheet::TITLE_WIDTH_SETTING, (string) (int) $data[Marksheet::TITLE_WIDTH_SETTING]);
        MarksheetLayout::saveSchoolSettings($data);

        foreach (LogoSheet::cases() as $sheet) {
            SchoolSetting::set($sheet->showSetting(), ($data[$sheet->showSetting()] ?? false) ? '1' : '0');

            // Hidden, so left as it was, while the logo is switched off.
            if (filled($logoPosition = $data[$sheet->positionSetting()] ?? null)) {
                SchoolSetting::set($sheet->positionSetting(), $logoPosition instanceof BackedEnum ? $logoPosition->value : $logoPosition);
            }
        }

        SchoolSetting::set(FeePayment::SHOW_QR_SETTING, ($data[FeePayment::SHOW_QR_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(ResultRule::DEFAULT_FULL_MARKS_SETTING, $data[ResultRule::DEFAULT_FULL_MARKS_SETTING]);
        SchoolSetting::set(MeritRankOrder::SETTING, $data[MeritRankOrder::SETTING] instanceof BackedEnum ? $data[MeritRankOrder::SETTING]->value : $data[MeritRankOrder::SETTING]);
        SchoolSetting::set(CommonAttendanceSteps::OUT_OF_SETTING, (string) ((float) $data[CommonAttendanceSteps::OUT_OF_SETTING] + 0));
        SchoolSetting::set(CommonAttendanceSteps::PASS_MARKS_SETTING, (string) ((float) $data[CommonAttendanceSteps::PASS_MARKS_SETTING] + 0));
        SchoolSetting::set(CommonAttendanceSteps::STEPS_SETTING, json_encode(CommonAttendanceSteps::normalize($data[CommonAttendanceSteps::STEPS_SETTING] ?? [])));

        $previousMergeRules = SubjectMerge::defaultRules();

        foreach ([SubjectMerge::PASS_RULE_SETTING, SubjectMerge::COMPONENT_PASS_RULE_SETTING, SubjectMerge::ABSENT_RULE_SETTING, SubjectMerge::ROUNDING_SETTING] as $key) {
            SchoolSetting::set($key, $data[$key] instanceof BackedEnum ? $data[$key]->value : $data[$key]);
        }

        // Class merges that leave a rule empty follow these settings - so do their exams.
        if (SubjectMerge::defaultRules() !== $previousMergeRules) {
            app(SyncClassSubjectMergesAction::class)->handle();
        }

        Notification::make()
            ->title('Settings saved.')
            ->success()
            ->send();

        $this->warnAboutRulesNotFittingAttendanceSteps();
    }

    /**
     * Rules that use the common attendance steps but give attendance other
     * marks than the table is written for - scaled, and the admin told.
     */
    private function warnAboutRulesNotFittingAttendanceSteps(): void
    {
        $rules = CommonAttendanceSteps::rulesNotFitting();

        if ($rules->isEmpty()) {
            return;
        }

        Notification::make()
            ->title('উপস্থিতির নম্বর মিলছে না')
            ->body('উপস্থিতির ধাপ '.(CommonAttendanceSteps::outOf() + 0).' নম্বরের হিসাবে লেখা, কিন্তু এই নিয়মগুলোতে উপস্থিতির নম্বর আলাদা: '
                .$rules->map(fn (array $rule): string => "{$rule['name']} ({$rule['marks']})")->implode(', ')
                .'। নিয়মগুলোতে উপস্থিতির ভাগ বদলান - না বদলালে ধাপের নম্বর অনুপাতে বসবে।')
            ->warning()
            ->persistent()
            ->send();
    }
}
