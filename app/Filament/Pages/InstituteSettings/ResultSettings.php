<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Actions\SyncClassSubjectMergesAction;
use App\Enums\MergedAbsentRule;
use App\Enums\MergedComponentPassRule;
use App\Enums\MergedPassRule;
use App\Enums\MeritRankOrder;
use App\Enums\ResultRounding;
use App\Models\Exam;
use App\Models\ResultRule;
use App\Models\SchoolSetting;
use App\Models\SubjectMerge;
use App\Support\CommonAttendanceSteps;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * How results are worked out for the whole institute: full marks, merit
 * order, the common attendance steps and the merged-subject rules.
 */
class ResultSettings extends InstituteSettingsPage
{
    protected static ?string $slug = 'institute-settings/result';

    protected static ?string $navigationLabel = 'Result Settings';

    protected static ?string $title = 'Result Settings';

    protected static ?int $navigationSort = 4;

    /**
     * The merged-subject rule settings, in form order.
     *
     * @var list<string>
     */
    private const array MERGE_RULE_SETTINGS = [
        SubjectMerge::PASS_RULE_SETTING,
        SubjectMerge::COMPONENT_PASS_RULE_SETTING,
        SubjectMerge::ABSENT_RULE_SETTING,
        SubjectMerge::ROUNDING_SETTING,
    ];

    protected function formState(): array
    {
        return [
            ResultRule::DEFAULT_FULL_MARKS_SETTING => SchoolSetting::get(ResultRule::DEFAULT_FULL_MARKS_SETTING, ResultRule::DEFAULT_FULL_MARKS),
            MeritRankOrder::SETTING => MeritRankOrder::forClass(null)->value,
            Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING => Exam::showsResultPublishedDate(),
            CommonAttendanceSteps::OUT_OF_SETTING => CommonAttendanceSteps::outOf() + 0,
            CommonAttendanceSteps::PASS_MARKS_SETTING => CommonAttendanceSteps::passMarks() + 0,
            CommonAttendanceSteps::STEPS_SETTING => array_map(
                fn (array $step): array => ['min_percent' => $step['min_percent'] + 0, 'marks' => $step['marks'] + 0],
                CommonAttendanceSteps::steps(),
            ),
            ...array_combine(
                self::MERGE_RULE_SETTINGS,
                array_map(fn (BackedEnum $rule): string => $rule->value, array_values(SubjectMerge::defaultRules())),
            ),
        ];
    }

    protected function formComponents(): array
    {
        return [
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
        ];
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set(ResultRule::DEFAULT_FULL_MARKS_SETTING, $data[ResultRule::DEFAULT_FULL_MARKS_SETTING]);
        SchoolSetting::set(MeritRankOrder::SETTING, $data[MeritRankOrder::SETTING] instanceof BackedEnum ? $data[MeritRankOrder::SETTING]->value : $data[MeritRankOrder::SETTING]);
        SchoolSetting::set(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING, ($data[Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING] ?? false) ? '1' : '0');
        SchoolSetting::set(CommonAttendanceSteps::OUT_OF_SETTING, (string) ((float) $data[CommonAttendanceSteps::OUT_OF_SETTING] + 0));
        SchoolSetting::set(CommonAttendanceSteps::PASS_MARKS_SETTING, (string) ((float) $data[CommonAttendanceSteps::PASS_MARKS_SETTING] + 0));
        SchoolSetting::set(CommonAttendanceSteps::STEPS_SETTING, json_encode(CommonAttendanceSteps::normalize($data[CommonAttendanceSteps::STEPS_SETTING] ?? [])));

        $previousMergeRules = SubjectMerge::defaultRules();

        foreach (self::MERGE_RULE_SETTINGS as $key) {
            SchoolSetting::set($key, $data[$key] instanceof BackedEnum ? $data[$key]->value : $data[$key]);
        }

        // Class merges that leave a rule empty follow these settings - so do their exams.
        if (SubjectMerge::defaultRules() !== $previousMergeRules) {
            app(SyncClassSubjectMergesAction::class)->handle();
        }
    }

    /**
     * Rules that use the common attendance steps but give attendance other
     * marks than the table is written for - scaled, and the admin told.
     */
    protected function afterSave(): void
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
