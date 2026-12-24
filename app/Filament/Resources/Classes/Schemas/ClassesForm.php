<?php

namespace App\Filament\Resources\Classes\Schemas;

use App\Enums\BatchYear;
use App\Enums\BookedRollAction;
use App\Enums\ClassLevel;
use App\Enums\ClassTeacherSignatureMode;
use App\Enums\MeritRankOrder;
use App\Enums\PromotionRollPolicy;
use App\Enums\PromotionRollScope;
use App\Models\FeePackage;
use App\Models\TeacherProfile;
use App\Support\MarksheetLayout;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ClassesForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->placeholder('Enter Class Name')
                    ->helperText('Ex: Class 1, Class 2'),
                TextInput::make('name_bn')
                    ->label('Class Name (Bengali)')
                    ->placeholder('যেমন: প্রথম শ্রেণি, দ্বিতীয় শ্রেণি'),
                Select::make('level')
                    ->options(ClassLevel::options())
                    ->required(),
                TextInput::make('order')
                    ->required()
                    ->numeric()
                    ->default(0),
                Select::make('class_teacher_id')
                    ->label('Class Teacher')
                    ->options(fn () => TeacherProfile::dropdownOptions())
                    ->searchable()
                    ->helperText('This teacher is authorized to mark attendance for this class. If another teacher marks it instead, admins and this teacher are notified.'),
                Checkbox::make('class_teacher_can_create_students')
                    ->label('ক্লাস টিচার নতুন Student তৈরি করতে পারবেন')
                    ->default(true)
                    ->helperText('চালু থাকলে Teacher প্যানেলের "My Class Students" পেজ থেকে ক্লাস টিচার এই ক্লাসে নতুন student যোগ করতে পারবেন।'),
                Checkbox::make('class_teacher_can_edit_students')
                    ->label('ক্লাস টিচার Student-এর তথ্য এডিট করতে পারবেন')
                    ->default(true)
                    ->helperText('চালু থাকলে ক্লাস টিচার এই ক্লাসের student-এর তথ্য ও Status বদলাতে পারবেন। Student ID বদলানো বা student মুছে ফেলা যাবে না।'),
                Select::make('default_fee_package_id')
                    ->label('Default Admission Package')
                    ->relationship('defaultFeePackage', 'name', fn ($query) => $query->active()->orderBy('name'))
                    ->placeholder('নেই')
                    ->helperText('এই ক্লাসে নতুন student ভর্তির সময় "Admission Fee" ধাপে এই প্যাকেজ নিজে থেকে বাছাই হয়ে থাকবে। খালি রাখলে কোনো প্যাকেজ বসবে না।')
                    ->visible(fn (): bool => FeePackage::active()->exists()),
                Radio::make('has_section')
                    ->label('Has Section?')
                    ->required()
                    ->live()
                    ->default(false)
                    ->boolean()
                    ->inline()
                    ->inlineLabel(false),
                Radio::make('has_group')
                    ->label('Has Group?')
                    ->required()
                    ->default(false)
                    ->boolean()
                    ->inline()
                    ->inlineLabel(false),
                Select::make('promotion_roll_policy')
                    ->label('Roll On Promotion')
                    ->options(PromotionRollPolicy::class)
                    ->default(PromotionRollPolicy::Merit)
                    ->required()
                    ->live()
                    ->helperText('এই ক্লাস থেকে promote / repeat করার সময় নতুন রোল কীভাবে বসবে। "পাস করলে Merit" ছাড়া অন্য নিয়মে Promotion পেজে রোল সবসময় হাতে বদলানো যায়।'),
                Section::make('Promotion Roll Settings')
                    ->description('পাস করা ছাত্ররা merit অনুযায়ী রোল পায় (এই রোলগুলো তাদের জন্য সংরক্ষিত থাকে); ফেল করা ছাত্রদের মধ্যে যে আগে ভর্তি হয় সে পরের ফাঁকা রোল পায়।')
                    ->visible(fn (Get $get): bool => self::policyValue($get('promotion_roll_policy')) === PromotionRollPolicy::MeritThenSerial->value)
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('promotion_roll_scope')
                            ->label('রোলের হিসাব')
                            ->options(PromotionRollScope::class)
                            ->default(PromotionRollScope::WholeClass)
                            ->required()
                            ->helperText('নতুন ক্লাসের রোল কীভাবে গোনা হবে। নতুন ক্লাসে section বা group না থাকলে পুরো ক্লাস ধরা হয়। Group অনুযায়ী হলে সবাইকে promote করার পর "Group অনুযায়ী রোল সাজান" চাপুন।'),
                        Select::make('promotion_booked_roll_action')
                            ->label('বুক রোল আবার দিলে')
                            ->options(BookedRollAction::class)
                            ->default(BookedRollAction::Block)
                            ->required()
                            ->helperText('পাস করা ছাত্রদের জন্য সংরক্ষিত রোল, বা অন্য কাউকে দেওয়া রোল আবার দিলে।'),
                        Toggle::make('promotion_passed_roll_editable')
                            ->label('পাস করা ছাত্রের রোল Promotion পেজে বদলানো যাবে')
                            ->default(false),
                        Toggle::make('promotion_repeat_next_roll')
                            ->label('Repeat করা ছাত্রও পরের ফাঁকা রোল পাবে')
                            ->helperText('বন্ধ থাকলে Repeat করা ছাত্রের রোল খালি থাকবে - হাতে লিখতে হবে।')
                            ->default(true),
                    ]),
                Select::make('batch_year')
                    ->label('Batch Session')
                    ->options(BatchYear::class)
                    ->placeholder('নেই - শুধু শিক্ষাবর্ষ দেখাবে')
                    ->helperText('SSC (Class 9-10) ও HSC (Class 11-12)-এর ক্লাসে ছাত্রের সেশন হলো ভর্তি সেশন, যা promotion-এ বদলায় না। যেমন এখনকার Class 12-এর সেশন 2025-26। অন্য ক্লাসে খালি রাখুন।'),
                Select::make('merit_rank_order')
                    ->label('Merit Position Order')
                    ->options(MeritRankOrder::class)
                    ->placeholder('Institute Settings অনুযায়ী')
                    ->helperText('এই ক্লাসের মেরিট পজিশন কোনটা দেখে সাজানো হবে। খালি রাখলে Institute Settings-এর নিয়ম চলবে। পরিবর্তন পরের বার মেরিট পজিশন হিসাব করার সময় প্রযোজ্য।'),
                Radio::make('is_active')
                    ->label('Is Active?')
                    ->default(true)
                    ->boolean()
                    ->inline()
                    ->inlineLabel(false),
                Section::make('Class Teacher Signature')
                    ->description('"সেকশন অনুযায়ী" দিলে প্রতিটা সেকশনের নিজের ক্লাস টিচারের সিগনেচার বসবে। কোন সেকশনের টিচার কে এবং কার সিগনেচার বসবে, তা নিচের Sections তালিকায় ঠিক করুন। মার্কশিটের পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।')
                    ->visible(fn (Get $get): bool => (bool) $get('has_section'))
                    ->schema([
                        Radio::make('marksheet_teacher_signature')
                            ->label('মার্কশিটে')
                            ->options(ClassTeacherSignatureMode::class)
                            ->default(ClassTeacherSignatureMode::ClassTeacher)
                            ->required(),
                        Radio::make('exam_sheet_teacher_signature')
                            ->label('Tabulation Sheet ও Exam Report-এ')
                            ->options(ClassTeacherSignatureMode::class)
                            ->default(ClassTeacherSignatureMode::ClassTeacher)
                            ->required(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
                Section::make('Marksheet')
                    ->description('শুধু এই ক্লাসের মার্কশিটের জন্য কলামের নাম, কোন কলাম লুকানো থাকবে, কত-এর মধ্যে (৮০/১০০) দেখাবে কিনা, রূপান্তরিত নম্বরের দশমিক দেখাবে কিনা ও পৃষ্ঠার দিক। খালি বা "Institute Settings অনুযায়ী" রাখলে Institute Settings-এর সেটিং চলবে। পরিবর্তন নতুন জেনারেট করা মার্কশিটে প্রযোজ্য।')
                    ->collapsible()
                    ->collapsed()
                    ->schema(MarksheetLayout::formComponents(forClass: true))
                    ->columnSpanFull(),
            ]);
    }

    /**
     * The Select holds the plain string straight after filling and the enum
     * once touched - compare by value either way.
     */
    private static function policyValue(mixed $policy): ?string
    {
        return $policy instanceof PromotionRollPolicy ? $policy->value : $policy;
    }
}
