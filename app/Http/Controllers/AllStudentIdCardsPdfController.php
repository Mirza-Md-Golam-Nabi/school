<?php

namespace App\Http\Controllers;

use App\Models\StudentIdCardBundle;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AllStudentIdCardsPdfController extends Controller
{
    /**
     * Download the stored PDF holding every class's student ID cards. It is
     * only ever built in the background (Generate All on the Student ID Card
     * page), so there is nothing to serve until that run has finished.
     */
    public function __invoke(): StreamedResponse
    {
        $bundle = StudentIdCardBundle::current();

        abort_unless($bundle?->isReady(), 404, 'সব ক্লাসের ID card-এর PDF এখনো তৈরি হয়নি - Student ID Card পেজ থেকে Generate All চাপুন।');

        $fileName = 'student-id-cards-all-classes-'.$bundle->file_generated_at->format('Y-m-d').'.pdf';

        return Storage::disk('local')->download($bundle->file_path, $fileName, ['Content-Type' => 'application/pdf']);
    }
}
