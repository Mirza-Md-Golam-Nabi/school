<?php

namespace App\Support;

use App\Enums\MarksheetColumn;
use App\Enums\MarksheetLogoPosition;
use App\Enums\MarksheetOrientation;
use App\Filament\Resources\Concerns\PageOrientationFields;
use App\Models\Classes;
use App\Models\SchoolSetting;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;

/**
 * The marksheet's marks-table column names, which columns are hidden, and
 * the page orientation - set for the whole school in Institute Settings and
 * overridden per class (Classes → Edit → Marksheet). A name left empty, or
 * a class choice left on "Institute Settings", falls back to the next layer:
 * class → school → the built-in name.
 */
class MarksheetLayout
{
    /**
     * School setting: JSON {column: {label, label_bn, hidden, out_of, fractions}}
     * - out_of only on the columns that have a total
     * (MarksheetColumn::hasOutOf()), fractions only on the converted ones
     * (MarksheetColumn::hasFractions()).
     */
    public const COLUMNS_SETTING = 'marksheet_columns';

    /**
     * School setting: "P" (portrait) or "L" (landscape).
     */
    public const ORIENTATION_SETTING = 'marksheet_orientation';

    /**
     * School setting: where the logo prints, a MarksheetLogoPosition value.
     */
    public const LOGO_POSITION_SETTING = 'marksheet_logo_position';

    public const CLASS_SHOW = 'show';

    public const CLASS_HIDE = 'hide';

    /**
     * The column's name in the current locale: in বাংলা the বাংলা name, else
     * the English one, of the class first and then the school; neither set
     * gives the built-in name, translated.
     */
    public static function label(MarksheetColumn $column, ?Classes $class = null): string
    {
        $isBengali = app()->getLocale() === 'bn';

        foreach ([self::classColumns($class), self::schoolColumns()] as $columns) {
            $names = $columns[$column->value] ?? [];
            $name = trim((string) ($isBengali ? (($names['label_bn'] ?? '') ?: ($names['label'] ?? '')) : ($names['label'] ?? '')));

            if ($name !== '') {
                return $name;
            }
        }

        return __($column->defaultLabel());
    }

    public static function isVisible(MarksheetColumn $column, ?Classes $class = null): bool
    {
        $classChoice = self::classColumns($class)[$column->value]['visibility'] ?? null;

        if (in_array($classChoice, [self::CLASS_SHOW, self::CLASS_HIDE], true)) {
            return $classChoice === self::CLASS_SHOW;
        }

        return ! (bool) (self::schoolColumns()[$column->value]['hidden'] ?? false);
    }

    /**
     * Whether the column prints what the marks are out of ("80/100") and not
     * just the marks ("80"): the class's choice, else the school's, else no.
     */
    public static function showsOutOf(MarksheetColumn $column, ?Classes $class = null): bool
    {
        if (! $column->hasOutOf()) {
            return false;
        }

        $classChoice = self::classColumns($class)[$column->value]['out_of'] ?? null;

        if (in_array($classChoice, [self::CLASS_SHOW, self::CLASS_HIDE], true)) {
            return $classChoice === self::CLASS_SHOW;
        }

        return (bool) (self::schoolColumns()[$column->value]['out_of'] ?? false);
    }

    /**
     * Whether the column prints its marks' fraction ("34.4") and not the
     * nearest whole number ("34"): the class's choice, else the school's,
     * else yes. Only the printed number changes, never the result.
     */
    public static function showsFractions(MarksheetColumn $column, ?Classes $class = null): bool
    {
        if (! $column->hasFractions()) {
            return true;
        }

        $classChoice = self::classColumns($class)[$column->value]['fractions'] ?? null;

        if (in_array($classChoice, [self::CLASS_SHOW, self::CLASS_HIDE], true)) {
            return $classChoice === self::CLASS_SHOW;
        }

        return (bool) (self::schoolColumns()[$column->value]['fractions'] ?? true);
    }

