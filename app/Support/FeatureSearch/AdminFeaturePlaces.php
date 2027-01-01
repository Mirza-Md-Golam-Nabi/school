<?php

namespace App\Support\FeatureSearch;

use App\Enums\LogoSheet;
use App\Filament\Pages\InstituteSettings\BrandingSettings;
use App\Filament\Pages\InstituteSettings\CertificateSettingsPage;
use App\Filament\Pages\InstituteSettings\InstituteProfileSettings;
use App\Filament\Pages\InstituteSettings\MarksheetSettings;
use App\Filament\Pages\InstituteSettings\PrintDocumentSettings;
use App\Filament\Pages\InstituteSettings\ResultSettings;
use App\Filament\Pages\InstituteSettings\SessionWorkingDaysSettings;
use App\Filament\Pages\ManageAttendanceSettings;
use App\Filament\Pages\SmsSettings;
use App\Filament\Resources\AdmitCards\AdmitCardResource;
use App\Filament\Resources\FeePayments\FeePaymentResource;
use App\Filament\Resources\FeeStructures\FeeStructureResource;
use App\Filament\Resources\Marksheets\MarksheetResource;
use App\Filament\Resources\SalaryInvoices\SalaryInvoiceResource;
use App\Filament\Resources\SalaryPayments\SalaryPaymentResource;
use App\Filament\Resources\SmsRechargeRequests\SmsRechargeRequestResource;
use App\Filament\Resources\StudentCertificates\StudentCertificateResource;
use App\Filament\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Filament\Resources\TeacherProfiles\TeacherProfileResource;

/**
 * Sections, tabs and buttons inside admin pages the feature search can go
 * straight to. `target` is the label exactly as the page shows it (a section
 * heading, a tab or a button): the page scrolls to it, opens it if it is
 * folded and highlights it. A test opens every page and checks the label is
 * there, so renaming a section without changing it here fails the test.
 */
class AdminFeaturePlaces
{
    /**
     * @return list<array{page: class-string, target: string, title: string, keywords: list<string>, description: string}>
     */
    public static function all(): array
    {
        return [
            ...self::instituteSettings(),
            ...self::otherSettings(),
            ...self::listPageButtons(),
        ];
    }

