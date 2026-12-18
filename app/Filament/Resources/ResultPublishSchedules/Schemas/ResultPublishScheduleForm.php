<?php

namespace App\Filament\Resources\ResultPublishSchedules\Schemas;

use App\Models\ExamType;
use App\Support\AcademicSession;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ResultPublishScheduleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('exam_type_id')
                    ->label('Exam Type')
                    ->options(fn (): array => ExamType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('session_year', $get('session_year')),
                    )
                    ->validationMessages(['unique' => 'এই পরীক্ষা ও সেশনের শিডিউল আগে থেকেই আছে - সেটাই Edit করুন।']),

                Select::make('session_year')
                    ->label('Session Year')
                    ->options(fn (): array => AcademicSession::optionsFor())
                    ->default(fn (): int => AcademicSession::currentYearFor())
                    ->required(),

                DateTimePicker::make('publish_at')
                    ->label('Publish At')
                    ->helperText('এই সময়ে এই পরীক্ষার সব ক্লাসের রেজাল্ট নিজে থেকে পাবলিশ হবে। যে ক্লাসের মার্কস বাকি থাকবে, শুধু সেটা আটকে যাবে। কোনো ক্লাসের পরীক্ষায় আলাদা সময় দেওয়া থাকলে সেটা সেই সময়েই পাবলিশ হবে।')
                    ->native(false)
                    ->seconds(false)
                    ->minDate(now())
                    ->after('now')
                    ->validationMessages(['after' => 'ভবিষ্যতের একটা সময় দিন।'])
                    ->required(),
            ]);
    }
}
