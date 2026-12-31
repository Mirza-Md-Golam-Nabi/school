<?php

namespace App\Support\FeatureSearch;

use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Pages\AccountStatement;
use App\Filament\Pages\ExamAttendanceTotals;
use App\Filament\Pages\Faqs;
use App\Filament\Pages\FeatureSearchMisses;
use App\Filament\Pages\FeeWaiverReport;
use App\Filament\Pages\GradeScaleSettings;
use App\Filament\Pages\InstituteSettings\BrandingSettings;
use App\Filament\Pages\InstituteSettings\CertificateSettingsPage;
use App\Filament\Pages\InstituteSettings\InstituteProfileSettings;
use App\Filament\Pages\InstituteSettings\MarksheetSettings;
use App\Filament\Pages\InstituteSettings\PrintDocumentSettings;
use App\Filament\Pages\InstituteSettings\ResultSettings;
use App\Filament\Pages\InstituteSettings\SessionWorkingDaysSettings;
use App\Filament\Pages\LateArrivalsReport;
use App\Filament\Pages\ManageAttendanceSettings;
use App\Filament\Pages\MyIdCard;
use App\Filament\Pages\NotificationStatus;
use App\Filament\Pages\PromoteStudents;
use App\Filament\Pages\QuestionBankSettings;
use App\Filament\Pages\SeatPlan;
use App\Filament\Pages\SmsSettings;
use App\Filament\Pages\StaffAttendance;
use App\Filament\Pages\StaffIdCards;
use App\Filament\Pages\StudentAttendance;
use App\Filament\Pages\StudentAttendanceRanking;
use App\Filament\Pages\StudentAttendanceReport;
use App\Filament\Pages\StudentIdCards;
use App\Filament\Pages\SubjectExemptions;
use App\Filament\Pages\TeacherAttendance;
use App\Filament\Pages\TeacherIdCards;
use App\Filament\Resources\AccountTransactions\AccountTransactionResource;
use App\Filament\Resources\AccountTransfers\AccountTransferResource;
use App\Filament\Resources\ActingAdmins\ActingAdminResource;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\AdmitCards\AdmitCardResource;
use App\Filament\Resources\AttendanceDevices\AttendanceDeviceResource;
use App\Filament\Resources\Classes\ClassesResource;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\ExamTypes\ExamTypeResource;
use App\Filament\Resources\FeeDiscounts\FeeDiscountResource;
use App\Filament\Resources\FeePackages\FeePackageResource;
use App\Filament\Resources\FeePayments\FeePaymentResource;
use App\Filament\Resources\FeeStructures\FeeStructureResource;
use App\Filament\Resources\FeeTypes\FeeTypeResource;
use App\Filament\Resources\FundTransactions\FundTransactionResource;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\LeaveApplications\LeaveApplicationResource;
use App\Filament\Resources\LeaveTypes\LeaveTypeResource;
use App\Filament\Resources\Marksheets\MarksheetResource;
use App\Filament\Resources\Notices\NoticeResource;
use App\Filament\Resources\PublicHolidays\PublicHolidayResource;
use App\Filament\Resources\ResultPublishSchedules\ResultPublishScheduleResource;
use App\Filament\Resources\ResultRules\ResultRuleResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Filament\Resources\SalaryBulkPayments\SalaryBulkPaymentResource;
use App\Filament\Resources\SalaryComponents\SalaryComponentResource;
use App\Filament\Resources\SalaryInvoices\SalaryInvoiceResource;
use App\Filament\Resources\SalaryPayments\SalaryPaymentResource;
use App\Filament\Resources\SalaryStructures\SalaryStructureResource;
use App\Filament\Resources\SchoolAccounts\SchoolAccountResource;
use App\Filament\Resources\SmsBalanceTransactions\SmsBalanceTransactionResource;
use App\Filament\Resources\SmsLogs\SmsLogResource;
use App\Filament\Resources\SmsRechargeRequests\SmsRechargeRequestResource;
use App\Filament\Resources\SmsVendors\SmsVendorResource;
use App\Filament\Resources\StaffProfiles\StaffProfileResource;
use App\Filament\Resources\StudentCertificates\StudentCertificateResource;
use App\Filament\Resources\StudentFeeDiscounts\StudentFeeDiscountResource;
use App\Filament\Resources\StudentFeeInvoices\StudentFeeInvoiceResource;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Filament\Resources\TeacherProfiles\TeacherProfileResource;
use App\Filament\Resources\TransactionCategories\TransactionCategoryResource;
use App\Filament\Resources\TransferCertificates\TransferCertificateResource;