    /**
     * @return list<array{page: class-string, target: string, title: string, keywords: list<string>, description: string}>
     */
    private static function instituteSettings(): array
    {
        $places = [
            [
                'page' => InstituteProfileSettings::class,
                'target' => 'Name & Code',
                'title' => 'প্রতিষ্ঠানের নাম ও কোড',
                'keywords' => ['স্কুলের নাম', 'প্রতিষ্ঠানের নাম', 'school name', 'institute name', 'institute code', 'কোড'],
                'description' => 'প্রতিষ্ঠানের নাম (ইংরেজি ও বাংলা) এবং কোড',
            ],
            [
                'page' => SessionWorkingDaysSettings::class,
                'target' => 'Working Days',
                'title' => 'সাপ্তাহিক ছুটির দিন',
                'keywords' => ['সাপ্তাহিক ছুটি', 'weekend', 'শুক্রবার', 'শনিবার', 'friday', 'working days', 'কর্মদিবস'],
                'description' => 'সপ্তাহের কোন দিন স্কুল বন্ধ',
            ],
            [
                'page' => SessionWorkingDaysSettings::class,
                'target' => 'Academic Session',
                'title' => 'কলেজের সেশন শুরুর মাস',
                'keywords' => ['সেশন', 'শিক্ষাবর্ষ', 'session', 'college session', 'কলেজ'],
                'description' => 'কলেজের শিক্ষাবর্ষ কোন মাসে শুরু',
            ],
            [
                'page' => InstituteProfileSettings::class,
                'target' => 'Address & EIIN',
                'title' => 'প্রতিষ্ঠানের ঠিকানা, EIIN ও প্রতিষ্ঠার সাল',
                'keywords' => ['ঠিকানা', 'address', 'eiin', 'প্রতিষ্ঠার সাল', 'established year'],
                'description' => 'ডকুমেন্টে নামের নিচে ছাপা ঠিকানা, EIIN ও প্রতিষ্ঠার সাল',
            ],
            [
                'page' => BrandingSettings::class,
                'target' => 'Logo & Seal',
                'title' => 'প্রতিষ্ঠানের লোগো ও সিল',
                'keywords' => ['লোগো', 'logo', 'সিল', 'seal', 'stamp', 'মোহর'],
                'description' => 'সব ডকুমেন্টে ছাপা হওয়া লোগো ও সিল',
            ],
            [
                'page' => BrandingSettings::class,
                'target' => 'Head Signatory',
                'title' => 'প্রধানের পদবি ও স্বাক্ষর',
                'keywords' => ['স্বাক্ষর', 'signature', 'প্রধান শিক্ষক', 'principal', 'অধ্যক্ষ', 'head teacher', 'পদবি'],
                'description' => 'ডকুমেন্টে প্রধানের স্বাক্ষর ও তার নিচের পদবি',
            ],
            [
                'page' => ResultSettings::class,
                'target' => 'Result',
                'title' => 'রেজাল্টের পূর্ণমান, মেধাক্রম ও প্রকাশের তারিখ',
                'keywords' => ['মেধাক্রম', 'merit order', 'rank order', 'পূর্ণমান', 'full marks', 'প্রকাশের তারিখ', 'published date', 'result setting'],
                'description' => 'রেজাল্টের পূর্ণমান, মেধাক্রম কীভাবে হবে ও প্রকাশের তারিখ দেখানো',
            ],
            [
                'page' => ResultSettings::class,
                'target' => 'Attendance Marks',
                'title' => 'উপস্থিতির নম্বরের ধাপ',
                'keywords' => ['উপস্থিতির নম্বর', 'attendance marks', 'হাজিরার নম্বর', 'attendance steps'],
                'description' => 'কত শতাংশ উপস্থিতিতে কত নম্বর - সব রেজাল্ট রুলের জন্য',
            ],
            [
                'page' => ResultSettings::class,
                'target' => 'Merged Subjects',
                'title' => 'মার্জ করা বিষয়ের পাসের নিয়ম',
                'keywords' => ['মার্জ', 'merge', 'merged subject', '১ম পত্র', '২য় পত্র', 'first paper', 'second paper', 'পত্র'],
                'description' => '১ম + ২য় পত্র মিলিয়ে একটা বিষয় - পাস, অনুপস্থিতি ও রাউন্ডিংয়ের নিয়ম',
            ],
            [
                'page' => PrintDocumentSettings::class,
                'target' => 'Admit Card',
                'title' => 'প্রবেশপত্রের ফুটার ও QR কোড',
                'keywords' => ['প্রবেশপত্র', 'admit card', 'admit footer', 'qr'],
                'description' => 'প্রবেশপত্রের নিচের লেখা ও যাচাইয়ের QR কোড',
            ],
            [
                'page' => MarksheetSettings::class,
                'target' => 'Marksheet',
                'title' => 'মার্কশিটের লোগো, জলছাপ, র‍্যাংক ও ডাউনলোড',
                'keywords' => ['মার্কশিট সেটিংস', 'marksheet setting', 'জলছাপ', 'watermark', 'র‍্যাংক', 'rank', 'ফেল করা শিক্ষার্থীর র‍্যাংক', 'qr', 'শিক্ষার্থী মার্কশিট ডাউনলোড', 'student download'],
                'description' => 'মার্কশিটে লোগো, জলছাপ, ফুটার, র‍্যাংক দেখানো, QR ও শিক্ষার্থীর ডাউনলোড',
            ],
            [
                'page' => MarksheetSettings::class,
                'target' => 'Marksheet Columns & Page',
                'title' => 'মার্কশিটের কলামের নাম ও পৃষ্ঠার দিক',
                'keywords' => ['মার্কশিটের কলাম', 'column', 'কলাম', 'cq', 'mcq', 'সৃজনশীল', 'portrait', 'landscape', 'পৃষ্ঠার দিক', 'orientation', 'out of'],
                'description' => 'কলামের নাম বদলানো বা লুকানো, পোর্ট্রেট / ল্যান্ডস্কেপ',
            ],
            [
                'page' => CertificateSettingsPage::class,
                'target' => 'Certificate Text',
                'title' => 'প্রত্যয়নপত্র ও প্রশংসাপত্রের লেখা',
                'keywords' => ['সনদের লেখা', 'certificate text', 'testimonial text', 'প্রশংসাপত্রের লেখা', 'প্রত্যয়নপত্রের লেখা'],
                'description' => 'প্রত্যয়নপত্র ও প্রশংসাপত্রে কী লেখা ছাপা হবে, বাংলা ও ইংরেজিতে',
            ],
            [
                'page' => StudentCertificateResource::class,
                'target' => 'Class Testimonials',
                'title' => 'পুরো ক্লাসের প্রশংসাপত্র একসাথে',
                'keywords' => ['ক্লাসের প্রশংসাপত্র', 'class testimonial', 'bulk testimonial', 'সবার প্রশংসাপত্র', 'পাসের সনদ'],
                'description' => 'একটা শ্রেণির পাস করা সবাইকে একসাথে প্রশংসাপত্র দেওয়া ও এক PDF-এ নামানো',
            ],
            [
                'page' => PrintDocumentSettings::class,
                'target' => 'Fee Payment Slip',
                'title' => 'ফি রশিদের QR কোড ও শিক্ষার্থীর দেখা',
                'keywords' => ['রশিদ', 'receipt', 'slip', 'ফি রশিদ', 'qr', 'শিক্ষার্থীর রশিদ'],
                'description' => 'ফি জমার রশিদে যাচাইয়ের QR কোড, আর শিক্ষার্থী নিজের রশিদ দেখতে পারবে কি না',
            ],
        ];

        foreach (LogoSheet::cases() as $sheet) {
            $places[] = [
                'page' => PrintDocumentSettings::class,
                'target' => $sheet->getLabel(),
                'title' => "{$sheet->getLabel()}-এর লোগো",
                'keywords' => [$sheet->getLabel(), 'লোগো', 'logo', $sheet === LogoSheet::TabulationSheet ? 'ট্যাবুলেশন' : 'রিপোর্ট'],
                'description' => "{$sheet->getLabel()}-এ লোগো ছাপা হবে কিনা ও কোথায়",
            ];
        }

        return $places;
    }

