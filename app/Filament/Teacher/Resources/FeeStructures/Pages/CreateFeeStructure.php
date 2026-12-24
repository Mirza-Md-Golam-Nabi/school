<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Filament\Resources\FeeStructures\Pages\CreateFeeStructure as AdminCreateFeeStructure;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use Illuminate\Database\Eloquent\Model;

class CreateFeeStructure extends AdminCreateFeeStructure
{
    protected static string $resource = FeeStructureResource::class;

    /**
     * Guards against a tampered request naming a class the teacher is not class teacher of.
     */
    protected function handleRecordCreation(array $data): Model
    {
        FeeStructureResource::haltUnlessOwn(FeeStructureResource::isOwnClass($data['class_id'] ?? null), 'শুধু নিজের ক্লাসের Fee Structure তৈরি করতে পারবেন।');

        return parent::handleRecordCreation($data);
    }
}