    /**
     * Where the logo prints in the marksheet's header - above the school's
     * name unless Institute Settings puts it on the left.
     */
    public static function logoPosition(): MarksheetLogoPosition
    {
        return MarksheetLogoPosition::tryFrom((string) SchoolSetting::get(self::LOGO_POSITION_SETTING, ''))
            ?? MarksheetLogoPosition::Top;
    }

    /**
     * Every column's name, whether it prints and whether its marks print
     * with their total and their fraction, for one class.
     *
     * @return array<string, array{label: string, visible: bool, out_of: bool, fractions: bool}>
     */
    public static function columns(?Classes $class = null): array
    {
        $columns = [];

        foreach (MarksheetColumn::cases() as $column) {
            $columns[$column->value] = [
                'label' => self::label($column, $class),
                'visible' => self::isVisible($column, $class),
                'out_of' => self::showsOutOf($column, $class),
                'fractions' => self::showsFractions($column, $class),
            ];
        }

        return $columns;
    }

    /**
     * The name of a marks part ("mcq" / "written" / "practical") as the
     * class's marksheet prints it - also used where marks are entered.
     */
    public static function markPartLabel(string $part, ?Classes $class = null): string
    {
        $column = MarksheetColumn::markParts()[$part] ?? null;

        return $column ? self::label($column, $class) : $part;
    }

    /**
     * The orientation the class's marksheets print in: the class's own
     * choice, else the school's, else portrait.
     */
    public static function orientation(?Classes $class = null): MarksheetOrientation
    {
        return MarksheetOrientation::tryFrom((string) ($class?->marksheet_settings['orientation'] ?? ''))
            ?? MarksheetOrientation::tryFrom((string) SchoolSetting::get(self::ORIENTATION_SETTING, ''))
            ?? MarksheetOrientation::Portrait;
    }

    /**
     * Institute Settings' form state for the columns and orientation.
     *
     * @return array<string, mixed>
     */
    public static function schoolFormState(): array
    {
        $saved = self::schoolColumns();
        $columns = [];

        foreach (MarksheetColumn::cases() as $column) {
            $columns[$column->value] = [
                'label' => $saved[$column->value]['label'] ?? '',
                'label_bn' => $saved[$column->value]['label_bn'] ?? '',
                'hidden' => (bool) ($saved[$column->value]['hidden'] ?? false),
                ...($column->hasOutOf() ? ['out_of' => (bool) ($saved[$column->value]['out_of'] ?? false)] : []),
                ...($column->hasFractions() ? ['fractions' => (bool) ($saved[$column->value]['fractions'] ?? true)] : []),
            ];
        }

        return [
            self::COLUMNS_SETTING => $columns,
            self::ORIENTATION_SETTING => self::orientation()->value,
        ];
    }

    /**
     * Save Institute Settings' columns and orientation.
     *
     * @param  array<string, mixed>  $data
     */
    public static function saveSchoolSettings(array $data): void
    {
        $columns = [];

        foreach (MarksheetColumn::cases() as $column) {
            $values = $data[self::COLUMNS_SETTING][$column->value] ?? [];
            $columns[$column->value] = [
                'label' => trim((string) ($values['label'] ?? '')),
                'label_bn' => trim((string) ($values['label_bn'] ?? '')),
                'hidden' => (bool) ($values['hidden'] ?? false),
                ...($column->hasOutOf() ? ['out_of' => (bool) ($values['out_of'] ?? false)] : []),
                ...($column->hasFractions() ? ['fractions' => (bool) ($values['fractions'] ?? true)] : []),
            ];
        }

        $orientation = $data[self::ORIENTATION_SETTING] ?? null;

        SchoolSetting::set(self::COLUMNS_SETTING, json_encode($columns, JSON_UNESCAPED_UNICODE));
        SchoolSetting::set(
            self::ORIENTATION_SETTING,
            ($orientation instanceof BackedEnum ? $orientation->value : MarksheetOrientation::tryFrom((string) $orientation)?->value) ?? MarksheetOrientation::Portrait->value,
        );
    }

