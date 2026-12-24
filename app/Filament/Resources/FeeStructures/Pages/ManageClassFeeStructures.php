<?php

namespace App\Filament\Resources\FeeStructures\Pages;

use App\Actions\GenerateMonthlyFeeInvoicesAction;
use App\Filament\Resources\FeeStructures\Actions\FeeStructureActions;
use App\Filament\Resources\FeeStructures\FeeStructureResource;
use App\Models\Classes;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ManageClassFeeStructures extends ListRecords
{
    protected static string $resource = FeeStructureResource::class;

    #[Url(as: 'class')]
    public int $classId = 0;

    public function getTitle(): string|Htmlable
    {
        if ($this->classId) {
            return (Classes::query()->find($this->classId)?->name ?? 'Class').' - Fee Structures';
        }

        return 'Fee Structures';
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('class_id', $this->classId));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('All Classes')
                ->url(static::getResource()::getUrl('index'))
                ->icon('heroicon-o-arrow-left')
                ->color('gray'),
            Action::make('generateMonthlyInvoices')
                ->label('Generate Monthly Invoices')
                ->icon('heroicon-o-document-plus')
                ->color('success')
                ->visible(fn (): bool => (bool) $this->classId && $this->canGenerateInvoices())
                ->schema([
                    FeeStructureActions::monthSelect()->required(),
                    FeeStructureActions::yearSelect(),
                ])
                ->modalHeading(fn (): string => 'Generate Monthly Invoices - '.(Classes::query()->find($this->classId)?->name ?? 'Class'))
                ->modalSubmitActionLabel('Generate')
                ->action(function (array $data): void {
                    $result = app(GenerateMonthlyFeeInvoicesAction::class)
                        ->handle((int) $data['month'], (int) $data['year'], $this->classId);

                    Notification::make()
                        ->title('Monthly invoices generated')
                        ->body("Generated: {$result['generated']} | Skipped (already exists): {$result['skipped']}")
                        ->success()
                        ->send();
                }),
            FeeStructureActions::copyToNewSession(
                fn (): array => [$this->classId],
                fn (): string => Classes::query()->find($this->classId)?->name ?? 'Class',
                'এই ক্লাসের',
            )->visible(fn (): bool => (bool) $this->classId),
            CreateAction::make()
                ->url(fn (): string => static::getResource()::getUrl(
                    'create',
                    $this->classId ? ['class_id' => $this->classId] : []
                )),
        ];
    }

    protected function canGenerateInvoices(): bool
    {
        return true;
    }
}
