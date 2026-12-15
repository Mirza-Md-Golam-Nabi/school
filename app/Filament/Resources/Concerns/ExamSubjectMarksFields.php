<?php

namespace App\Filament\Resources\Concerns;

use App\Enums\JointPassParts;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Subject;
use App\Support\MarksheetLayout;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * The marks fields and columns shared by an exam's subject configs (Exams →
 * Subject Configs) and a class's defaults for them (Classes → Default
 * Subject Configs): name on the exam's papers, MCQ / CQ / Practical
 * with their own pass marks, two parts' joint pass mark, share in the
 * result rule, total and pass mark.
 * The parts carry the names the class's marksheet prints (Institute
 * Settings / the class).
 * The form expects a `subject_id` field before it.
 */
class ExamSubjectMarksFields
{
    private const PARTS = [
        'mcq' => ['MCQ', 'has_mcq'],
        'written' => ['CQ', 'has_written'],
        'practical' => ['Practical', 'has_practical'],
    ];

    /**
     * The order the parts' columns appear in the tables (the form keeps PARTS order).
     */
    private const TABLE_PART_ORDER = ['written', 'mcq', 'practical'];

    /**
     * @param  bool|Closure  $contributesToTargetVisible  whether the exam type is a part (not the target) of the class's result rule
     * @return array<int, mixed>
     */
    public static function form(bool|Closure $contributesToTargetVisible, string|Closure|null $contributesToTargetLabel): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('subject_name')
                        ->label('Name In This Exam')
                        ->placeholder('ফাঁকা = সাবজেক্টের আসল নাম')
                        ->helperText('শুধু এই পরীক্ষার marksheet, tabulation sheet, result report, admit card ও routine-এ ছাপা হবে।')
                        ->maxLength(255),
                    TextInput::make('subject_name_bn')
                        ->label('Name In This Exam (Bangla)')
                        ->placeholder('ফাঁকা = উপরের নাম / আসল নাম')
                        ->maxLength(255),
                ]),

            ...array_map(
                fn (string $part): Section => self::partSection($part),
                array_keys(self::PARTS),
            ),

            self::jointPassSection(),

            Toggle::make('contributes_to_target')
                ->label($contributesToTargetLabel)
                ->helperText('বন্ধ করলে এই পরীক্ষার ভাগ রেজাল্টের বাকি অংশগুলোর মধ্যে ভাগ হয়ে যাবে')
                ->default(true)
                ->visible($contributesToTargetVisible),

            Grid::make(2)
                ->schema([
                    TextInput::make('total_marks')
                        ->label('Total Marks')
                        ->live(onBlur: true)
                        ->numeric()
                        ->minValue(0)
                        ->helperText('MCQ + CQ + Practical স্বয়ংক্রিয়ভাবে হিসাব হয়')
                        ->required(),

                    TextInput::make('pass_mark')
                        ->label('Pass Mark')
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ]),
        ];
    }

    /**
     * For the subject select's afterStateUpdated: a newly picked subject
     * turns on the parts (MCQ / CQ / Practical) it has.
     */
    public static function turnOnSubjectParts(Set $set, Get $get): void
    {
        foreach (self::PARTS as $part => [, $subjectAttribute]) {
            $set("{$part}_applicable", self::subjectHas($get, $subjectAttribute));
        }
    }

    /**
     * For an edit form's fill: a part is on when it has a total.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fillPartsApplicable(array $data): array
    {
        foreach (array_keys(self::PARTS) as $part) {
            $data["{$part}_applicable"] = filled($data["{$part}_total"] ?? null);
        }

        return $data;
    }

    /**
     * Total, pass mark, each part's total, and (hidden at first) whether
     * each part is passed on its own.
     *
     * @return array<int, mixed>
     */
    public static function columns(): array
    {
        return [
            TextColumn::make('total_marks')
                ->label('Total')
                ->alignCenter(),

            TextColumn::make('pass_mark')
                ->label('Pass')
                ->alignCenter(),

            ...array_map(
                fn (string $part): TextColumn => TextColumn::make("{$part}_total")
                    ->label(self::partLabel($part, '%s'))
                    ->alignCenter()
                    ->placeholder('-')
                    ->description(fn (Model $record): ?string => $record->{"check_{$part}_pass"} && filled($record->{"{$part}_pass_mark"})
                        ? 'Pass '.$record->{"{$part}_pass_mark"}
                        : null),
                self::TABLE_PART_ORDER,
            ),

            TextColumn::make('joint_pass_mark')
                ->label('Joint Pass')
                ->alignCenter()
                ->placeholder('-')
                ->state(function (Model $record, mixed $livewire = null): ?string {
                    $parts = self::jointPassParts($record->joint_pass_parts);

                    return $record->check_joint_pass && $parts !== null && filled($record->joint_pass_mark)
                        ? self::jointPassLabel($parts, $livewire).': '.$record->joint_pass_mark
                        : null;
                }),
        ];
    }

    /**
     * Whether each part is passed on its own - columns hidden at first.
     *
     * @return array<int, IconColumn>
     */
    public static function partPassColumns(): array
    {
        return array_map(
            fn (string $part): IconColumn => IconColumn::make("check_{$part}_pass")
                ->label(self::partLabel($part, '%s Pass?'))
                ->boolean()
                ->toggleable(isToggledHiddenByDefault: true),
            self::TABLE_PART_ORDER,
        );
    }

    /**
     * A part's toggle and marks. The marks fields are saved even while
     * hidden, so turning a part off on an edit clears its old marks instead
     * of leaving them in the record.
     */
    private static function partSection(string $part): Section
    {
        [, $subjectAttribute] = self::PARTS[$part];

        return Section::make(self::partLabel($part, '%s'))
            ->schema([
                Grid::make(2)
                    ->schema([
                        Toggle::make("{$part}_applicable")
                            ->label(self::partLabel($part, 'এই পরীক্ষায় %s Exam নেয়া হবে?'))
                            ->live()
                            ->dehydrated(false)
                            ->default(fn (Get $get): bool => self::subjectHas($get, $subjectAttribute))
                            ->afterStateUpdated(function (Set $set, Get $get, bool $state) use ($part): void {
                                if (! $state) {
                                    $set("{$part}_total", null);
                                    $set("{$part}_pass_mark", null);
                                    $set("check_{$part}_pass", false);

                                    if (in_array($part, self::jointPassParts($get('joint_pass_parts'))?->parts() ?? [$part], true)) {
                                        self::clearJointPass($set);
                                    }
                                }

                                self::recalculateTotalMarks($get, $set);
                            })
                            ->columnSpanFull(),

                        Toggle::make("check_{$part}_pass")
                            ->label(self::partLabel($part, '%s আলাদা pass করতে হবে?'))
                            ->default(false)
                            ->live()
                            ->visible(fn (Get $get): bool => (bool) $get("{$part}_applicable"))
                            ->dehydratedWhenHidden()
                            ->columnSpanFull(),

                        TextInput::make("{$part}_total")
                            ->label(self::partLabel($part, '%s Total'))
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->visible(fn (Get $get): bool => (bool) $get("{$part}_applicable"))
                            ->required(fn (Get $get): bool => (bool) $get("{$part}_applicable"))
                            ->dehydratedWhenHidden()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateTotalMarks($get, $set)),

                        TextInput::make("{$part}_pass_mark")
                            ->label(self::partLabel($part, '%s Pass Mark'))
                            ->numeric()
                            ->minValue(0)
                            ->visible(fn (Get $get): bool => (bool) $get("{$part}_applicable") && (bool) $get("check_{$part}_pass"))
                            ->required(fn (Get $get): bool => (bool) $get("{$part}_applicable") && (bool) $get("check_{$part}_pass"))
                            ->dehydratedWhenHidden(),
                    ]),
            ])
            ->visible(fn (Get $get): bool => self::subjectHas($get, $subjectAttribute));
    }

    /**
     * Two parts passed together on their added marks (e.g. CQ + MCQ, pass 8
     * between them), on top of each part's own pass mark and the overall
     * pass mark. Shown once two parts are taken in the exam.
     */
    private static function jointPassSection(): Section
    {
        $isChecked = fn (Get $get): bool => (bool) $get('check_joint_pass');

        return Section::make('Joint Pass')
            ->description('দুই অংশের নম্বর যোগ করে একসাথে pass - অংশগুলোর আলাদা pass ও মোট Pass Mark-এর পাশাপাশি এটাও পার হতে হবে।')
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        Toggle::make('check_joint_pass')
                            ->label('দুই অংশ মিলিয়ে যৌথ pass করতে হবে?')
                            ->default(false)
                            ->live()
                            ->dehydratedWhenHidden()
                            ->afterStateUpdated(function (Set $set, bool $state): void {
                                if (! $state) {
                                    self::clearJointPass($set);
                                }
                            })
                            ->columnSpanFull(),

                        Select::make('joint_pass_parts')
                            ->label('যে দুই অংশ মিলে pass')
                            ->options(fn (Get $get, mixed $livewire = null): array => collect(JointPassParts::cases())
                                ->filter(fn (JointPassParts $parts): bool => collect($parts->parts())->every(fn (string $part): bool => (bool) $get("{$part}_applicable")))
                                ->mapWithKeys(fn (JointPassParts $parts): array => [$parts->value => self::jointPassLabel($parts, $livewire)])
                                ->all())
                            ->live()
                            ->visible($isChecked)
                            ->required($isChecked)
                            ->dehydratedWhenHidden(),

                        TextInput::make('joint_pass_mark')
                            ->label('Joint Pass Mark')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(fn (Get $get): ?int => self::jointPartsTotal($get))
                            ->helperText(fn (Get $get): ?string => self::jointPartsTotal($get) !== null
                                ? 'দুই অংশের মোট নম্বর: '.self::jointPartsTotal($get)
                                : null)
                            ->visible($isChecked)
                            ->required($isChecked)
                            ->dehydratedWhenHidden(),
                    ]),
            ])
            ->visible(fn (Get $get): bool => collect(array_keys(self::PARTS))->filter(fn (string $part): bool => (bool) $get("{$part}_applicable"))->count() >= 2);
    }

    private static function clearJointPass(Set $set): void
    {
        $set('check_joint_pass', false);
        $set('joint_pass_parts', null);
        $set('joint_pass_mark', null);
    }

    /**
     * The chosen joint parts - a Select bound to an enum cast may hand back
     * the enum or its value.
     */
    private static function jointPassParts(mixed $state): ?JointPassParts
    {
        return $state instanceof JointPassParts ? $state : JointPassParts::tryFrom((string) $state);
    }

    /**
     * The two chosen parts' totals added, once both are filled in.
     */
    private static function jointPartsTotal(Get $get): ?int
    {
        $parts = self::jointPassParts($get('joint_pass_parts'));

        if ($parts === null) {
            return null;
        }

        $totals = collect($parts->parts())->map(fn (string $part): mixed => $get("{$part}_total"));

        return $totals->every(fn (mixed $total): bool => filled($total))
            ? (int) $totals->sum(fn (mixed $total): int => (int) $total)
            : null;
    }

    /**
     * "CQ + MCQ" with the parts' names as the owning exam's / class's
     * marksheet prints them.
     */
    private static function jointPassLabel(JointPassParts $parts, mixed $livewire = null): string
    {
        return collect($parts->parts())
            ->map(fn (string $part): string => self::partName($part, $livewire))
            ->implode(' + ');
    }

    /**
     * A label with the part's name (%s) as the owning exam's / class's
     * marksheet prints it.
     */
    private static function partLabel(string $part, string $format): Closure
    {
        return fn (mixed $livewire = null): string => sprintf($format, self::partName($part, $livewire));
    }

    private static function partName(string $part, mixed $livewire = null): string
    {
        $owner = is_object($livewire) && method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord() : null;
        $class = match (true) {
            $owner instanceof Exam => $owner->class,
            $owner instanceof Classes => $owner,
            default => null,
        };

        return MarksheetLayout::markPartLabel($part, $class);
    }

    private static function subjectHas(Get $get, string $attribute): bool
    {
        $subjectId = $get('subject_id');

        if (! $subjectId) {
            return false;
        }

        return (bool) Subject::find($subjectId)?->{$attribute};
    }

    private static function recalculateTotalMarks(Get $get, Set $set): void
    {
        $total = (int) ($get('mcq_total') ?? 0)
            + (int) ($get('written_total') ?? 0)
            + (int) ($get('practical_total') ?? 0);

        if ($total > 0) {
            $set('total_marks', $total);
        }
    }
}