    /**
     * @return list<array{page: class-string, target: string, title: string, keywords: list<string>, description: string}>
     */
    private static function otherSettings(): array
    {
        return [
            [
                'page' => ManageAttendanceSettings::class,
                'target' => 'Attendance Mode',
                'title' => 'উপস্থিতি নেওয়ার পদ্ধতি',
                'keywords' => ['হাজিরার পদ্ধতি', 'attendance mode', 'মেশিন', 'device', 'manual', 'হাতে'],
                'description' => 'হাতে নাকি মেশিনে উপস্থিতি নেওয়া হবে',
            ],
            [
                'page' => ManageAttendanceSettings::class,
                'target' => 'School Hours',
                'title' => 'স্কুলের সময় ও দেরির সময়',
                'keywords' => ['স্কুলের সময়', 'school time', 'school hours', 'দেরি', 'late time', 'ছুটির সময়'],
                'description' => 'স্কুল শুরু-শেষের সময় ও কখন থেকে দেরি ধরা হবে',
            ],
            [
                'page' => SmsSettings::class,
                'target' => 'SMS Service',
                'title' => 'SMS চালু / বন্ধ',
                'keywords' => ['sms চালু', 'sms বন্ধ', 'sms service', 'sender id'],
                'description' => 'SMS পাঠানো চালু বা বন্ধ করা',
            ],
            [
                'page' => SmsSettings::class,
                'target' => 'SMS Balance',
                'title' => 'SMS ব্যালেন্স',
                'keywords' => ['sms ব্যালেন্স', 'sms balance', 'কত sms বাকি'],
                'description' => 'কত টাকার SMS বাকি আছে',
            ],
            [
                'page' => SmsSettings::class,
                'target' => 'Events & Templates',
                'title' => 'কোন ঘটনায় SMS যাবে ও তার লেখা',
                'keywords' => ['sms template', 'টেমপ্লেট', 'অনুপস্থিত হলে sms', 'absent sms', 'result sms', 'রেজাল্টের sms', 'fee sms', 'event'],
                'description' => 'অনুপস্থিতি, রেজাল্ট, ফি ইত্যাদিতে কাকে কী SMS যাবে',
            ],
        ];
    }

