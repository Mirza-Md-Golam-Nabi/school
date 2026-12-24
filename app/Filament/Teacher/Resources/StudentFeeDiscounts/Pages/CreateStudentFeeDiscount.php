<?php

namespace App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages;

use App\Filament\Resources\StudentFeeDiscounts\Pages\CreateStudentFeeDiscount as AdminCreateStudentFeeDiscount;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateStudentFeeDiscount extends AdminCreateStudentFeeDiscount
{
    protected static string $resource = StudentFeeDiscountResource::class;

    /**
     * Guards against a tampered request naming a student outside the teacher's own classes.
     */
    protected function handleRecordCreation(array $data): Model
    {
        if (! StudentFeeDiscountResource::isOwnStudent($data['student_id'] ?? null)) {
            Notification::make()
                ->danger()
                ->title('শুধু নিজের ক্লাসের student-কে ছাড় দিতে পারবেন।')
                ->send();

            throw new Halt;
        }

        return parent::handleRecordCreation($data);
    }
}