    /**
     * The settings form fields - Institute Settings' (school default) or a
     * class's (each left empty follows Institute Settings).
     *
     * @return array<int, mixed>
     */
    public static function formComponents(bool $forClass): array
    {
        $orientationField = $forClass ? 'marksheet_settings.orientation' : self::ORIENTATION_SETTING;

        return [
            PageOrientationFields::preview($orientationField)
                ->columnSpanFull(),

            Select::make($orientationField)
                ->label('Page Orientation')
                ->options(MarksheetOrientation::class)
                ->placeholder($forClass ? 'Institute Settings অনুযায়ী' : null)
                ->required(! $forClass)
                ->selectablePlaceholder($forClass)
                ->live()
                ->helperText('মার্কশিট কোন দিকে ছাপা হবে। কলাম বেশি হলে (যেমন সেমিস্টার পদ্ধতি) Landscape ভালো। Generate Marksheets-এর সময়ও বদলানো যায়।')
                ->columnSpanFull(),

            ...array_map(fn (MarksheetColumn $column): Fieldset => self::columnFieldset($column, $forClass), MarksheetColumn::cases()),
        ];
    }

    private static function columnFieldset(MarksheetColumn $column, bool $forClass): Fieldset
    {
        $path = $forClass ? "marksheet_settings.columns.{$column->value}" : self::COLUMNS_SETTING.".{$column->value}";

        return Fieldset::make($column->getLabel())
            ->columns(['default' => 1, 'md' => 3 + (int) $column->hasOutOf() + (int) $column->hasFractions()])
            ->schema([
                TextInput::make("{$path}.label")
                    ->label('Name (English)')
                    ->placeholder($forClass ? 'Institute Settings অনুযায়ী' : $column->defaultLabel())
                    ->maxLength(40),
                TextInput::make("{$path}.label_bn")
                    ->label('Name (বাংলা)')
                    ->placeholder($forClass ? 'Institute Settings অনুযায়ী' : __($column->defaultLabel(), [], 'bn'))
                    ->maxLength(40),
                $forClass
                    ? Select::make("{$path}.visibility")
                        ->label('Show On Marksheet')
                        ->options([self::CLASS_SHOW => 'দেখাও', self::CLASS_HIDE => 'লুকাও'])
                        ->placeholder('Institute Settings অনুযায়ী')
                    : Toggle::make("{$path}.hidden")
                        ->label('Hide On Marksheet')
                        ->inline(false),
                ...($column->hasOutOf() ? [self::outOfField($path, $forClass)] : []),
                ...($column->hasFractions() ? [self::fractionsField($path, $forClass)] : []),
            ]);
    }

    private static function outOfField(string $path, bool $forClass): Select|Toggle
    {
        return $forClass
            ? Select::make("{$path}.out_of")
                ->label('Show Out Of Marks')
                ->options([self::CLASS_SHOW => 'দেখাও (৮০/১০০)', self::CLASS_HIDE => 'লুকাও (শুধু ৮০)'])
                ->placeholder('Institute Settings অনুযায়ী')
            : Toggle::make("{$path}.out_of")
                ->label('Show Out Of Marks')
                ->helperText('চালু: ৮০/১০০, বন্ধ: শুধু ৮০')
                ->inline(false);
    }

    private static function fractionsField(string $path, bool $forClass): Select|Toggle
    {
        return $forClass
            ? Select::make("{$path}.fractions")
                ->label('Show Fractions')
                ->options([self::CLASS_SHOW => 'দেখাও (৩৪.৪)', self::CLASS_HIDE => 'লুকাও (শুধু ৩৪)'])
                ->placeholder('Institute Settings অনুযায়ী')
            : Toggle::make("{$path}.fractions")
                ->label('Show Fractions')
                ->helperText('চালু: ৩৪.৪, বন্ধ: শুধু ৩৪')
                ->default(true)
                ->inline(false);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function schoolColumns(): array
    {
        $decoded = json_decode((string) SchoolSetting::get(self::COLUMNS_SETTING, ''), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function classColumns(?Classes $class): array
    {
        $columns = $class?->marksheet_settings['columns'] ?? [];

        return is_array($columns) ? $columns : [];
    }
}
