<?php

namespace App\Filament\Resources\FeeStructures\Pages;

use App\Filament\Resources\FeeStructures\Actions\FeeStructureActions;
use App\Filament\Resources\FeeStructures\FeeStructureResource;
use App\Models\Classes;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;

class ListFeeStructures extends Page
{
    protected static string $resource = FeeStructureResource::class;

    protected string $view = 'filament.resources.fee-structures.pages.list-fee-structures';

    /**
     * প্রতিটা ক্লাসের কার্ডে শুধু তার সর্বশেষ সেশনের active fee structure দেখায় -
     * নতুন সেশনে কপি করার পর পুরনো ও নতুন বছরের ফি যাতে পাশাপাশি না আসে।
     *
     * @return array{classes: Collection<int, Classes>}
     */
    protected function getViewData(): array
    {
        $classes = Classes::with([
            'feeStructures' => fn ($query) => $query->where('is_active', true)->with('feeType')->orderedByFeeTypeName(),
        ])
            ->active()
            ->orderBy('order')
            ->get()
            ->each(function (Classes $class): void {
                $latestSessionYear = $class->feeStructures->max('session_year');

                $class->setRelation(
                    'feeStructures',
                    $class->feeStructures
                        ->where('session_year', $latestSessionYear)
                        ->values()
                );
            });

        return ['classes' => $classes];
    }

    protected function getHeaderActions(): array
    {
        return [
            FeeStructureActions::generateInvoices(),
            FeeStructureActions::copyToNewSession(),
            Action::make('create')
                ->label('Add Fee Structure')
                ->url(FeeStructureResource::getUrl('create'))
                ->icon('heroicon-o-plus'),
        ];
    }
}
