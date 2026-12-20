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
        ['section' => $section, 'roll_no' => $rollNo] = $document->student?->sectionAndRollFor($exam) ?? ['section' => null, 'roll_no' => null];

        return self::join([
            $document instanceof Marksheet ? 'marksheet' : 'admit-card',
            $exam->class?->name,
            $section?->name,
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
