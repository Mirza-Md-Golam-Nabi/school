<?php

namespace App\Support\FeatureSearch;

use App\Filament\Pages\PromoteStudents;
use App\Filament\Pages\StudentAttendance;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\FeePayments\FeePaymentResource;
use App\Filament\Resources\StudentFeeInvoices\StudentFeeInvoiceResource;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;

/**
 * Extra words and the menu to open for the user-guide sections admins look
 * for most, keyed "file|section number". Every other section is still found
 * by its own title, its chapter and its "মেনু:" line; the menu to open is
 * read from that line when it names a sidebar menu.
 */
class AdminFeatureHowTos
{
    /**
     * @return array<string, array{keywords?: list<string>, menu?: class-string}>
     */
    public static function extras(): array
    {
        return [
            'features/01-academic-structure|১.১১' => [
                'keywords' => ['create exam', 'new exam', 'পরীক্ষা তৈরি', 'নতুন পরীক্ষা'],
                'menu' => ExamResource::class,
            ],
            'features/01-academic-structure|১.১২' => [
                'keywords' => ['subject config', 'full marks', 'পূর্ণমান', 'পাস নম্বর', 'pass marks'],
                'menu' => ExamResource::class,
            ],
            'features/01-academic-structure|১.১৩' => [
                'keywords' => ['exam routine', 'exam schedule', 'পরীক্ষার রুটিন'],
                'menu' => ExamResource::class,
            ],
            'features/01-academic-structure|১.১৪' => [
                'keywords' => ['exam mark', 'mark entry', 'marks input', 'enter marks', 'নম্বর দেওয়া', 'নম্বর ইনপুট', 'মার্কস ইনপুট', 'মার্ক দেওয়া', 'মার্কস দেওয়া'],
                'menu' => ExamResource::class,
            ],
            'features/01-academic-structure|১.১৬' => [
                'keywords' => ['calculate rank', 'calculate ranking', 'মেধাক্রম হিসাব', 'gpa হিসাব', 'result calculate', 'রেজাল্ট তৈরি'],
                'menu' => ExamResource::class,
            ],
            'features/01-academic-structure|১.১৮' => [
                'keywords' => ['tabulation sheet', 'ট্যাবুলেশন শিট', 'exam report', 'result sheet'],
                'menu' => ExamResource::class,
            ],
            'features/01-academic-structure|১.১৯' => [
                'keywords' => ['result publish', 'publish result', 'রেজাল্ট প্রকাশ', 'ফলাফল প্রকাশ'],
                'menu' => ExamResource::class,
            ],
            'features/02-attendance|২.৫' => [
                'keywords' => ['take attendance', 'হাজিরা নেওয়া', 'উপস্থিতি নেওয়া', 'roll call'],
                'menu' => StudentAttendance::class,
            ],
            'features/03-user-profile|৩.৪' => [
                'keywords' => ['admission', 'new student', 'ভর্তি', 'শিক্ষার্থী ভর্তি', 'add student'],
                'menu' => StudentProfileResource::class,
            ],
            'features/03-user-profile|৩.৫' => [
                'keywords' => ['student password', 'student login', 'শিক্ষার্থীর পাসওয়ার্ড', 'reset password'],
                'menu' => StudentProfileResource::class,
            ],
            'features/03-user-profile|৩.১২' => [
                'keywords' => ['promote student', 'next class', 'পরের ক্লাসে', 'নতুন ক্লাসে তোলা'],
                'menu' => PromoteStudents::class,
            ],
            'features/04-fee-and-finance|৪.৯' => [
                'keywords' => ['fee invoice', 'monthly fee', 'বিল তৈরি', 'ইনভয়েস তৈরি'],
                'menu' => StudentFeeInvoiceResource::class,
            ],
            'features/04-fee-and-finance|৪.১০' => [
                'keywords' => ['fee collect', 'collect fee', 'take fee', 'ফি নেওয়া', 'ফি জমা', 'বেতন নেওয়া', 'বেতন আদায়'],
                'menu' => FeePaymentResource::class,
            ],
        ];
    }
}
