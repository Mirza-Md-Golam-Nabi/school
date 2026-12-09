<?php

namespace App\Filament\Teacher\Resources\StudentProfiles\Pages;

use App\Filament\Resources\StudentProfiles\Pages\EditStudentProfile as AdminEditStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * The admin's edit-student page for a class teacher: every field except the
 * Student ID can change (status included), the class only among the
 * teacher's own editable classes, and there is no delete.
 */
class EditStudentProfile extends AdminEditStudentProfile
{
    protected static string $resource = StudentProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * Guards against a tampered request moving the student into a class the
     * teacher may not edit students of.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! in_array((int) ($data['current_class_id'] ?? 0), StudentProfileResource::allowedClassIds('edit'), true)) {
            Notification::make()
                ->danger()
                ->title('এই ক্লাসে student সরানোর অনুমতি আপনার নেই।')
                ->send();

            throw new Halt;
        }

        return parent::handleRecordUpdate($record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getIndexUrl();
    }
}