/**
 * The other names every admin menu answers to in the feature search - Bangla,
 * English and Banglish - with one line on what it is for. Every page or
 * resource in the admin sidebar must have an entry here (a test checks it).
 */
class AdminFeatureKeywords
{
    /**
     * @return array<class-string, array{keywords: list<string>, description: string}>
     */
    public static function menus(): array
    {
        return [
            Dashboard::class => [
                'keywords' => ['ড্যাশবোর্ড', 'হোম', 'home', 'overview', 'সারসংক্ষেপ', 'সতর্কতা', 'alert'],
                'description' => 'স্কুলের সারসংক্ষেপ, সতর্কতা ও দ্রুত কাজের বাটন',
            ],

            SubjectResource::class => [
                'keywords' => ['বিষয়', 'সাবজেক্ট', 'subject', 'বিষয়ের তালিকা', 'paper', 'পত্র', 'বিষয় কোড'],
                'description' => 'স্কুলের সব বিষয় তৈরি, কোড ও ক্রম ঠিক করা',
            ],
            GroupResource::class => [
                'keywords' => ['গ্রুপ', 'বিভাগ', 'science', 'বিজ্ঞান', 'commerce', 'ব্যবসায়', 'arts', 'humanities', 'মানবিক'],
                'description' => 'বিজ্ঞান, মানবিক, ব্যবসায় শিক্ষা ইত্যাদি গ্রুপ',
            ],
            ClassesResource::class => [
                'keywords' => ['ক্লাস', 'শ্রেণি', 'শ্রেণী', 'class', 'section', 'সেকশন', 'শাখা', 'class teacher', 'ক্লাস টিচার', 'শ্রেণি শিক্ষক', 'সিলেবাস', 'syllabus', 'roll', 'রোল'],
                'description' => 'ক্লাস, সেকশন, ক্লাসের বিষয়, ক্লাস টিচার ও রোলের নিয়ম',
            ],
            RoutineSetResource::class => [
                'keywords' => ['ক্লাস রুটিন', 'রুটিন', 'class routine', 'routine', 'timetable', 'time table', 'সময়সূচি', 'পিরিয়ড', 'period', 'রুটিন ইনচার্জ', 'routine incharge', 'শিক্ষকের সময়-সংঘর্ষ', 'clash', 'রুম', 'room', 'auto fill', 'অটো রুটিন', 'বদলি শিক্ষক', 'substitute', 'প্রক্সি', 'proxy class'],
                'description' => 'প্রাইমারি বা সেকেন্ডারির ক্লাস রুটিন তৈরি, Auto Fill ও বদলি শিক্ষক - একই শিক্ষক বা রুম একই সময়ে দুই জায়গায় থাকলে লাল দেখায়',
            ],
            ExamTypeResource::class => [
                'keywords' => ['পরীক্ষার ধরন', 'exam type', 'অর্ধবার্ষিক', 'বার্ষিক', 'half yearly', 'annual', 'final', 'tutorial', 'টিউটোরিয়াল', 'সাময়িক', 'default subject config'],
                'description' => 'অর্ধবার্ষিক, বার্ষিক, টিউটোরিয়ালের মতো পরীক্ষার ধরন ও ডিফল্ট নম্বর',
            ],
            ExamResource::class => [
                'keywords' => ['পরীক্ষা', 'এক্সাম', 'exam', 'মার্কস', 'নম্বর', 'marks', 'mark entry', 'মার্কস এন্ট্রি', 'নম্বর দেওয়া', 'রেজাল্ট', 'ফলাফল', 'result', 'ট্যাবুলেশন', 'tabulation', 'মেধাক্রম', 'merit', 'rank', 'gpa', 'publish', 'প্রকাশ', 'রুটিন', 'routine', 'schedule'],
                'description' => 'পরীক্ষা তৈরি, বিষয় ও নম্বর, মার্কস এন্ট্রি, রেজাল্ট ও প্রকাশ',
            ],
            ResultPublishScheduleResource::class => [
                'keywords' => ['রেজাল্ট প্রকাশের সময়', 'result publish', 'schedule', 'নির্দিষ্ট সময়ে প্রকাশ', 'auto publish', 'ফলাফল প্রকাশ'],
                'description' => 'নির্দিষ্ট সময়ে নিজে থেকে রেজাল্ট প্রকাশ',
            ],
            ResultRuleResource::class => [
                'keywords' => ['রেজাল্ট রুল', 'result rule', 'একাধিক পরীক্ষা', 'combined result', 'চূড়ান্ত ফলাফল', 'final result', 'weight', 'শতাংশ', 'attendance marks', 'উপস্থিতির নম্বর'],
                'description' => 'একাধিক পরীক্ষা মিলিয়ে চূড়ান্ত রেজাল্টের নিয়ম',
            ],
            SubjectExemptions::class => [
                'keywords' => ['অব্যাহতি', 'exemption', 'বিষয় থেকে অব্যাহতি', 'exempt', 'ছাড়'],
                'description' => 'কোনো শিক্ষার্থীকে নির্দিষ্ট বিষয় থেকে অব্যাহতি দেওয়া',
            ],

            StudentAttendance::class => [
                'keywords' => ['হাজিরা', 'উপস্থিতি', 'attendance', 'hajira', 'অনুপস্থিত', 'absent', 'শিক্ষার্থীর উপস্থিতি'],
                'description' => 'শিক্ষার্থীদের প্রতিদিনের উপস্থিতি নেওয়া ও দেখা',
            ],
            TeacherAttendance::class => [
                'keywords' => ['শিক্ষকের হাজিরা', 'শিক্ষক উপস্থিতি', 'teacher attendance', 'hajira'],
                'description' => 'শিক্ষকদের উপস্থিতি নেওয়া ও দেখা',
            ],
            StaffAttendance::class => [
                'keywords' => ['স্টাফের হাজিরা', 'কর্মচারী উপস্থিতি', 'staff attendance', 'hajira'],
                'description' => 'স্টাফদের উপস্থিতি নেওয়া ও দেখা',
            ],
            StudentAttendanceRanking::class => [
                'keywords' => ['উপস্থিতির র‍্যাংকিং', 'সবচেয়ে বেশি উপস্থিত', 'attendance ranking', 'নিয়মিত শিক্ষার্থী'],
                'description' => 'কোন শিক্ষার্থী সবচেয়ে বেশি উপস্থিত তার তালিকা',
            ],
            ExamAttendanceTotals::class => [
                'keywords' => ['মোট উপস্থিতি', 'কর্মদিবস', 'working days', 'attendance total', 'উপস্থিতির নম্বর'],
                'description' => 'পরীক্ষার জন্য প্রতিটা শিক্ষার্থীর মোট উপস্থিতি',
            ],
            LateArrivalsReport::class => [
                'keywords' => ['দেরি', 'দেরিতে আসা', 'late', 'late arrival', 'লেট', 'কতদিন দেরি', 'late student'],
                'description' => 'কে কবে দেরিতে এসেছে, কোন শিক্ষার্থী কতদিন দেরি করেছে',
            ],
            AttendanceDeviceResource::class => [
                'keywords' => ['ডিভাইস', 'মেশিন', 'device', 'fingerprint', 'ফিঙ্গারপ্রিন্ট', 'zkteco', 'biometric', 'বায়োমেট্রিক', 'punch', 'rfid', 'card number', 'কার্ড নম্বর'],
                'description' => 'হাজিরার ফিঙ্গারপ্রিন্ট / কার্ড মেশিন যুক্ত করা, কার্ড নম্বর Excel দিয়ে তোলা',
            ],
            ManageAttendanceSettings::class => [
                'keywords' => ['উপস্থিতির সেটিংস', 'attendance settings', 'সময়', 'office time', 'late penalty', 'দেরির জরিমানা', 'ছুটির দিন', 'weekend'],
                'description' => 'স্কুলের সময়, দেরির নিয়ম ও সাপ্তাহিক ছুটি',
            ],

            StudentProfileResource::class => [
                'keywords' => ['শিক্ষার্থী', 'ছাত্র', 'ছাত্রী', 'student', 'ভর্তি', 'admission', 'প্রোফাইল', 'profile', 'password', 'পাসওয়ার্ড', 'student list', 'ছাত্রের তালিকা'],
                'description' => 'শিক্ষার্থী ভর্তি, প্রোফাইল, তালিকা ও পাসওয়ার্ড',
            ],
            TeacherProfileResource::class => [
                'keywords' => ['শিক্ষক', 'teacher', 'স্যার', 'ম্যাডাম', 'শিক্ষকের তালিকা', 'profile', 'প্রোফাইল'],
                'description' => 'শিক্ষক যোগ করা ও তাদের প্রোফাইল',
            ],
            StaffProfileResource::class => [
                'keywords' => ['স্টাফ', 'কর্মচারী', 'staff', 'employee', 'অফিস সহকারী', 'profile'],
                'description' => 'স্টাফ / কর্মচারী যোগ করা ও তাদের প্রোফাইল',
            ],
            PromoteStudents::class => [
                'keywords' => ['প্রমোশন', 'promote', 'promotion', 'পরের ক্লাস', 'নতুন ক্লাসে তোলা', 'উত্তীর্ণ', 'নতুন বছর', 'new session'],
                'description' => 'শিক্ষার্থীদের পরের ক্লাসে তোলা ও নতুন রোল',
            ],

            FeeTypeResource::class => [
                'keywords' => ['ফি এর ধরন', 'fee type', 'বেতন', 'টিউশন ফি', 'tuition', 'ভর্তি ফি', 'admission fee', 'exam fee', 'পরীক্ষার ফি'],
                'description' => 'টিউশন, ভর্তি, পরীক্ষা ইত্যাদি ফি-এর ধরন',
            ],
            FeeDiscountResource::class => [
                'keywords' => ['ছাড়', 'ডিসকাউন্ট', 'discount', 'waiver', 'মওকুফ', 'বৃত্তি', 'scholarship', 'half free', 'full free'],
                'description' => 'ফি-তে ছাড়ের ধরন তৈরি',
            ],
            StudentFeeDiscountResource::class => [
                'keywords' => ['শিক্ষার্থীর ছাড়', 'student discount', 'মওকুফ', 'বৃত্তি', 'scholarship'],
                'description' => 'কোন শিক্ষার্থী কোন ছাড় পাবে',
            ],
            SchoolAccountResource::class => [
                'keywords' => ['হিসাব', 'অ্যাকাউন্ট', 'account', 'bank', 'ব্যাংক', 'ক্যাশ', 'cash', 'bkash', 'বিকাশ', 'nagad', 'নগদ'],
                'description' => 'স্কুলের ক্যাশ, ব্যাংক ও মোবাইল ব্যাংকিং হিসাব',
            ],
            FeePackageResource::class => [
                'keywords' => ['ফি প্যাকেজ', 'package', 'ভর্তির প্যাকেজ', 'admission package', 'একসাথে ফি'],
                'description' => 'কয়েকটা ফি এক প্যাকেজে একসাথে আদায়',
            ],
            FeeStructureResource::class => [
                'keywords' => ['ফি কাঠামো', 'fee structure', 'ফি এর পরিমাণ', 'fee amount', 'মাসিক বেতন', 'কত টাকা'],
                'description' => 'কোন ক্লাসে কোন ফি কত টাকা',
            ],
            StudentFeeInvoiceResource::class => [
                'keywords' => ['ইনভয়েস', 'invoice', 'বকেয়া', 'due', 'বিল', 'bill', 'বেতনের বিল', 'late fee', 'জরিমানা'],
                'description' => 'শিক্ষার্থীদের ফি-এর বিল ও বকেয়া',
            ],
            FeePaymentResource::class => [
                'keywords' => ['ফি আদায়', 'ফি জমা', 'payment', 'টাকা নেওয়া', 'collect', 'রশিদ', 'receipt', 'slip', 'স্লিপ', 'বেতন নেওয়া', 'বেতন আদায়'],
                'description' => 'শিক্ষার্থীর কাছ থেকে ফি নেওয়া ও রশিদ',
            ],
            FeeWaiverReport::class => [
                'keywords' => ['মওকুফ রিপোর্ট', 'waiver report', 'ছাড়ের রিপোর্ট', 'discount report'],
                'description' => 'কাকে কত টাকা মওকুফ দেওয়া হয়েছে তার রিপোর্ট',
            ],

            NoticeResource::class => [
                'keywords' => ['নোটিশ', 'বিজ্ঞপ্তি', 'notice', 'ঘোষণা', 'announcement', 'notish'],
                'description' => 'শিক্ষার্থী, শিক্ষক বা সবার জন্য নোটিশ দেওয়া',
            ],
            NotificationStatus::class => [
                'keywords' => ['নোটিফিকেশন', 'notification', 'push', 'পুশ', 'বার্তা পৌঁছেছে কিনা'],
                'description' => 'পাঠানো নোটিফিকেশন কার কাছে পৌঁছেছে',
            ],
            Faqs::class => [
                'keywords' => ['প্রশ্নোত্তর', 'faq', 'সাধারণ প্রশ্ন', 'সাহায্য', 'help'],
                'description' => 'সফটওয়্যার ব্যবহারের সাধারণ প্রশ্ন ও উত্তর',
            ],

            SmsSettings::class => [
                'keywords' => ['এসএমএস', 'sms', 'মেসেজ', 'message', 'sms setting', 'sender id'],
                'description' => 'কখন কাকে SMS যাবে তার সেটিংস',
            ],
            SmsVendorResource::class => [
                'keywords' => ['sms vendor', 'sms কোম্পানি', 'gateway', 'api key'],
                'description' => 'SMS পাঠানোর কোম্পানি / গেটওয়ে',
            ],
            SmsRechargeRequestResource::class => [
                'keywords' => ['রিচার্জ', 'recharge', 'sms কেনা', 'sms balance', 'ব্যালেন্স'],
                'description' => 'SMS ব্যালেন্স রিচার্জের অনুরোধ',
            ],
            SmsBalanceTransactionResource::class => [
                'keywords' => ['sms ব্যালেন্স', 'balance', 'ব্যালেন্সের ইতিহাস', 'sms খরচ'],
                'description' => 'SMS ব্যালেন্স কবে কত বাড়ল-কমল',
            ],
            SmsLogResource::class => [
                'keywords' => ['sms লগ', 'sms log', 'পাঠানো sms', 'sent sms', 'message history'],
                'description' => 'কোন SMS কাকে পাঠানো হয়েছে',
            ],

            SeatPlan::class => [
                'keywords' => ['আসন বিন্যাস', 'সিট প্ল্যান', 'seat plan', 'seat', 'সিট', 'রুম'],
                'description' => 'পরীক্ষার আসন বিন্যাস PDF',
            ],
            StaffIdCards::class => [
                'keywords' => ['আইডি কার্ড', 'id card', 'পরিচয়পত্র', 'স্টাফের আইডি কার্ড', 'card'],
                'description' => 'স্টাফদের আইডি কার্ড তৈরি',
            ],
            StudentAttendanceReport::class => [
                'keywords' => ['উপস্থিতি রিপোর্ট', 'হাজিরা রিপোর্ট', 'attendance report', 'মাসিক রিপোর্ট', 'monthly report', 'attendance sheet'],
                'description' => 'মাসিক উপস্থিতি রিপোর্ট PDF',
            ],
            StudentIdCards::class => [
                'keywords' => ['আইডি কার্ড', 'id card', 'পরিচয়পত্র', 'শিক্ষার্থীর আইডি কার্ড', 'student card', 'card'],
                'description' => 'শিক্ষার্থীদের আইডি কার্ড ডিজাইন ও তৈরি',
            ],
            TeacherIdCards::class => [
                'keywords' => ['আইডি কার্ড', 'id card', 'পরিচয়পত্র', 'শিক্ষকের আইডি কার্ড', 'card'],
                'description' => 'শিক্ষকদের আইডি কার্ড তৈরি',
            ],
            AdmitCardResource::class => [
                'keywords' => ['প্রবেশপত্র', 'এডমিট কার্ড', 'অ্যাডমিট কার্ড', 'admit card', 'admit'],
                'description' => 'পরীক্ষার প্রবেশপত্র তৈরি ও ডাউনলোড',
            ],
            MarksheetResource::class => [
                'keywords' => ['মার্কশিট', 'মার্কসশিট', 'marksheet', 'mark sheet', 'রেজাল্ট কার্ড', 'result card', 'transcript', 'ফলাফল পত্র', 'রেজাল্ট'],
                'description' => 'পরীক্ষার মার্কশিট তৈরি ও ডাউনলোড',
            ],
            TransferCertificateResource::class => [
                'keywords' => ['ছাড়পত্র', 'টিসি', 'tc', 'transfer certificate', 'স্কুল ছাড়া', 'সার্টিফিকেট', 'certificate'],
                'description' => 'শিক্ষার্থীর ছাড়পত্র (TC) তৈরি',
            ],
            StudentCertificateResource::class => [
                'keywords' => ['প্রত্যয়নপত্র', 'প্রশংসাপত্র', 'testimonial', 'পাসের সনদ', 'সনদ', 'সার্টিফিকেট', 'certificate', 'studentship certificate', 'পড়ে তার প্রমাণ'],
                'description' => 'শিক্ষার্থীকে দেওয়া প্রত্যয়নপত্র ও প্রশংসাপত্রের তালিকা, আবার প্রিন্ট ও বাতিল',
            ],

            LeaveTypeResource::class => [
                'keywords' => ['ছুটির ধরন', 'leave type', 'নৈমিত্তিক ছুটি', 'casual leave', 'অসুস্থতা ছুটি', 'sick leave'],
                'description' => 'নৈমিত্তিক, অসুস্থতা ইত্যাদি ছুটির ধরন ও দিন',
            ],
            LeaveApplicationResource::class => [
                'keywords' => ['ছুটির আবেদন', 'leave', 'leave application', 'ছুটি', 'ছুটি মঞ্জুর', 'approve'],
                'description' => 'শিক্ষক ও স্টাফের ছুটির আবেদন মঞ্জুর / বাতিল',
            ],
            ActingAdminResource::class => [
                'keywords' => ['ভারপ্রাপ্ত', 'acting admin', 'ভারপ্রাপ্ত প্রধান শিক্ষক', 'দায়িত্ব', 'acting'],
                'description' => 'প্রধান শিক্ষকের অনুপস্থিতিতে ভারপ্রাপ্ত দায়িত্ব',
            ],
            PublicHolidayResource::class => [
                'keywords' => ['সরকারি ছুটি', 'ছুটির দিন', 'holiday', 'public holiday', 'বন্ধ', 'calendar'],
                'description' => 'সরকারি ও স্কুলের ছুটির দিন',
            ],

            SalaryComponentResource::class => [
                'keywords' => ['বেতনের অংশ', 'salary component', 'ভাতা', 'allowance', 'কর্তন', 'deduction', 'বাড়ি ভাড়া'],
                'description' => 'মূল বেতন, ভাতা ও কর্তনের অংশ',
            ],
            SalaryStructureResource::class => [
                'keywords' => ['বেতন কাঠামো', 'salary structure', 'বেতন', 'salary', 'beton'],
                'description' => 'কোন শিক্ষক / স্টাফের বেতন কত',
            ],
            SalaryInvoiceResource::class => [
                'keywords' => ['বেতন শিট', 'salary invoice', 'বেতনের বিল', 'salary sheet', 'payslip', 'beton'],
                'description' => 'মাসিক বেতনের বিল তৈরি',
            ],
            SalaryPaymentResource::class => [
                'keywords' => ['বেতন দেওয়া', 'salary payment', 'বেতন পরিশোধ', 'pay salary', 'beton'],
                'description' => 'শিক্ষক ও স্টাফকে বেতন দেওয়া',
            ],
            SalaryBulkPaymentResource::class => [
                'keywords' => ['একসাথে বেতন', 'bulk salary', 'সবার বেতন', 'bulk payment'],
                'description' => 'সবার বেতন একসাথে পরিশোধ',
            ],

            TransactionCategoryResource::class => [
                'keywords' => ['আয় ব্যয়ের খাত', 'category', 'খাত', 'income category', 'expense category'],
                'description' => 'আয় ও ব্যয়ের খাত',
            ],
            FundTransactionResource::class => [
                'keywords' => ['আয়', 'ব্যয়', 'খরচ', 'income', 'expense', 'লেনদেন', 'transaction', 'ফান্ড', 'fund'],
                'description' => 'স্কুলের আয় ও খরচ লেখা',
            ],
            AccountTransferResource::class => [
                'keywords' => ['ট্রান্সফার', 'transfer', 'এক হিসাব থেকে অন্য হিসাবে', 'ব্যাংকে জমা', 'deposit'],
                'description' => 'এক হিসাব থেকে অন্য হিসাবে টাকা সরানো',
            ],
            AccountTransactionResource::class => [
                'keywords' => ['লেজার', 'ledger', 'খতিয়ান', 'হিসাবের খাতা', 'transaction'],
                'description' => 'সব হিসাবের প্রতিটা লেনদেন',
            ],
            AccountStatement::class => [
                'keywords' => ['স্টেটমেন্ট', 'statement', 'হিসাব বিবরণী', 'আয় ব্যয় রিপোর্ট', 'report', 'balance'],
                'description' => 'নির্দিষ্ট সময়ের আয়-ব্যয় ও ব্যালেন্সের বিবরণী',
            ],

            RoleResource::class => [
                'keywords' => ['রোল', 'অনুমতি', 'permission', 'role', 'access', 'পারমিশন', 'ক্ষমতা'],
                'description' => 'কোন রোল কী কী করতে পারবে',
            ],
            FeatureSearchMisses::class => [
                'keywords' => ['search miss', 'খোঁজা', 'পাওয়া যায়নি', 'not found', 'search log'],
                'description' => 'মেনু খোঁজায় যে লেখায় কিছু পাওয়া যায়নি',
            ],
            ActivityLogResource::class => [
                'keywords' => ['কার্যক্রম', 'লগ', 'log', 'activity', 'কে কী করেছে', 'history', 'audit'],
                'description' => 'কে কখন কী পরিবর্তন করেছে',
            ],

            GradeScaleSettings::class => [
                'keywords' => ['গ্রেড', 'grade', 'gpa', 'জিপিএ', 'grading', 'a+', 'গ্রেড স্কেল'],
                'description' => 'নম্বর অনুযায়ী গ্রেড ও গ্রেড পয়েন্ট',
            ],
            QuestionBankSettings::class => [
                'keywords' => ['প্রশ্ন ব্যাংক', 'question bank', 'অনলাইন পরীক্ষা', 'online exam', 'mcq'],
                'description' => 'Question Bank অ্যাপের সাথে সংযোগ',
            ],
            InstituteProfileSettings::class => [
                'keywords' => ['সেটিংস', 'settings', 'স্কুলের তথ্য', 'প্রতিষ্ঠানের তথ্য', 'প্রতিষ্ঠান', 'institute', 'স্কুলের নাম', 'ঠিকানা', 'address', 'eiin', 'institute code'],
                'description' => 'প্রতিষ্ঠানের নাম, কোড, ঠিকানা, EIIN ও প্রতিষ্ঠার সাল',
            ],
            BrandingSettings::class => [
                'keywords' => ['লোগো', 'logo', 'সিল', 'seal', 'স্বাক্ষর', 'signature', 'প্রধান শিক্ষক', 'principal', 'branding'],
                'description' => 'ডকুমেন্টে ছাপা লোগো, সিল, প্রধানের পদবি ও স্বাক্ষর',
            ],
            SessionWorkingDaysSettings::class => [
                'keywords' => ['সাপ্তাহিক ছুটি', 'weekend', 'working days', 'শিক্ষাবর্ষ', 'session', 'সেশন', 'কলেজ'],
                'description' => 'সাপ্তাহিক ছুটির দিন ও কলেজের সেশন শুরুর মাস',
            ],
            ResultSettings::class => [
                'keywords' => ['রেজাল্ট সেটিংস', 'result setting', 'মেধাক্রম', 'merit', 'পূর্ণমান', 'full marks', 'উপস্থিতির নম্বর', 'attendance marks', 'মার্জ', 'merge'],
                'description' => 'রেজাল্টের পূর্ণমান, মেধাক্রম, উপস্থিতির নম্বরের ধাপ ও মার্জ করা বিষয়ের নিয়ম',
            ],
            MarksheetSettings::class => [
                'keywords' => ['মার্কশিট সেটিংস', 'marksheet setting', 'জলছাপ', 'watermark', 'র‍্যাংক', 'rank', 'কলাম', 'column', 'portrait', 'landscape'],
                'description' => 'মার্কশিটের লোগো, জলছাপ, র‍্যাংক, QR, কলামের নাম ও পৃষ্ঠার দিক',
            ],
            PrintDocumentSettings::class => [
                'keywords' => ['প্রবেশপত্র', 'admit card', 'টেবুলেশন', 'tabulation', 'exam report', 'রশিদ', 'receipt', 'slip', 'qr', 'প্রিন্ট', 'print'],
                'description' => 'প্রবেশপত্র, টেবুলেশন শিট, পরীক্ষার রিপোর্ট ও ফি রশিদের লোগো, ফুটার ও QR কোড',
            ],
            CertificateSettingsPage::class => [
                'keywords' => ['প্রশংসাপত্র', 'প্রত্যয়নপত্র', 'সনদ', 'certificate', 'testimonial', 'certificate setting', 'সনদের লেখা'],
                'description' => 'প্রত্যয়নপত্র ও প্রশংসাপত্রের নাম, লেখা, শ্রেণি, জিপিএ ও বকেয়ার নিয়ম',
            ],
            MyIdCard::class => [
                'keywords' => ['আমার আইডি কার্ড', 'my id card', 'নিজের কার্ড'],
                'description' => 'নিজের আইডি কার্ড দেখা ও ডাউনলোড',
            ],
        ];
    }
}