    /**
     * @return list<array{page: class-string, target: string, title: string, keywords: list<string>, description: string}>
     */
    private static function listPageButtons(): array
    {
        return [
            [
                'page' => MarksheetResource::class,
                'target' => 'Generate Marksheets',
                'title' => 'মার্কশিট তৈরি (Generate)',
                'keywords' => ['মার্কশিট তৈরি', 'মার্কশিট জেনারেট', 'generate marksheet', 'marksheet print', 'মার্কশিট প্রিন্ট'],
                'description' => 'একটা পরীক্ষার সব ক্লাসের মার্কশিট তৈরি',
            ],
            [
                'page' => AdmitCardResource::class,
                'target' => 'Generate Admit Cards',
                'title' => 'প্রবেশপত্র তৈরি (Generate)',
                'keywords' => ['প্রবেশপত্র তৈরি', 'এডমিট কার্ড তৈরি', 'generate admit card', 'admit print'],
                'description' => 'একটা পরীক্ষার প্রবেশপত্র তৈরি',
            ],
            [
                'page' => FeeStructureResource::class,
                'target' => 'Generate Invoices',
                'title' => 'ফি-এর ইনভয়েস তৈরি',
                'keywords' => ['ইনভয়েস তৈরি', 'বিল তৈরি', 'generate invoice', 'মাসিক বিল', 'monthly fee'],
                'description' => 'ফি কাঠামো থেকে শিক্ষার্থীদের মাসিক / বাৎসরিক বিল তৈরি',
            ],
            [
                'page' => FeeStructureResource::class,
                'target' => 'Copy to New Session',
                'title' => 'ফি কাঠামো নতুন বছরে কপি',
                'keywords' => ['নতুন বছর', 'new session', 'ফি কপি', 'copy fee structure'],
                'description' => 'আগের বছরের ফি কাঠামো নতুন শিক্ষাবর্ষে কপি',
            ],
            [
                'page' => FeePaymentResource::class,
                'target' => 'New Payment',
                'title' => 'নতুন ফি জমা নেওয়া',
                'keywords' => ['ফি জমা', 'ফি আদায়', 'new payment', 'টাকা নেওয়া', 'collect fee', 'বেতন নেওয়া'],
                'description' => 'শিক্ষার্থীর কাছ থেকে ফি নেওয়া শুরু',
            ],
            [
                'page' => StudentFeeDiscountResource::class,
                'target' => 'Add Discount',
                'title' => 'শিক্ষার্থীকে ছাড় দেওয়া',
                'keywords' => ['ছাড় দেওয়া', 'add discount', 'মওকুফ', 'বৃত্তি দেওয়া'],
                'description' => 'কোনো শিক্ষার্থীকে ফি-তে ছাড় যোগ করা',
            ],
            [
                'page' => SalaryInvoiceResource::class,
                'target' => 'Generate Monthly Invoices',
                'title' => 'মাসিক বেতন শিট তৈরি',
                'keywords' => ['বেতন শিট তৈরি', 'salary sheet', 'generate salary', 'মাসের বেতন'],
                'description' => 'সব শিক্ষক ও স্টাফের মাসের বেতনের বিল একসাথে তৈরি',
            ],
            [
                'page' => SalaryInvoiceResource::class,
                'target' => 'Create Manual Invoice',
                'title' => 'হাতে বেতনের বিল তৈরি',
                'keywords' => ['manual salary', 'একজনের বেতন বিল', 'manual invoice'],
                'description' => 'একজনের জন্য আলাদা বেতনের বিল',
            ],
            [
                'page' => SalaryPaymentResource::class,
                'target' => 'Payroll Batch Payment',
                'title' => 'একসাথে সবার বেতন দেওয়া',
                'keywords' => ['batch payment', 'সবার বেতন', 'payroll', 'একসাথে বেতন'],
                'description' => 'বাছাই করা শিক্ষক / স্টাফের বেতন একসাথে পরিশোধ',
            ],
            [
                'page' => SalaryPaymentResource::class,
                'target' => 'Individual Payment',
                'title' => 'একজনের বেতন দেওয়া',
                'keywords' => ['individual payment', 'একজনের বেতন', 'বেতন পরিশোধ'],
                'description' => 'একজন শিক্ষক / স্টাফের বেতন পরিশোধ',
            ],
            [
                'page' => SmsRechargeRequestResource::class,
                'target' => 'New Recharge Request',
                'title' => 'SMS রিচার্জের অনুরোধ',
                'keywords' => ['sms রিচার্জ', 'recharge', 'sms কেনা'],
                'description' => 'SMS ব্যালেন্স কেনার অনুরোধ পাঠানো',
            ],
            [
                'page' => SubjectResource::class,
                'target' => 'Import (Excel)',
                'title' => 'Excel দিয়ে বিষয় যোগ',
                'keywords' => ['বিষয় excel', 'subject import', 'excel upload', 'একসাথে বিষয়'],
                'description' => 'Excel ফাইল থেকে একসাথে অনেক বিষয় যোগ',
            ],
            [
                'page' => SubjectResource::class,
                'target' => 'Subject List (PDF)',
                'title' => 'বিষয়ের তালিকা PDF',
                'keywords' => ['বিষয়ের তালিকা', 'subject list', 'subject pdf'],
                'description' => 'সব বিষয়ের তালিকা PDF-এ ডাউনলোড',
            ],
            [
                'page' => TeacherProfileResource::class,
                'target' => 'Import (Excel)',
                'title' => 'Excel দিয়ে শিক্ষক যোগ',
                'keywords' => ['শিক্ষক excel', 'teacher import', 'excel upload', 'একসাথে শিক্ষক'],
                'description' => 'Excel ফাইল থেকে একসাথে অনেক শিক্ষক যোগ',
            ],
            [
                'page' => TeacherProfileResource::class,
                'target' => 'Teacher List (PDF)',
                'title' => 'শিক্ষকের তালিকা PDF',
                'keywords' => ['শিক্ষকের তালিকা', 'teacher list', 'teacher pdf'],
                'description' => 'সব শিক্ষকের তালিকা PDF-এ ডাউনলোড',
            ],
        ];
    }
}
