<?php

namespace App\Http\Controllers;

use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
use App\Enums\StudentCertificateType;
use App\Http\Controllers\Concerns\RespondsWithCertificatePdf;
use App\Models\Classes;
use App\Models\StudentCertificate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ClassTestimonialsPdfController extends Controller
{
    use RespondsWithCertificatePdf;

    /**
     * Every valid testimonial of a class and session in one PDF, in roll
     * order, one page each.
     */
    public function __invoke(Request $request, Classes $class, int $sessionYear, BuildStudentCertificatePdfAction $action): Response
    {
        $language = BuildStudentCertificatePdfAction::normalizeLanguage($request->query('lang'));

        $certificates = StudentCertificate::query()
            ->issued()
            ->where('type', StudentCertificateType::Testimonial)
            ->where('class_id', $class->id)
            ->where('session_year', $sessionYear)
            ->orderBy('roll_no')
            ->orderBy('id')
            ->get();

        abort_if($certificates->isEmpty(), 404, 'এই শ্রেণি ও সেশনের কোনো প্রশংসাপত্র এখনো দেওয়া হয়নি।');

        return $this->certificatePdfResponse($request, $action->handleMany($certificates, $language), "testimonials-class-{$class->id}-{$sessionYear}-{$language}.pdf");
    }
}
