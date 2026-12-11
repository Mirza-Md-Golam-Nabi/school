<?php

namespace App\Http\Controllers;

use App\Actions\BuildStudentProfilePdfAction;
use App\Models\StudentProfile;
use Illuminate\Http\Response;

class StudentProfilePdfController extends Controller
{
    /**
     * Download one student's profile as a PDF - the admin panel and the
     * student's class teacher share this route (gate `download-student-profile`).
     */
    public function __invoke(StudentProfile $student, BuildStudentProfilePdfAction $action): Response
    {
        $filename = "student-profile-{$student->idCardNumber()}.pdf";

        return response($action->handle($student), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
