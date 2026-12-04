<?php

namespace App\Actions;

use App\Enums\SubjectType;
use App\Models\ClassGroupSubject;
use App\Models\StudentOptionalSubject;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * সিলেবাসে কোনো পত্র (Biology 1st Paper) Main বা 4th subject হিসেবে থাকলে
 * সেটাকে তার মূল বিষয় (Biology) দিয়ে বদলায়, আর student-দের সেভ করা পত্রের
 * পছন্দও মূল বিষয়ে নেয়। নিয়ম হলো: student শুধু মূল বিষয় বাছে, পত্রগুলো তার
 * পেছনে চলে (ClassGroupSubject::recordsBySubjectForClass)। একই class/group-এ
 * মূল বিষয় আগে থেকে থাকলে পত্রের সারিটা শুধু মুছে যায়। Compulsory পত্রের সারি
 * যেমন আছে তেমন থাকে।
 */
class MoveOptionalPapersToMainSubjectAction
{
    /**
     * @return array{syllabus_rows: int, student_choices: int} কয়টা সারি বদলানো বা মোছা হলো
     */
    public function handle(): array
    {
        $mainSubjectIdByPaperId = Subject::withTrashed()
            ->whereNotNull('parent_subject_id')
            ->pluck('parent_subject_id', 'id');

        if ($mainSubjectIdByPaperId->isEmpty()) {
            return ['syllabus_rows' => 0, 'student_choices' => 0];
        }

        $syllabusRows = ClassGroupSubject::query()
            ->whereIn('subject_id', $mainSubjectIdByPaperId->keys())
            ->where('subject_type', '!=', SubjectType::Compulsory)
            ->orderBy('id')
            ->get();

        foreach ($syllabusRows as $row) {
            $this->moveToMainSubject($row, (int) $mainSubjectIdByPaperId[$row->subject_id], ClassGroupSubject::query()
                ->where('class_id', $row->class_id)
                ->where('group_id', $row->group_id));
        }

        $studentChoices = StudentOptionalSubject::query()
            ->whereIn('subject_id', $mainSubjectIdByPaperId->keys())
            ->with('student.user')
            ->orderBy('id')
            ->get();

        foreach ($studentChoices as $choice) {
            $this->moveToMainSubject($choice, (int) $mainSubjectIdByPaperId[$choice->subject_id], StudentOptionalSubject::query()
                ->where('student_id', $choice->student_id)
                ->where('class_id', $choice->class_id));
        }

        return ['syllabus_rows' => $syllabusRows->count(), 'student_choices' => $studentChoices->count()];
    }

    /**
     * একই জায়গায় ($siblings) মূল বিষয় আগে থেকে থাকলে সারিটা মোছে, না থাকলে
     * সারির subject মূল বিষয়ে বদলায়।
     *
     * @param  Builder<ClassGroupSubject>|Builder<StudentOptionalSubject>  $siblings
     */
    private function moveToMainSubject(Model $row, int $mainSubjectId, Builder $siblings): void
    {
        if ($siblings->where('subject_id', $mainSubjectId)->exists()) {
            $row->delete();

            return;
        }

        $row->update(['subject_id' => $mainSubjectId]);
    }
}
