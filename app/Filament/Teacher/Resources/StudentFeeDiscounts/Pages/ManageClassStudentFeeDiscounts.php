<?php

namespace App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages;

use App\Filament\Resources\StudentFeeDiscounts\Pages\ManageClassStudentFeeDiscounts as AdminManageClassStudentFeeDiscounts;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;

class ManageClassStudentFeeDiscounts extends AdminManageClassStudentFeeDiscounts
{
    protected static string $resource = StudentFeeDiscountResource::class;

    public function mount(): void
    {
        parent::mount();

        abort_unless(in_array($this->classId, StudentFeeDiscountResource::ownClassIds(), true), 403);
    }
}
