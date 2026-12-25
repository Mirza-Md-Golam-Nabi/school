<?php

namespace App\Filament\Resources\StudentCertificates\Schemas;

use App\Actions\StudentCertificates\ResolveTestimonialClassesAction;
use App\Enums\BoardExam;
use App\Enums\EducationBoard;
use App\Enums\StudentConduct;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Models\StudentProfile;
use App\Support\CertificateSettings;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The fields asked for when a testimonial is issued to one student.
 */
class TestimonialForm
{
    /**
     * @return array<int, Component>
     */
    public static function components(StudentProfile $student): array
    {
        $classes = app(ResolveTestimonialClassesAction::class)->forStudent($student);
        $needsBoardResult = fn (?string $classKey): bool => CertificateSettings::hasBoardExam($classes->get((string) $classKey)['class'] ?? null);
        $firstKey = $classes->keys()->first();

        return [
            Select::make('class_key')
                ->label('কোন শ্রেণি পাস')
                ->options($classes->map(self::classLabel(...))->all())
                ->default($firstKey)
                ->placeholder($classes->isEmpty() ? 'দেওয়ার মতো শ্রেণি নেই' : null)
                ->helperText($classes->isEmpty() ? 'এই শিক্ষার্থী প্রশংসাপত্র দেওয়া হয় এমন কোনো শ্রেণিতে এখানে পড়েনি।' : null)
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set, ?string $state) => $set('has_board_result', $needsBoardResult($state))),
            self::conductSelect(),
            Toggle::make('has_board_result')
                ->label('বোর্ড পরীক্ষার ফল ছাপা হবে')
                ->helperText('এসএসসি / এইচএসসি বা সমমানের ফল। বন্ধ থাকলে স্কুলের পরীক্ষার ফল ছাপা হয়।')
                ->default($needsBoardResult($firstKey))
                ->live(),
            Grid::make(2)
                ->visible(fn (Get $get): bool => (bool) $get('has_board_result'))
                ->schema([
                    Select::make('board_exam')
                        ->label('পরীক্ষা')
                        ->options(BoardExam::class)
                        ->required(),
                    Select::make('board')
                        ->label('বোর্ড')
                        ->options(EducationBoard::class)
                        ->required(),
                    TextInput::make('board_year')
                        ->label('পাসের সাল')
                        ->integer()
                        ->minValue(1980)
                        ->maxValue(now()->year)
                        ->default(now()->year)
                        ->required(),
                    TextInput::make('board_gpa')
                        ->label('জিপিএ')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(5)
                        ->required(),
                    TextInput::make('board_roll')
                        ->label('বোর্ড রোল নং')
                        ->maxLength(32),
                    TextInput::make('board_registration_no')
                        ->label('রেজিস্ট্রেশন নং')
                        ->default($student->registration_no)
                        ->maxLength(32),
                ]),
        ];
    }

    public static function conductSelect(): Select
    {
        return Select::make('conduct')
            ->label('আচরণ ও চরিত্র')
            ->options(StudentConduct::class)
            ->default(StudentConduct::Good->value)
            ->required();
    }

    /**
     * The submitted form as IssueTestimonialAction takes it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function dataFrom(array $data): array
    {
        return [
            'class_key' => $data['class_key'] ?? null,
            'conduct' => StudentConduct::from(CertificateActions::enumValue($data['conduct'])),
            'issue_date' => $data['issue_date'] ?? null,
            'board' => ($data['has_board_result'] ?? false) ? [
                'exam' => BoardExam::from(CertificateActions::enumValue($data['board_exam'])),
                'board' => EducationBoard::from(CertificateActions::enumValue($data['board'])),
                'year' => $data['board_year'],
                'gpa' => $data['board_gpa'],
                'roll' => $data['board_roll'] ?? null,
                'registration_no' => $data['board_registration_no'] ?? null,
            ] : null,
        ];
    }

    /**
     * "Class 5 (2026) - পাস, জিপিএ 4.50"
     *
     * @param  array<string, mixed>  $class
     */
    private static function classLabel(array $class): string
    {
        $result = match ($class['passed']) {
            true => 'পাস'.($class['gpa'] !== null ? ', জিপিএ '.number_format($class['gpa'], 2) : ''),
            false => 'পাস করেনি',
            null => 'প্রকাশিত ফল নেই',
        };

        return "{$class['class']->name} ({$class['class']->sessionLabel($class['session_year'])}) - {$result}";
    }
}
