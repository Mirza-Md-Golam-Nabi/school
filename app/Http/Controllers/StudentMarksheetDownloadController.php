<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\User;
use App\Support\ExamPdfFileName;
use App\Support\StudentResultAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentMarksheetDownloadController extends Controller
{
    /**
     * Download the logged-in student's own generated marksheet for the exam.
     * The student never names a marksheet, only the exam, so nobody else's
     * marksheet can be reached; anything not downloadable is a 404.
     */
    public function __invoke(Request $request, Exam $exam): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $marksheet = StudentResultAccess::downloadableMarksheet($user->studentProfile, $exam);

        abort_if($marksheet === null, 404);

        $examLabel = $exam->displayLabel();

        activity('marksheet_download')
            ->performedOn($marksheet)
            ->causedBy($user)
            ->event('downloaded')
            ->withProperties([
                'attributes' => [
                    'exam_id' => $exam->id,
                    'exam_id_label' => $examLabel,
                    'student_id' => $marksheet->student_id,
                ],
            ])
            ->log("Student downloaded their marksheet for \"{$examLabel}\".");

        return Storage::disk('local')->download($marksheet->file_path, ExamPdfFileName::forStudent($marksheet));
    }
}
