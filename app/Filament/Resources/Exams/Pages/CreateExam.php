<?php

namespace App\Filament\Resources\Exams\Pages;

use App\Actions\CreateExamAction;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\Exams\Schemas\ExamForm;
use App\Models\Classes;
use App\Models\ExamSubjectTemplate;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateExam extends CreateRecord
{
    protected static string $resource = ExamResource::class;

    public int $filterClassId = 0;

    /**
     * Classes the exam was just created for that have no default subject
     * configs for its exam type - their exams start with no subjects.
     *
     * @var list<string>
     */
    private array $classesWithoutDefaultSubjects = [];

    public function mount(): void
    {
        $this->filterClassId = request()->integer('classId');
        parent::mount();
    }

    protected function fillForm(): void
    {
        parent::fillForm();

        if ($this->filterClassId) {
            $this->data['class_id'] = [$this->filterClassId];
            $this->data['session_year'] = ExamForm::currentSessionYearFor($this->filterClassId);
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        $classIds = (array) $data['class_id'];
        $firstExam = null;

        foreach ($classIds as $classId) {
            $exam = app(CreateExamAction::class)->handle([...$data, 'class_id' => $classId]);
            $firstExam ??= $exam;
        }

        $classIdsWithDefaults = ExamSubjectTemplate::query()
            ->where('exam_type_id', $data['exam_type_id'])
            ->whereIn('class_id', $classIds)
            ->distinct()
            ->pluck('class_id')
            ->all();

        $this->classesWithoutDefaultSubjects = Classes::query()
            ->whereKey(array_diff($classIds, $classIdsWithDefaults))
            ->orderBy('order')
            ->pluck('name')
            ->all();

        return $firstExam;
    }

    protected function afterCreate(): void
    {
        if ($this->classesWithoutDefaultSubjects === []) {
            return;
        }

        Notification::make()
            ->title('কিছু ক্লাসে বিষয় বসেনি')
            ->body(implode(', ', $this->classesWithoutDefaultSubjects).' - এই পরীক্ষার ধরনের Default Subject Configs ঠিক করা নেই। পরীক্ষার Subject Configs-এ বিষয় নিজে যোগ করুন, অথবা Classes → Edit → Default Subject Configs ঠিক করে পরীক্ষায় "Apply Class Default" চাপুন।')
            ->warning()
            ->persistent()
            ->send();
    }

    protected function getRedirectUrl(): string
    {
        return $this->filterClassId
            ? ExamResource::getUrl('exams-by-class', ['classId' => $this->filterClassId])
            : $this->getResource()::getUrl('index');
    }
}
