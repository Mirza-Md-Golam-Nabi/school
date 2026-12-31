<?php

namespace App\Filament\Concerns;

use App\Models\Classes;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * The class + month form that downloads one monthly student attendance PDF per
 * class. The page blade includes filament.shared.attendance-report-downloads.
 *
 * @property-read Schema $form
 */
trait DownloadsClassAttendanceReports
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The classes that can be picked; null means every active class.
     *
     * @return list<int>|null
     */
    protected static function reportClassIds(): ?array
    {
        return null;
    }

    /**
     * Further forms shown under the class form, each with its own button.
     *
     * @return list<Schema>
     */
    public function moreReportForms(): array
    {
        return [];
    }

    protected function fillClassReportForm(): void
    {
        $classIds = array_keys(static::reportClassOptions());

        $this->form->fill([
            'class_ids' => count($classIds) === 1 ? $classIds : [],
            'session_year' => now()->year,
            'month' => now()->month,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('class_ids')
                    ->label('Classes')
                    ->options(fn (): array => static::reportClassOptions())
                    ->multiple()
                    ->searchable()
                    ->native(false)
                    ->required(),
                Select::make('month')
                    ->label('Month')
                    ->options(self::monthOptions())
                    ->native(false)
                    ->required(),
                TextInput::make('session_year')
                    ->label('Year')
                    ->numeric()
                    ->minValue(2000)
                    ->maxValue((int) now()->format('Y') + 1)
                    ->required(),
            ])
            ->columns([
                'default' => 1,
                'sm' => 3,
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label(__('Download Student Reports (PDF)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (): void {
                    $data = $this->form->getState();

                    $urls = collect($data['class_ids'])
                        ->map(fn ($classId) => route('attendance-report.class.download', [
                            'class' => $classId,
                            'year' => $data['session_year'],
                            'month' => $data['month'],
                        ]))
                        ->all();

                    $this->dispatch('download-attendance-reports', urls: $urls);
                }),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function reportClassOptions(): array
    {
        $classIds = static::reportClassIds();

        return Classes::query()
            ->active()
            ->when($classIds !== null, fn (Builder $query) => $query->whereKey($classIds))
            ->orderBy('order')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function monthOptions(): array
    {
        return [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];
    }
}
