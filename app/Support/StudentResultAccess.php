<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\Storage;

/**
 * The one place that answers which exam results and which marksheet PDF a
 * student may open in the student panel - the Exam Results page and the
 * marksheet download route both ask here.
 */
class StudentResultAccess
{
    /**
     * A published exam of the student's current class and session, or of a
     * class and session in their own class history (Academic History links
     * to those). Any other class's exam is not theirs to see.
     */
    public static function canViewExam(?StudentProfile $student, Exam $exam): bool
    {
        if ($student === null || ! $exam->is_published) {
            return false;
        }

        if (self::isCurrentClassExam($student, $exam)) {
            return true;
        }

        return StudentClassHistory::query()
            ->where('student_id', $student->id)
            ->where('class_id', $exam->class_id)
            ->where('session_year', $exam->session_year)
            ->exists();
    }

    /**
     * The student's own marksheet for the exam when they may download it:
     * the school allows it, the exam is a published one of their current
     * class and session, and the admin or class teacher has generated the
     * PDF (an outdated one, waiting to be generated again, is not offered).
     */
    public static function downloadableMarksheet(?StudentProfile $student, Exam $exam): ?Marksheet
    {
        if ($student === null || ! Marksheet::studentsCanDownload() || ! $exam->is_published || ! self::isCurrentClassExam($student, $exam)) {
            return null;
        }

        $marksheet = Marksheet::query()
            ->where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->where('is_generated', true)
            ->whereNotNull('file_path')
            ->first();

        if ($marksheet === null || ! Storage::disk('local')->exists($marksheet->file_path)) {
            return null;
        }

        return $marksheet;
    }

    /**
     * The exam belongs to the class and session the student is in now.
     */
    public static function isCurrentClassExam(StudentProfile $student, Exam $exam): bool
    {
        return (int) $exam->class_id === (int) $student->current_class_id
            && (int) $exam->session_year === (int) $student->session_year;
    }
}
