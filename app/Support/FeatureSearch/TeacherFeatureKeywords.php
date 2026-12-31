<?php

namespace App\Support\FeatureSearch;

use App\Filament\Teacher\Pages\AttendanceReport;
use App\Filament\Teacher\Pages\Dashboard;
use App\Filament\Teacher\Pages\ExamAttendanceTotals;
use App\Filament\Teacher\Pages\Faqs;
use App\Filament\Teacher\Pages\LateArrivals;
use App\Filament\Teacher\Pages\LeaveApplications;
use App\Filament\Teacher\Pages\MyAttendance;
use App\Filament\Teacher\Pages\MyClassStudents;
use App\Filament\Teacher\Pages\MyIdCard;
use App\Filament\Teacher\Pages\MyLeave;
use App\Filament\Teacher\Pages\MyRoutine;
use App\Filament\Teacher\Pages\MySalary;
use App\Filament\Teacher\Pages\MySubjects;
use App\Filament\Teacher\Pages\Notices;
use App\Filament\Teacher\Pages\PromoteIntoMyClass;
use App\Filament\Teacher\Pages\StudentAttendance;
use App\Filament\Teacher\Pages\SubjectExemptions;
use App\Filament\Teacher\Resources\Exams\ExamResource;
use App\Filament\Teacher\Resources\FeePayments\FeePaymentResource;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use App\Filament\Teacher\Resources\StudentFeeInvoices\StudentFeeInvoiceResource;

/**
 * The other names every teacher-panel menu answers to in the feature search -
 * Bangla, English and Banglish - with one line on what it is for. Every page
 * or resource in the teacher sidebar must have an entry here (a test checks it).
 */
