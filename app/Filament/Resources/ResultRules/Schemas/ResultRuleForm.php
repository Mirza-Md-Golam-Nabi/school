<?php

namespace App\Filament\Resources\ResultRules\Schemas;

use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceMarksPlacement;
use App\Enums\CountMethod;
use App\Enums\ResultComponentSource;
use App\Enums\ResultFullMarksMode;
use App\Enums\ResultRounding;
use App\Models\ExamType;
use App\Models\ResultRule;
use App\Models\ResultRuleComponent;
use App\Support\CommonAttendanceSteps;
use BackedEnum;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ResultRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Rule'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Rule Name'))
                            ->placeholder(__('e.g. Half Yearly with Tutorial and Attendance'))
                            ->required()
                            ->maxLength(255),

                        Select::make('classes')
                            ->label(__('Classes'))
                            ->helperText(self::bn('A class can have one rule for each exam - e.g. one for Half Yearly and another for Yearly.'))
                            ->relationship('classes', 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->orderBy($query->qualifyColumn('order')))
                            ->multiple()
                            ->preload()
                            ->required()
                            ->rules([
                                fn (Get $get, ?ResultRule $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                    $taken = ResultRule::classesTakenByOtherRules((array) $value, $get('target_exam_type_id'), $record?->id);

                                    if ($taken->isNotEmpty()) {
                                        $fail(self::bn('These classes already have a rule for this exam: :classes', ['classes' => $taken->implode(', ')]));
                                    }
                                },
                            ]),

                        Select::make('target_exam_type_id')
                            ->label(__('Result Of'))
                            ->helperText(self::bn('The exam whose result this rule makes (e.g. Half Yearly). It must also be one of the parts below.'))
                            ->relationship('targetExamType', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('full_marks_mode')
                            ->label(__('Result out of'))
                            ->helperText(fn (Get $get): string => self::usesSubjectFullMarks($get)
                                ? self::bn('Each subject keeps its own Total Marks in the exam - a 30-mark subject stays out of 30, a 50-mark one out of 50.')
                                : self::bn('Every subject is turned into the Full Marks below - a 30-mark subject becomes out of 100.'))
                            ->options(ResultFullMarksMode::class)
                            ->default(ResultFullMarksMode::Fixed->value)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),

                        TextInput::make('full_marks')
                            ->label(__('Full Marks'))
                            ->helperText(fn (Get $get): string => self::usesSubjectFullMarks($get)
                                ? self::bn('Attendance steps, pass marks and hand-written attendance numbers are written for a subject of this many marks; other subjects get them in proportion. Leave empty to use the Institute Settings full marks.')
                                : self::bn('The result is out of this many marks. Leave empty to use the Institute Settings full marks.'))
                            ->placeholder(fn (): string => (string) ResultRule::make()->resolvedFullMarks())
                            ->numeric()
                            ->minValue(1)
                            ->live(onBlur: true),

                        Select::make('rounding')
                            ->label(__('Rounding'))
                            ->options(ResultRounding::class)
                            ->default(ResultRounding::Decimal)
                            ->required(),

                        Toggle::make('round_each_component')
                            ->label(__('Round each part too'))
                            ->helperText(self::bn('Off: only the final total is rounded. On: each part (e.g. Half Yearly 50.25) is rounded first, then added up.'))
                            ->default(false),
                    ]),

                Section::make(__('Parts'))
                    ->description(self::bn('What the result is made of and how much each part gives. All parts together must make 100%. With Full Marks 100, 15% = 15 marks. Attendance added only to the grand total has no share - it has its own maximum marks.'))
                    ->schema([
                        Repeater::make('components')
                            ->relationship()
                            ->hiddenLabel()
                            ->orderColumn('sort_order')
                            ->itemLabel(fn (array $state): string => self::itemLabel($state))
                            ->schema(self::componentFields())
                            ->columns(['default' => 1, 'md' => 3])
                            ->defaultItems(2)
                            ->minItems(1)
                            ->addActionLabel(__('Add Part'))
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => ResultRuleComponent::normalizeFormData($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => ResultRuleComponent::normalizeFormData($data))
                            ->rules([
                                fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $problem = self::inBangla(fn (): ?string => ResultRule::componentsProblem((array) $value, $get('target_exam_type_id')));

                                    if ($problem) {
                                        $fail($problem);
                                    }
                                },
                            ]),
                    ]),

                Section::make(__('Show each part\'s marks'))
                    ->description(self::bn('Print each part (e.g. Tutorial / Half Yearly / Attendance) in its own column, beside the total.'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        Toggle::make('show_on_marksheet')
                            ->label(__('Marksheet'))
                            ->helperText(self::bn('A column for each part on the marksheet and the student\'s result page.'))
                            ->default(true),

                        Toggle::make('show_on_tabulation_sheet')
                            ->label(__('Tabulation Sheet'))
                            ->helperText(self::bn('Each part\'s marks under every subject\'s total.'))
                            ->default(false),

                        Toggle::make('show_on_result_report')
                            ->label(__('Result Report'))
                            ->helperText(self::bn('How many students failed in each part.'))
                            ->default(false),
                    ]),
            ]);
    }

    /**
     * @return list<mixed>
     */
    private static function componentFields(): array
    {
        $isAttendance = fn (Get $get): bool => ResultRuleComponent::sourceOf(['source' => $get('source')]) === ResultComponentSource::Attendance;
        $isExam = fn (Get $get): bool => ! $isAttendance($get);
        $isManualAttendance = fn (Get $get): bool => $isAttendance($get) && ResultRuleComponent::attendanceInputOf(['attendance_input' => $get('attendance_input')])->isManual();
        $isCalculatedAttendance = fn (Get $get): bool => $isAttendance($get) && ! $isManualAttendance($get);
        $isSlab = fn (Get $get): bool => $isCalculatedAttendance($get) && self::enumValue($get('attendance_method')) === AttendanceMarksMethod::Slab->value;
        $usesCommonSteps = fn (Get $get): bool => $isSlab($get) && (bool) $get('use_common_attendance_steps');
        $isGrandTotal = fn (Get $get): bool => $isAttendance($get) && ResultRuleComponent::attendancePlacementOf(['attendance_placement' => $get('attendance_placement')])->isGrandTotal();
        $hasShare = fn (Get $get): bool => ! $isGrandTotal($get);

        return [
            Select::make('source')
                ->label(__('Marks From'))
                ->options(ResultComponentSource::class)
                ->default(ResultComponentSource::Exam->value)
                ->selectablePlaceholder(false)
                ->live(),

            Select::make('exam_type_id')
                ->label(__('Exam Type'))
                ->options(fn () => ExamType::where('is_active', true)->pluck('name', 'id'))
                ->searchable()
                ->required($isExam)
                ->visible($isExam)
                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),

            Select::make('attendance_placement')
                ->label(__('Attendance marks are added'))
                ->helperText(fn (Get $get): string => $isGrandTotal($get)
                    ? self::bn('Once to the student\'s grand total, out of the maximum marks below. No subject\'s marks, grade or the GPA change.')
                    : self::bn('Inside every subject, as the share below of the subject\'s full marks.'))
                ->options(AttendanceMarksPlacement::class)
                ->default(AttendanceMarksPlacement::EachSubject->value)
                ->selectablePlaceholder(false)
                ->visible($isAttendance)
                ->live()
                ->columnSpan(['default' => 1, 'md' => 2]),

            TextInput::make('weight_percent')
                ->label(__('Share'))
                ->numeric()
                ->minValue(0.01)
                ->maxValue(100)
                ->suffix('%')
                ->live(onBlur: true)
                ->helperText(fn (Get $get): ?string => self::shareInMarks($get))
                ->visible($hasShare)
                ->required($hasShare),

            TextInput::make('max_marks')
                ->label(__('Maximum Marks'))
                ->helperText(self::bn('E.g. 15 - the most a student can get for attendance.'))
                ->numeric()
                ->minValue(0.01)
                ->live(onBlur: true)
                ->visible($isGrandTotal)
                ->required($isGrandTotal),

            Toggle::make('must_pass')
                ->label(__('Must pass separately'))
                ->helperText(fn (Get $get): string => match (true) {
                    $isGrandTotal($get) => self::bn('Below the pass marks in attendance, the student fails overall - no subject fails.'),
                    $isAttendance($get) => self::bn('Below the pass marks in attendance, every subject fails.'),
                    default => self::bn('Below the subject\'s Pass Mark in this exam, the subject fails - however high the total.'),
                })
                ->live()
                ->inline(false),

            Select::make('count_method')
                ->label(__('Several exams of this type'))
                ->helperText(self::bn('E.g. Tutorial-1 and Tutorial-2. Empty = as set on the Exam Type.'))
                ->options([
                    CountMethod::All->value => __('Average of all'),
                    CountMethod::BestN->value => __('Average of the best few'),
                ])
                ->placeholder(__('As set on the Exam Type'))
                ->visible($isExam)
                ->live(),

            TextInput::make('best_n_count')
                ->label(__('How many of the best'))
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(20)
                ->visible(fn (Get $get): bool => $isExam($get) && self::enumValue($get('count_method')) === CountMethod::BestN->value)
                ->required(fn (Get $get): bool => $isExam($get) && self::enumValue($get('count_method')) === CountMethod::BestN->value),

            Select::make('attendance_input')
                ->label(__('Attendance marks come from'))
                ->helperText(fn (Get $get): string => match (ResultRuleComponent::attendanceInputOf(['attendance_input' => $get('attendance_input')])) {
                    AttendanceMarksInput::ManualForAll => self::bn('The class teacher writes one number per student on the Attendance Totals page; it counts in every subject.'),
                    AttendanceMarksInput::ManualPerSubject => self::bn("Each subject's teacher writes the number beside the marks on the Enter Marks page. For a subject with papers, one number on the main subject is shared out equally among its papers."),
                    default => self::bn('Worked out from the days present, as set below.'),
                })
                // On the grand total there is one number per student, never one per subject.
                ->options(fn (Get $get): array => collect(AttendanceMarksInput::cases())
                    ->reject(fn (AttendanceMarksInput $input): bool => $isGrandTotal($get) && $input === AttendanceMarksInput::ManualPerSubject)
                    ->mapWithKeys(fn (AttendanceMarksInput $input): array => [$input->value => $input->getLabel()])
                    ->all())
                ->default(AttendanceMarksInput::Calculated->value)
                ->selectablePlaceholder(false)
                ->visible($isAttendance)
                ->live()
                ->columnSpan(['default' => 1, 'md' => 2]),

            Select::make('attendance_method')
                ->label(__('Attendance Marks'))
                ->options(AttendanceMarksMethod::class)
                ->default(AttendanceMarksMethod::Proportional->value)
                ->selectablePlaceholder(false)
                ->visible($isCalculatedAttendance)
                ->required($isCalculatedAttendance)
                ->live()
                ->columnSpan(['default' => 1, 'md' => 2]),

            TextInput::make('pass_marks')
                ->label(__('Attendance Pass Marks'))
                ->helperText(fn (Get $get): ?string => self::shareInMarks($get, self::bn('Out of')))
                ->numeric()
                ->minValue(0)
                ->visible(fn (Get $get): bool => $isAttendance($get) && (bool) $get('must_pass') && ! $usesCommonSteps($get))
                ->required(fn (Get $get): bool => $isAttendance($get) && (bool) $get('must_pass') && ! $usesCommonSteps($get)),

            Toggle::make('use_common_attendance_steps')
                ->label(__('Use the common steps from Institute Settings'))
                ->helperText(fn (): string => self::inBangla(fn (): string => __('Steps and pass marks written once in Institute Settings for every rule: :summary', ['summary' => CommonAttendanceSteps::summary()])))
                ->default(true)
                ->live()
                ->visible($isSlab)
                ->columnSpanFull(),

            TextEntry::make('common_attendance_steps_warning')
                ->hiddenLabel()
                ->state(fn (Get $get): ?string => self::inBangla(fn (): ?string => CommonAttendanceSteps::mismatchWarning(self::partMarks($get))))
                ->color('danger')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->iconColor('danger')
                ->visible(fn (Get $get): bool => $usesCommonSteps($get) && CommonAttendanceSteps::mismatchWarning(self::partMarks($get)) !== null)
                ->columnSpanFull(),

            Grid::make(['default' => 1, 'md' => 2])
                ->visible($isCalculatedAttendance)
                ->columnSpanFull()
                ->schema([
                    Checkbox::make('count_late_as_present')
                        ->label(__('Count Late as present'))
                        ->helperText(self::bn('A day the student came late counts as a day present.'))
                        ->default(true),

                    Checkbox::make('count_leave_as_present')
                        ->label(__('Count Leave as present'))
                        ->helperText(self::bn('A day on leave counts as a day present. Off: it counts as absent.'))
                        ->default(false),
                ]),

            Repeater::make('attendance_slabs')
                ->label(__('Attendance steps'))
                ->helperText(self::bn('The highest step reached gives the marks. E.g. 90% = 10 and 80% = 8: a student present 85% of days gets 8. Below every step gets 0.'))
                ->schema([
                    TextInput::make('min_percent')
                        ->label(__('Present at least'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->suffix('%')
                        ->required(),

                    TextInput::make('marks')
                        ->label(__('Marks'))
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->columns(2)
                ->defaultItems(1)
                ->minItems(1)
                ->addActionLabel(__('Add Step'))
                ->visible(fn (Get $get): bool => $isSlab($get) && ! $usesCommonSteps($get))
                ->columnSpanFull(),
        ];
    }

    /**
     * "= 15 marks" under a part's share, from the rule's full marks.
     */
    private static function shareInMarks(Get $get, ?string $prefix = null): ?string
    {
        if (self::partMarks($get) <= 0) {
            return null;
        }

        $fullMarks = (float) ($get('../../full_marks') ?: ResultRule::make()->resolvedFullMarks());
        $marks = self::partMarks($get) + 0;

        if ($prefix) {
            return "{$prefix} {$marks}";
        }

        return self::usesSubjectFullMarks($get, '../../')
            ? self::bn("= :percent% of each subject's full marks (:marks of :full)", ['percent' => (float) $get('weight_percent') + 0, 'marks' => $marks, 'full' => $fullMarks + 0])
            : self::bn('= :marks marks out of :full', ['marks' => $marks, 'full' => $fullMarks + 0]);
    }

    /**
     * A part's marks out of the rule's full marks, as the form holds them -
     * attendance on the grand total is worth its own maximum marks.
     */
    private static function partMarks(Get $get): float
    {
        if (ResultRuleComponent::isGrandTotalAttendance(['source' => $get('source'), 'attendance_placement' => $get('attendance_placement')])) {
            return round((float) $get('max_marks'), 2);
        }

        $fullMarks = (float) ($get('../../full_marks') ?: ResultRule::make()->resolvedFullMarks());

        return round((float) $get('weight_percent') / 100 * $fullMarks, 2);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function itemLabel(array $state): string
    {
        if (ResultRuleComponent::sourceOf($state) === ResultComponentSource::Attendance) {
            return __('Attendance');
        }

        return filled($state['exam_type_id'] ?? null)
            ? (string) ExamType::whereKey($state['exam_type_id'])->value('name')
            : __('Exam marks');
    }

    /**
     * Whether the rule as the form holds it keeps each subject's own full
     * marks - $path reaches the rule's fields from a part.
     */
    private static function usesSubjectFullMarks(Get $get, string $path = ''): bool
    {
        return self::enumValue($get("{$path}full_marks_mode")) === ResultFullMarksMode::SubjectOwn->value;
    }

    /**
     * The text under the rule's fields is always in Bangla, whatever
     * language the admin uses - the labels follow the admin's language.
     *
     * @param  array<string, mixed>  $replace
     */
    private static function bn(string $key, array $replace = []): string
    {
        return __($key, $replace, 'bn');
    }

    /**
     * Runs $callback with Bangla as the language, for text built elsewhere
     * (validation messages, the common attendance steps) shown under a field.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private static function inBangla(Closure $callback): mixed
    {
        $locale = app()->getLocale();
        app()->setLocale('bn');

        try {
            return $callback();
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * A select's state as its string value - Get can hand back the enum.
     */
    private static function enumValue(mixed $state): ?string
    {
        return $state instanceof BackedEnum ? (string) $state->value : (filled($state) ? (string) $state : null);
    }
}
