<?php

namespace App\Http\Controllers;

use App\Actions\Routine\BuildClassRoutinePdfAction;
use App\Models\RoutineSet;
use App\Support\DocumentLocale;
use App\Support\Routine\OwnRoutine;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * A teacher's or a student's own routine as a PDF - no permission needed,
 * only a published routine they are part of.
 */
class OwnRoutinePdfController extends Controller
{
    /**
     * The signed-in teacher's periods in one published routine.
     */
    public function teacher(Request $request, RoutineSet $routineSet, BuildClassRoutinePdfAction $action): Response
    {
        $teacher = $request->user()?->teacherProfile;

        abort_unless($teacher && OwnRoutine::teacherRoutineSets($teacher)->contains('id', $routineSet->id), 403);

        return $this->download(
            $action->handle($routineSet, 'teacher', $this->language($request), onlyTeacherId: $teacher->id),
            'my-routine-'.(Str::slug((string) $routineSet->name) ?: $routineSet->id),
        );
    }

    /**
     * The signed-in student's class routine.
     */
    public function student(Request $request, BuildClassRoutinePdfAction $action): Response
    {
        $student = $request->user()?->studentProfile;
        $routineSet = $student ? OwnRoutine::studentRoutineSet($student) : null;

        abort_unless($routineSet, 404, 'এখনো আপনার ক্লাসের কোনো রুটিন প্রকাশ হয়নি।');

        return $this->download(
            $action->handle($routineSet, 'class', $this->language($request), onlyStudent: $student),
            'class-routine',
        );
    }

    private function language(Request $request): string
    {
        $requestedLanguage = $request->query('language');

        return DocumentLocale::normalize(is_string($requestedLanguage) ? $requestedLanguage : null);
    }

    private function download(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}.pdf\"",
        ]);
    }
}
