<?php

namespace App\Filament\Resources\StudentProfiles\Pages;

use App\Actions\CreateStudentProfileAction;
use App\Filament\Resources\StudentProfiles\Concerns\HasStudentCredentialsModal;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\StudentProfile;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStudentProfile extends CreateRecord
{
    use HasStudentCredentialsModal;

    protected static string $resource = StudentProfileResource::class;

    public int $filterClassId = 0;

    /**
     * @var array{student_id: string, password: string}|null
     */
    protected ?array $generatedStudentCredentials = null;

    public function mount(): void
    {
        $this->filterClassId = request()->integer('classId');
        parent::mount();
    }

    protected function fillForm(): void
    {
        parent::fillForm();

        if ($this->filterClassId) {
            $this->data['current_class_id'] = $this->filterClassId;
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        // The session field holds the batch session for Class 9-12.
        $class = Classes::find($data['current_class_id'] ?? null);

        if ($class) {
            $data = [...$data, ...$class->sessionColumnsFromEntered(filled($data['session_year'] ?? null) ? (int) $data['session_year'] : null)];
        }

        return app(CreateStudentProfileAction::class)->handle($data);
    }

    protected function afterCreate(): void
    {
        if ($this->record instanceof StudentProfile) {
            ClassGroup::notifyMainOptionalCountMismatch($this->record, (array) ($this->data['main_optional_subject_ids'] ?? []));
        }

        $studentId = $this->record?->generated_student_id ?? null;
        $password = $this->record?->generated_password ?? null;

        if ($studentId && $password) {
            $this->generatedStudentCredentials = [
                'student_id' => $studentId,
                'password' => $password,
            ];
        }
    }

    public function createAnother(): void
    {
        parent::createAnother();

        // "Create & create another" keeps the user on this page, so the session
        // flash used by the redirecting "Create" button is never consumed by the
        // class list page - open the credentials modal here instead.
        if ($this->generatedStudentCredentials) {
            $this->mountAction('studentCredentials', $this->generatedStudentCredentials);
        }
    }

    protected function getRedirectUrl(): string
    {
        // Only the redirecting "Create" button reaches this method; the class
        // list page pulls the flashed credentials on load to show the modal.
        if ($this->generatedStudentCredentials) {
            session()->flash('generated_student_credentials', $this->generatedStudentCredentials);
        }

        return $this->getResource()::getUrl('students-by-class', ['classId' => $this->filterClassId]);
    }
}
