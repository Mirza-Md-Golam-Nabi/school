<?php

namespace App\Http\Controllers;

use App\Actions\Routine\BuildClassRoutinePdfAction;
use App\Models\RoutineSet;
use App\Support\DocumentLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ClassRoutinePdfController extends Controller
{
    /**
     * Download a routine set as a class-wise, teacher-wise or master routine
     * PDF - in English, or বাংলা with ?language=bn.
     */
    public function __invoke(Request $request, RoutineSet $routineSet, string $type, BuildClassRoutinePdfAction $action): Response
    {
        $requestedLanguage = $request->query('language');
        $language = DocumentLocale::normalize(is_string($requestedLanguage) ? $requestedLanguage : null);

        $pdf = $action->handle($routineSet, $type, $language);

        $filename = (Str::slug((string) $routineSet->name) ?: 'class-routine')."-{$type}".($language === 'en' ? '' : "-{$language}").'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
