<?php

namespace App\Actions;

use App\Models\Exam;

/**
 * When an exam that enters its Tutorials' marks together with its own
 * (`combined_marks_entry`) is published, those Tutorials are published with
 * it. The admin can unpublish one again on its own page. No result
 * notification goes out for them - the exam's own one is enough. They take
 * the exam's result publish date, unless one was given to them beforehand.
 */
class PublishCombinedMarksEntryExamsAction
{
    public function __construct(private readonly ResolveCombinedMarksEntryExams $resolveCombinedMarksEntryExams) {}

    /**
     * @return list<int> the exams published now
     */
    public function handle(Exam $exam): array
    {
        $published = [];

        foreach ($this->resolveCombinedMarksEntryExams->sourceExams($exam) as $sourceExam) {
            if ($sourceExam->is_published) {
                continue;
            }

            $sourceExam->update([
                'is_published' => true,
                'result_published_on' => $sourceExam->result_published_on ?? $exam->result_published_on,
            ]);
            $published[] = $sourceExam->id;
        }

        return $published;
    }
}
