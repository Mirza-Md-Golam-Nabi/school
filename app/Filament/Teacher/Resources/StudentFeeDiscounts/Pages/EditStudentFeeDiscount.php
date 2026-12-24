<?php

namespace App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages;

use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;

class EditStudentFeeDiscount extends EditRecord
{
    protected static string $resource = StudentFeeDiscountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * The discount may not be moved to a student outside the teacher's own classes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! StudentFeeDiscountResource::isOwnStudent($data['student_id'] ?? null)) {
            Notification::make()
                ->danger()
                ->title('শুধু নিজের ক্লাসের student-কে ছাড় দিতে পারবেন।')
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
