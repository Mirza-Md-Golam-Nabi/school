<?php

namespace App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages;

use App\Filament\Resources\StudentFeeDiscounts\Pages\ListStudentFeeDiscounts as AdminListStudentFeeDiscounts;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use App\Models\Classes;
use Filament\Actions\Action;

class ListStudentFeeDiscounts extends AdminListStudentFeeDiscounts
{
    protected static string $resource = StudentFeeDiscountResource::class;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $classes = parent::getViewData()['classes']
            ->filter(fn (Classes $class): bool => in_array($class->id, StudentFeeDiscountResource::ownClassIds(), true))
            ->values();

        return ['classes' => $classes];
    }

    protected function getHeaderActions(): array
    {
        return collect(parent::getHeaderActions())
            ->each(fn (Action $action) => $action->visible(fn (): bool => StudentFeeDiscountResource::canCreate()))
            ->all();
    }
}
