<?php

namespace App\Filament\Resources\Classes\Schemas;

use App\Enums\BatchYear;
use App\Enums\ClassLevel;
use App\Enums\PromotionRollPolicy;
use App\Models\TeacherProfile;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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
                Radio::make('has_section')
                    ->label('Has Section?')
                    ->required()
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
                    ->helperText('এই ক্লাস থেকে promote / repeat করার সময় নতুন রোল কীভাবে বসবে। Promotion পেজে রোল সবসময় হাতে বদলানো যায়।'),
                Select::make('batch_year')
                    ->label('Batch Session')
                    ->options(BatchYear::class)
                    ->placeholder('নেই - শুধু শিক্ষাবর্ষ দেখাবে')
                    ->helperText('SSC (Class 9-10) ও HSC (Class 11-12)-এর ক্লাসে ছাত্রের সেশন হলো ভর্তি সেশন, যা promotion-এ বদলায় না। যেমন এখনকার Class 12-এর সেশন 2025-26। অন্য ক্লাসে খালি রাখুন।'),
                Radio::make('is_active')
                    ->label('Is Active?')
                    ->default(true)
                    ->boolean()
                    ->inline()
                    ->inlineLabel(false),
            ]);
    }
}
