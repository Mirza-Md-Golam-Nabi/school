<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Filament\Resources\FeeStructures\Pages\CreateFeeStructure as AdminCreateFeeStructure;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateFeeStructure extends AdminCreateFeeStructure
{
    protected static string $resource = FeeStructureResource::class;

    /**
     * Guards against a tampered request naming a class the teacher is not class teacher of.
     */
    protected function handleRecordCreation(array $data): Model
    {
        if (! in_array((int) ($data['class_id'] ?? 0), FeeStructureResource::ownClassIds(), true)) {
            Notification::make()
                ->danger()
                ->title('শুধু নিজের ক্লাসের Fee Structure তৈরি করতে পারবেন।')
                ->send();

            throw new Halt;
        }

        return parent::handleRecordCreation($data);
    }
}
