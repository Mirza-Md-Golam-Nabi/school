<?php

namespace App\Filament\Teacher\Resources\StudentProfiles\Pages;

use App\Filament\Resources\StudentProfiles\Pages\CreateStudentProfile as AdminCreateStudentProfile;
use App\Filament\Teacher\Pages\MyClassStudents;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use App\Models\StudentProfile;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * The admin's create-student page, limited to the class teacher's own
 * classes where the admin allows adding students.
 */
class CreateStudentProfile extends AdminCreateStudentProfile
{
    protected static string $resource = StudentProfileResource::class;

    protected function fillForm(): void
    {
        parent::fillForm();

        $allowedClassIds = StudentProfileResource::allowedClassIds('create');

        if (! in_array((int) ($this->data['current_class_id'] ?? 0), $allowedClassIds, true)) {
            $this->data['current_class_id'] = count($allowedClassIds) === 1 ? $allowedClassIds[0] : null;
        }
    }

    /**
     * Guards against a tampered request: the class must be one the teacher may
     * add students to, and a birth certificate number that already belongs to
     * a student of another class must not pull that student (and reset their
     * password) into the teacher's class - only the admin can do that.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $allowedClassIds = StudentProfileResource::allowedClassIds('create');

        if (! in_array((int) ($data['current_class_id'] ?? 0), $allowedClassIds, true)) {
            $this->haltWith('এই ক্লাসে student তৈরির অনুমতি আপনার নেই।');
        }

        $existingProfile = filled($data['birth_certificate_no'] ?? null)
            ? StudentProfile::query()->where('birth_certificate_no', $data['birth_certificate_no'])->first()
            : null;

        if ($existingProfile && ! in_array($existingProfile->current_class_id, $allowedClassIds, true)) {
            $this->haltWith('এই Birth Certificate No. অন্য ক্লাসের একজন student-এর নামে নিবন্ধিত। অ্যাডমিনের সাথে যোগাযোগ করুন।');
        }

        return parent::handleRecordCreation($data);
    }

    protected function getRedirectUrl(): string
    {
        if ($this->generatedStudentCredentials) {
            session()->flash('generated_student_credentials', $this->generatedStudentCredentials);
        }

        return MyClassStudents::getUrl();
    }

    private function haltWith(string $message): never
    {
        Notification::make()
            ->danger()
            ->title($message)
            ->send();

        throw new Halt;
    }
}
