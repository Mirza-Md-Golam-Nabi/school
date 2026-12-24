<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFeeStructure extends EditRecord
{
    protected static string $resource = FeeStructureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * The structure may not be moved to a class the teacher is not class teacher of.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        FeeStructureResource::haltUnlessOwn(FeeStructureResource::isOwnClass($data['class_id'] ?? null), 'শুধু নিজের ক্লাসের Fee Structure রাখতে পারবেন।');

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
