<?php

namespace App\Support;

use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Support\Concerns\SanitizesFilenames;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The names marksheet and admit card PDFs are downloaded under, telling the
 * class, exam and session - and the student, for a single one - apart.
 */
final class ExamPdfFileName
{
    use SanitizesFilenames;

    /**
     * e.g. "marksheets-Class-7-Annual-Exam-2026-passed.pdf"
     *
     * @param  ?string  $suffix  which students it holds; null for all of them
     */
    public static function forClass(string $document, Classes $class, Exam $exam, ?string $suffix = null): string
    {
        return self::join([$document, $class->name, ...self::examSegments($exam), $suffix]);
    }

    /**
     * e.g. "marksheet-Class-7-A-Roll-05-Rahim-Uddin-Annual-Exam-2026.pdf"
     */
    public static function forStudent(Marksheet|AdmitCard $document): string
    {
        $exam = $document->exam;
        [$sectionName, $rollNo] = self::sectionAndRoll($document);

        return self::join([
            $document instanceof Marksheet ? 'marksheet' : 'admit-card',
            $exam->class?->name,
            $sectionName,
            $rollNo === null ? null : sprintf('Roll-%02d', $rollNo),
            $document->student?->user?->name,
            ...self::examSegments($exam),
        ]);
    }

    /**
     * Content-Disposition for a download whose name may be in Bangla script,
     * with an ASCII name for clients that cannot read it.
     */
    public static function attachmentHeader(string $fileName): string
    {
        return HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $fileName,
            str_replace(['%', '/', '\\'], '', Str::ascii($fileName)),
        );
    }

    /**
     * The section and roll the student had in the exam's class: once promoted,
     * those kept in the class history. Both null when neither is known, rather
     * than the ones of another class.
     *
     * @return array{0: ?string, 1: ?int}
     */
    private static function sectionAndRoll(Marksheet|AdmitCard $document): array
    {
        $student = $document->student;
        $exam = $document->exam;

        if ($student === null) {
            return [null, null];
        }

        if ($student->current_class_id === $exam->class_id && $student->session_year === $exam->session_year) {
            return [$student->section?->name, $student->roll_no];
        }

        $history = $student->classHistories()
            ->with('section')
            ->where('class_id', $exam->class_id)
            ->where('session_year', $exam->session_year)
            ->latest('id')
            ->first();

        return [$history?->section?->name, $history?->roll_no];
    }

    /**
     * @return list<?string>
     */
    private static function examSegments(Exam $exam): array
    {
        return [$exam->examType?->name, $exam->session_label];
    }

    /**
     * @param  list<?string>  $segments
     */
    private static function join(array $segments): string
    {
        $sanitizer = new self;

        return collect($segments)
            ->map(fn (?string $segment): string => $sanitizer->sanitizeFilenameSegment((string) $segment))
            ->filter(fn (string $segment): bool => $segment !== '')
            ->implode('-').'.pdf';
    }
}
