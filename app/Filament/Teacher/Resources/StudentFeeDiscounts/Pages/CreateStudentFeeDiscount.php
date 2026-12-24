<?php

namespace App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages;

use App\Filament\Resources\StudentFeeDiscounts\Pages\CreateStudentFeeDiscount as AdminCreateStudentFeeDiscount;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use Illuminate\Database\Eloquent\Model;

class CreateStudentFeeDiscount extends AdminCreateStudentFeeDiscount
{
    protected static string $resource = StudentFeeDiscountResource::class;

    /**
     * Guards against a tampered request naming a student outside the teacher's own classes.
     */
    protected function handleRecordCreation(array $data): Model
    {
        StudentFeeDiscountResource::haltUnlessOwn(StudentFeeDiscountResource::isOwnStudent($data['student_id'] ?? null), 'শুধু নিজের ক্লাসের student-কে ছাড় দিতে পারবেন।');

        return parent::handleRecordCreation($data);
    }
}
