<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;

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
        if (! in_array((int) ($data['class_id'] ?? 0), FeeStructureResource::ownClassIds(), true)) {
            Notification::make()
                ->danger()
                ->title('শুধু নিজের ক্লাসের Fee Structure রাখতে পারবেন।')
                ->send();

            throw new Halt;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