class TeacherFeatureKeywords
{
    /**
     * @return array<class-string, array{keywords: list<string>, description: string}>
     */
    public static function menus(): array
    {
        return [
            Dashboard::class => [
                'keywords' => ['ড্যাশবোর্ড', 'হোম', 'home', 'overview', 'সারসংক্ষেপ'],
                'description' => 'আজকের ক্লাস, উপস্থিতি ও বেতনের সারসংক্ষেপ',
            ],
            Notices::class => [
                'keywords' => ['নোটিশ', 'বিজ্ঞপ্তি', 'notice', 'ঘোষণা', 'notish'],
                'description' => 'স্কুলের নোটিশ পড়া',
            ],
            MyIdCard::class => [
                'keywords' => ['আমার আইডি কার্ড', 'id card', 'আইডি কার্ড', 'পরিচয়পত্র', 'card'],
                'description' => 'নিজের আইডি কার্ড দেখা ও ডাউনলোড',
            ],
            MySubjects::class => [
                'keywords' => ['আমার বিষয়', 'subject', 'বিষয়', 'কোন ক্লাসে পড়াই', 'class'],
                'description' => 'কোন ক্লাসে কোন বিষয় পড়ান',
            ],
            MyRoutine::class => [
                'keywords' => ['আমার রুটিন', 'my routine', 'routine', 'রুটিন', 'আজকের ক্লাস', 'today class', 'timetable', 'কখন ক্লাস', 'পিরিয়ড'],
                'description' => 'প্রকাশিত রুটিনে আপনার কোন দিন কখন কোন ক্লাস, আজকের ক্লাস ও PDF',
            ],
            MyClassStudents::class => [
                'keywords' => ['আমার ক্লাসের শিক্ষার্থী', 'student', 'শিক্ষার্থী', 'ছাত্র', 'class teacher', 'শ্রেণি শিক্ষক', 'password', 'পাসওয়ার্ড', 'নতুন শিক্ষার্থী', 'student list', 'excel', 'pdf'],
                'description' => 'নিজের ক্লাসের শিক্ষার্থী যোগ, দেখা, এডিট, ডাউনলোড ও পাসওয়ার্ড রিসেট',
            ],
            SubjectExemptions::class => [
                'keywords' => ['অব্যাহতি', 'exemption', 'বিষয় থেকে অব্যাহতি', 'exempt'],
                'description' => 'কোনো শিক্ষার্থীকে নির্দিষ্ট বিষয় থেকে অব্যাহতি (শ্রেণি শিক্ষক)',
            ],
            ExamResource::class => [
                'keywords' => ['পরীক্ষা', 'এক্সাম', 'exam', 'মার্কস', 'নম্বর', 'marks', 'mark entry', 'মার্কস এন্ট্রি', 'নম্বর দেওয়া', 'রেজাল্ট', 'result', 'ট্যাবুলেশন', 'tabulation', 'রুটিন', 'routine'],
                'description' => 'পরীক্ষা, মার্কস এন্ট্রি ও রেজাল্ট',
            ],
            StudentAttendance::class => [
                'keywords' => ['হাজিরা', 'উপস্থিতি', 'attendance', 'hajira', 'অনুপস্থিত', 'absent', 'শিক্ষার্থীর উপস্থিতি'],
                'description' => 'শিক্ষার্থীদের উপস্থিতি নেওয়া',
            ],
            MyAttendance::class => [
                'keywords' => ['আমার হাজিরা', 'নিজের উপস্থিতি', 'my attendance', 'hajira', 'দেরি', 'late'],
                'description' => 'নিজের উপস্থিতির হিসাব',
            ],
            ExamAttendanceTotals::class => [
                'keywords' => ['মোট উপস্থিতি', 'কর্মদিবস', 'working days', 'attendance total', 'উপস্থিতির নম্বর'],
                'description' => 'পরীক্ষার জন্য প্রতিটা শিক্ষার্থীর মোট উপস্থিতি (শ্রেণি শিক্ষক)',
            ],
            LateArrivals::class => [
                'keywords' => ['দেরি', 'দেরিতে আসা', 'late', 'late arrival', 'লেট', 'কতদিন দেরি', 'late student'],
                'description' => 'নিজের ক্লাসের কোন শিক্ষার্থী কবে, কতদিন দেরিতে এসেছে (শ্রেণি শিক্ষক)',
            ],
            AttendanceReport::class => [
                'keywords' => ['উপস্থিতি রিপোর্ট', 'হাজিরা রিপোর্ট', 'attendance report', 'মাসিক রিপোর্ট', 'monthly report', 'pdf'],
                'description' => 'নিজের ক্লাসের মাসিক উপস্থিতি রিপোর্ট PDF (শ্রেণি শিক্ষক)',
            ],
            StudentFeeInvoiceResource::class => [
                'keywords' => ['ইনভয়েস', 'invoice', 'বকেয়া', 'due', 'বিল', 'bill'],
                'description' => 'নিজের ক্লাসের শিক্ষার্থীদের ফি-এর বিল ও বকেয়া',
            ],
            FeePaymentResource::class => [
                'keywords' => ['ফি আদায়', 'ফি জমা', 'payment', 'টাকা নেওয়া', 'collect', 'রশিদ', 'receipt', 'বেতন নেওয়া'],
                'description' => 'শিক্ষার্থীর কাছ থেকে ফি নেওয়া (শ্রেণি শিক্ষক)',
            ],
            RoutineSetResource::class => [
                'keywords' => ['ক্লাস রুটিন', 'রুটিন', 'class routine', 'routine', 'timetable', 'সময়সূচি', 'পিরিয়ড', 'period', 'রুটিন ইনচার্জ', 'auto fill', 'বদলি শিক্ষক', 'substitute', 'প্রক্সি'],
                'description' => 'ক্লাস রুটিন তৈরি, প্রকাশ ও বদলি শিক্ষক (শুধু রুটিন ইনচার্জ শিক্ষক)',
            ],
            FeeStructureResource::class => [
                'keywords' => ['ফি কাঠামো', 'fee structure', 'বেতন কত', 'কোন ক্লাসে কত টাকা', 'generate invoice', 'ইনভয়েস তৈরি', 'নতুন সেশন', 'copy'],
                'description' => 'নিজের ক্লাসের ফি কাঠামো, নতুন সেশনে কপি ও ইনভয়েস তৈরি (শ্রেণি শিক্ষক)',
            ],
            StudentFeeDiscountResource::class => [
                'keywords' => ['ছাড়', 'discount', 'বৃত্তি', 'scholarship', 'ভাই-বোন ছাড়', 'chhar'],
                'description' => 'নিজের ক্লাসের শিক্ষার্থীকে নির্ধারিত ছাড় দেওয়া (শ্রেণি শিক্ষক)',
            ],
            PromoteIntoMyClass::class => [
                'keywords' => ['প্রমোশন', 'promote', 'পরের ক্লাসে', 'ভর্তি', 'নিচের ক্লাস', 'উত্তীর্ণ', 'undo', 'promotion ফেরানো'],
                'description' => 'নিচের ক্লাসের শিক্ষার্থীদের নিজের ক্লাসে promote করে ভর্তি (শ্রেণি শিক্ষক)',
            ],
            MyLeave::class => [
                'keywords' => ['আমার ছুটি', 'বাকি ছুটি', 'my leave', 'leave balance', 'ছুটি'],
                'description' => 'নিজের কত ছুটি বাকি',
            ],
            LeaveApplications::class => [
                'keywords' => ['ছুটির আবেদন', 'leave', 'leave application', 'ছুটি', 'আবেদন'],
                'description' => 'ছুটির আবেদন করা ও তার অবস্থা দেখা',
            ],
            MySalary::class => [
                'keywords' => ['আমার বেতন', 'বেতন', 'salary', 'beton', 'payslip', 'বেতনের রশিদ'],
                'description' => 'নিজের বেতন ও পরিশোধের হিসাব',
            ],
            Faqs::class => [
                'keywords' => ['প্রশ্নোত্তর', 'faq', 'সাধারণ প্রশ্ন', 'সাহায্য', 'help'],
                'description' => 'সফটওয়্যার ব্যবহারের সাধারণ প্রশ্ন ও উত্তর',
            ],
        ];
    }

    /**
     * Extra words and the menu to open for the teacher-guide sections looked
     * for most, keyed "file|section number" (see AdminFeatureHowTos).
     *
     * @return array<string, array{keywords?: list<string>, menu?: class-string}>
     */
    public static function howTos(): array
    {
        return [
            'panels/teacher-panel|খ.৫' => [
                'keywords' => ['exam mark', 'mark entry', 'marks input', 'enter marks', 'নম্বর দেওয়া', 'নম্বর ইনপুট', 'মার্কস ইনপুট', 'মার্কস দেওয়া'],
                'menu' => ExamResource::class,
            ],
            'panels/teacher-panel|খ.৬' => [
                'keywords' => ['take attendance', 'হাজিরা নেওয়া', 'উপস্থিতি নেওয়া', 'roll call'],
                'menu' => StudentAttendance::class,
            ],
            'panels/teacher-panel|খ.৯' => [
                'keywords' => ['fee collect', 'collect fee', 'ফি নেওয়া', 'ফি জমা'],
                'menu' => FeePaymentResource::class,
            ],
        ];
    }
}
