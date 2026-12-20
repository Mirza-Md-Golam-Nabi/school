<?php

namespace App\Http\Controllers;

use App\Actions\BuildExamTabulationSheetPdfAction;
use App\Models\Exam;
use App\Models\Section;
use App\Support\Concerns\SanitizesFilenames;
use App\Support\ExamPdfFileName;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ExamTabulationSheetPdfController extends Controller
{
    use SanitizesFilenames;

    public const SEPARATE_SECTIONS = 'separate';

    /**
     * Stream this exam's tabulation sheet PDF as a download. `section` is the
     * id of one of the class's sections, or SEPARATE_SECTIONS; without it the
     * whole class is one list.
     */
    public function __invoke(Exam $exam, BuildExamTabulationSheetPdfAction $action, Request $request): Response
    {
        $exam->loadMissing(['examType', 'class']);

        $pageSize = (string) $request->query('pageSize', 'A4');
        $orientation = $request->query('orientation');
        $subjectLanguage = (string) $request->query('subjectLanguage', 'en');

        $sectionChoice = $request->query('section');
        $separateSections = $sectionChoice === self::SEPARATE_SECTIONS;
        $section = filled($sectionChoice) && ! $separateSections
            ? Section::where('class_id', $exam->class_id)->whereKey($sectionChoice)->firstOrFail()
            : null;

        $pdf = $action->handle($exam, $pageSize, is_string($orientation) ? $orientation : null, $subjectLanguage, $section, $separateSections);

        $sectionSegment = match (true) {
            $section !== null => '-'.$this->sanitizeFilenameSegment($section->title()),
            $separateSections => '-section-wise',
            default => '',
        };

        $filename = "tabulation-sheet-{$this->sanitizeFilenameSegment($exam->class?->name ?? 'Class')}-{$this->sanitizeFilenameSegment($exam->examType?->name ?? 'Exam')}-{$exam->session_label}{$sectionSegment}.pdf";

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ExamPdfFileName::attachmentHeader($filename),
        ]);
    }
}
