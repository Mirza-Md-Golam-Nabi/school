# ৭. Document Management ও QR যাচাই - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/07-document-management.md](../../user-guide/features/07-document-management.md)

## সূচিপত্র

- [৭.১ কোড ফাইল](#৭১-কোড-ফাইল)
- [৭.২ Database টেবিল](#৭২-database-টেবিল)
- [৭.৩ Permission](#৭৩-permission)
- [৭.৪ Admit card](#৭৪-admit-card)
- [৭.৫ Marksheet](#৭৫-marksheet)
- [৭.৬ Bundle (combined PDF)](#৭৬-bundle-combined-pdf)
- [৭.৭ ID card](#৭৭-id-card)
- [৭.৮ Seat plan ও attendance report](#৭৮-seat-plan-ও-attendance-report)
- [৭.৮ক Transfer Certificate (TC)](#৭৮ক-transfer-certificate-tc)
- [৭.৮খ Student certificate (প্রত্যয়নপত্র ও প্রশংসাপত্র)](#৭৮খ-student-certificate-প্রত্যয়নপত্র-ও-প্রশংসাপত্র)
- [৭.৯ QR ও public verification](#৭৯-qr-ও-public-verification)
- [৭.১০ PDF rendering (mPDF)](#৭১০-pdf-rendering-mpdf)
- [৭.১১ School settings key](#৭১১-school-settings-key)
- [৭.১২ টেস্ট](#৭১২-টেস্ট)
- [৭.১৩ জানা সমস্যা ও সতর্কতা](#৭১৩-জানা-সমস্যা-ও-সতর্কতা)

---

## ৭.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Admit card | `app/Filament/Resources/AdmitCards/` - `ListAdmitCards` (exam type অনুযায়ী সব class), `ManageClassAdmitCards` (class, Download All bundle), `Schemas/AdmitCardDesignRadio`, `AdmitCardLanguageRadios`, `AdmitCardInfolist`, `Tables/AdmitCardsTable` |
| Marksheet | `app/Filament/Resources/Marksheets/` - `ListMarksheets`, `ManageClassMarksheets` (download pattern), `MarksheetsTable`, `MarksheetInfolist` |
| Pages | `app/Filament/Pages/SeatPlan`, `StudentIdCards`, `TeacherIdCards`, `StaffIdCards`, `StudentAttendanceReport`, `MyIdCard` (staff-এর নিজের কার্ড, admin panel), `TeacherIdCardPhoto` / `StaffIdCardPhoto` (admin একজনের photo position ঠিক করে, navigation-এ নেই); `app/Filament/Teacher/Pages/MyIdCard` (teacher-এর নিজের কার্ড) |
| Concerns | `PicksIdCardDesign`, `SelectsIdCards`, `SelectsEmployeeIdCards`, `ConfiguresIdCardFields`, `ReissuesIdCardQr`, `ScansStudentIdCard`, `PreviewsIdCard` (card preview + photo position save / reset; শুধু `idCardProfile()` দিতে হয়, layout / role / PDF URL profile-এর ধরন থেকে আসে; `isOwnIdCard()` দিয়ে notification ও no-photo লেখা বদলায়; view `filament.pages.id-card-preview`), `EditsIdCardPhotoForProfile` (`PreviewsIdCard` + `RequiresPermission`; `#[Url(as: 'profile')] $profileId`, `idCardProfileModel()`, `idCardListPage()` breadcrumb, `getUrlForProfile()`) |
| Actions | `GenerateAdmitCardsForExamAction`, `GenerateAdmitCardsForExamTypeAction`, `BuildCombinedClassAdmitCardsPdfAction`, `GenerateMarksheetsForExamAction`, `GenerateMarksheetsForExamTypeAction`, `BuildCombinedClassMarksheetPdfAction`, `BuildStudentMarksDetail`, `BuildMarksheetVerificationAction`, `BuildClassSeatPlanPdfAction`, `BuildClassStudentIdCardsPdfAction`, `QueueStudentIdCardBundleAction`, `BuildStudentIdCardSubjectsAction`, `BuildTeacherIdCardsPdfAction`, `BuildStaffIdCardsPdfAction`, `BuildClassAttendanceReportPdfAction`, `BuildEmployeeAttendanceReportPdfAction`, `BuildTeacherAttendanceSheetPdfAction` |
| Jobs | `GenerateAdmitCardPdfJob`, `GenerateAdmitCardBundlePdfJob`, `GenerateMarksheetPdfJob`, `GenerateMarksheetBundlePdfJob`, `GenerateStudentIdCardBundlePdfJob`; শেষ হওয়ার notification `NotifyPdfGenerationFinishedAction` |
| Controllers | `AdmitCardPdfController`, `AdmitCardSamplePdfController`, `ClassAdmitCardsPdfController`, `MarksheetPdfController`, `StudentMarksheetDownloadController`, `ClassMarksheetsPdfController`, `ClassSeatPlanPdfController`, `ClassStudentIdCardsPdfController`, `SelectedStudentIdCardsPdfController`, `AllStudentIdCardsPdfController`, `TeacherIdCardsPdfController`, `StaffIdCardsPdfController`, `ClassAttendanceReportPdfController`, `EmployeeAttendanceReportPdfController`, `TeacherAttendanceSheetPdfController`, `Verify{AdmitCard,Marksheet,IdCard,FeeReceipt,Document}Controller` |
| Support | `PdfImage` (thumbnail cache), `QrCodeImage`, `IdCardLogo`, `IdCardPhotoRenderer`, `IdCardPhotoPosition`, `StudentIdCardLayout`, `TeacherIdCardLayout`, `StaffIdCardLayout`, `AdmitCardBranding`, `AdmitCardSample`, `DocumentLocale`, `BengaliNumber`, `ClassAccentColor` |
| Trait | `HasIdCardToken` |
| Views | `resources/views/documents/*` (`admit-card-compact`, `admit-card-compact-sheet`, `partials/admit-card-compact-card`, `admit-card-routine`, marksheet, id card…), `resources/views/verify-*.blade.php` |
| Enums | `AdmitCardDesign`, `MarksheetBundleType`, `MarksheetColumn`, `MarksheetLogoPosition`, `MarksheetOrientation`, `StudentIdCardField`, `TeacherIdCardField`, `StaffIdCardField`, `StudentIdCardTemplate`, `StudentIdCardValidity`, `CardAccentColor` |
| Command | `PrunePdfThumbnails` (রবিবার ০২:৩০) |
| Models | `AdmitCard`, `AdmitCardBundle`, `Marksheet`, `MarksheetBundle`, `StudentIdCardBundle` |

## ৭.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `admit_cards` | `student_id`, `exam_id`, `verification_token` (৩২, unique, অনুমানযোগ্য নয়), `file_path`, `is_generated`, `file_generated_at`, `queued_at`, `failed_at`, design / language |
| `admit_card_bundles` | class + exam-এর combined PDF; `is_generated`, `queued_at`, `failed_at`, `notify_user_id`, stale হলে পুনর্গঠন |
| `student_id_card_bundles` | একটাই row (`StudentIdCardBundle::current()`) - সব ক্লাসের student ID card-এর PDF; `file_path`, `card_count`, `is_generated`, `generation_token`, `requested_by_id`, `file_generated_at`, `failed_at` |
| `marksheets` | `student_id`, `exam_id`, `verification_code` (১৬, unique - QR ও হাতে টাইপ), `file_path`, `orientation` (char 1, nullable - `P` / `L`, যে দিকে PDF তৈরি; Regenerate এটাই রাখে), `is_generated`, `file_generated_at`, `queued_at`, `failed_at` |
| `marksheet_bundles` | class + exam + `MarksheetBundleType` (all / passed / failed) + language + `orientation` (char 1, default `P`), `queued_at`, `failed_at`, `notify_user_id` |
| profile tables | `id_card_token` (Student / Teacher / Staff) - reissue-এ নতুন |
| `transfer_certificates` | `student_id`, `tc_no` (`TC-{year}-0001`), `verification_code` (১০ অক্ষর - marksheet / receipt-এর ৮ অক্ষরের সাথে মেলে না), `issue_date`, `leaving_date`, `reason` + `reason_note`, `conduct`, দেওয়ার সময়ের snapshot (`class_id`, `section_id`, `group_id`, `roll_no`, `session_year`, `batch_session_year` - TC-তে `session_label` ছাপা হয়, `last_exam`, `last_gpa`, `dues_amount`), `status` (issued / cancelled), `previous_student_status`, `issued_by`, `cancelled_*` |
| `student_certificates` | `student_id`, `type` (`StudentCertificateType`), `certificate_no` (`SC-` / `TM-{year}-0001`), `verification_code` (১২ অক্ষর), `issue_date`, `purpose` (`CertificatePurpose`) + `purpose_note`, `is_current_student`, testimonial-এর `passing_year`, `exam_name`, `gpa`, `conduct`, `board_exam` (`BoardExam`), `board` (`EducationBoard`), `board_roll`, `board_registration_no`, snapshot (`class_id`, `section_id`, `group_id`, `roll_no`, `session_year`, `batch_session_year`, `student_name`, `father_name`), `content` (json: `bn` / `en` → `title`, `body` HTML - যা ছাপা হয়), `status`, `issued_by`, `cancelled_*` |
| `school_settings` | document settings ও ID card layout key |

## ৭.৩ Permission

`DocumentPermission`: admit cards ও marksheets-এর view / create / edit / delete - দুই resource `HasEntityPermissions` ব্যবহার করে। Transfer certificate: `view_transfer_certificates` (list + PDF route), `issue_transfer_certificates`, `cancel_transfer_certificates`। Student certificate: `view_student_certificates`, `issue_student_certificates`, `cancel_student_certificates` (admin role পায়), `class_teacher_issue_certificates` (কোনো role পায় না; class teacher-কে নিজের class-এ issue ও print করতে দেয়) - `ClassTeacherAccess::canIssueCertificatesTo()` / `canSeeCertificatesOf()`, PDF route gate `view-student-certificate-pdf`।

**ঠিক করা হয়েছে:** Document page-গুলো `App\Filament\Concerns\RequiresPermission` দিয়ে গেট করা - `SeatPlan` `view_admit_cards`, `StudentIdCards` `view_student_profiles`, `TeacherIdCards` `view_teacher_profiles`, `StaffIdCards` `view_staff_profiles`, `TeacherIdCardPhoto` `edit_teacher_profiles`, `StaffIdCardPhoto` `edit_staff_profiles`, `StudentAttendanceReport` `view_attendance` (একই permission যা তাদের PDF route চায়)।

**PDF route-এর অনুমতি (ঠিক করা হয়েছে):** `routes/web.php`-এ প্রতিটা PDF route `auth` + `can:` middleware-এর পেছনে - admit card ও seat plan `view_admit_cards`; একক marksheet gate `view-marksheet-pdf` (`view_marksheets`, অথবা exam-এর class-এর class teacher; result published হলে class-এ পড়ানো যেকোনো teacher), class marksheet download `view_marksheets`; student-এর নিজের marksheet `marksheets.student.download` শুধু `auth` - যাচাই controller-এ `StudentResultAccess` দিয়ে (৭.৫); class student list ও student ID card `view_student_profiles`; teacher list ও teacher ID card `view_teacher_profiles`; staff ID card `view_staff_profiles`; subject list `view_academic`; exam schedule gate `download-exam-documents` (`view_academic`, অথবা exam-এর class-এর class teacher); tabulation / result report gate `download-exam-results` (একই, আর result published হলে class-এ পড়ানো যেকোনো teacher); attendance report `view_attendance`; fee slip gate `view-fee-payment-slip` (`view_fee_payments`, অথবা student-এর নিজের slip - [04 ৪.১১](04-fee-and-finance.md#৪১১-receipt-slip-ও-verification))। ব্যতিক্রম `teacher-id-cards.teacher.view`: শিক্ষক নিজের কার্ড সবসময় পান, অন্যের কার্ডে admin panel + `view_teacher_profiles` লাগে (`PdfRouteAuthorizationTest`)। বাকি: teacher-এর `view_fee_payments` থাকলে যেকোনো batch-এর fee slip খুলতে পারে (নিজের class-এ সীমাবদ্ধ নয়)।

## ৭.৪ Admit card

- `ManageClassAdmitCards` → Generate: exam (class-এর), page size A4 / A5, design, routine language, student info language
- Design (`AdmitCardDesign`, `AdmitCardDesignRadio` - ডিফল্ট **Compact**):
  - `Compact` → `documents.admit-card-compact` (`partials/admit-card-compact-card`) - A4-এর সমান চওড়া, রুটিন ছাড়া, এক পেজে ৩টা (কার্ড ৮৭mm উঁচু)। ডানে QR ও ছবি; বামে নাম, Class, Roll, Group; ডানে Section, Student ID, Session (student-এর নিজের `session_label` - ব্যাচ সেশন), Registration No (খালি হলেও লাইন থাকে), Mobile No (অভিভাবকের ফোন)। বাকি খালি field বাদ।
  - আগের `Simple` design (`documents.admit-card`, `admit-card-sheet`) মুছে ফেলা হয়েছে। Migration `2026_12_06_210117_move_simple_admit_cards_to_compact`: `design = 'simple'` row → `compact` + `is_generated = false` + প্রতিটার `GenerateAdmitCardPdfJob` dispatch; সেই exam-এর `admit_card_bundles.is_generated = false`; `admit_cards.design` default `compact` (`MoveSimpleAdmitCardsToCompactMigrationTest`)। Action / render-এর default design `Compact`
  - `WithRoutine` → `documents.admit-card-routine`
- কার্ডের লেবেল (Photo, Institute Seal ইত্যাদি) student info language অনুযায়ী অনুবাদ হয় (`lang/bn.json`)
- `WithRoutine` + `exam_schedules` খালি → সতর্কবার্তা
- `ListAdmitCards` → exam type বাছাই, যেসব class-এ সেই type-এর **published** exam আছে
- `GenerateAdmitCardPdfJob` per student (queue); design, `page_size`, `routine_language` বা `student_info_language` বদলালে (বা আগের job ব্যর্থ হয়ে থাকলে) একই row update করে আবার তৈরি (`updated` count, notification-এ "Regenerated"); সব মিললে `skipped`
- Force: modal-এর `force` Checkbox → `GenerateAdmitCardsForExamAction::handle(..., force: true)` / `GenerateAdmitCardsForExamTypeAction::handle(..., force: true)` - existing card মিললেও regenerate; activity log property `force`। প্রতি student একটাই card (unique `student_id` + `exam_id`, অন্য exam-এর card মুছে ফেলা হয়)
- `AdmitCardsTable`-এর **Generated** (`is_generated`) কলাম `PdfGeneratedColumn::make()` ([৭.৬ক](#৭৬ক-তৈরির-অবস্থা-ও-polling))
- Sample PDF: `/admit-cards/sample/{design}`
- Table (`AdmitCardsTable`): search - `student.roll_no` ও `student.user.name`; Exam filter-এর option `AdmitCardsTable::examFilterOptions(?classId)` - যে exam-এর admit card আছে (`ManageClassAdmitCards::table()` class দিয়ে scope করে, অন্য class-এর exam হলে label-এ class নাম), label `"{examType} - {session_label}"` (`ManageClassAdmitCardsTableTest`)

## ৭.৫ Marksheet

- শুধু active student, যার ওই exam-এ `student_merit_rankings` আছে
- Generate-এর সাথে all / passed / failed তিনটা bundle
- Download pattern: bundle type অথবা `PATTERN_FAILED_BY_SUBJECT_COUNT` (from / to) - শেষেরটা `CalculateExamRankings::summarizeStudents()`-এর `failed_subject_count` দিয়ে filter
- ✓ চিহ্ন = bundle ready; নইলে on-demand build
- **দুই জায়গা, এক কোড:** Generate / Download action ও তাদের helper trait `App\Filament\Resources\Marksheets\Concerns\ManagesClassMarksheets`-এ (`generateMarksheetsAction()`, `downloadMarksheetsAction()`, `PATTERN_FAILED_BY_SUBJECT_COUNT`; abstract `marksheetClassId()`, ঐচ্ছিক `fixedMarksheetExam()`)। `ManageClassMarksheets` (exam Select) ও exam-এর **Marksheets** ট্যাব `App\Filament\Resources\Exams\RelationManagers\MarksheetsRelationManager` (relationship `Exam::marksheets()`; `fixedMarksheetExam()` = owner exam, তাই modal-এ exam-এর বদলে `Hidden` field) দুটোই এটা ব্যবহার করে। ট্যাবের table `MarksheetsTable::configure($table, showsExam: false)` (Exam কলাম ও filter বাদ) + Section filter (`student.current_section_id`); infolist `MarksheetInfolist`। দুই `ExamResource`-এ (admin ও teacher) registered; `SharedAsExamResult` - teacher panel-এ class teacher, আর result published হলে class-এ পড়ানো অন্য teacher-ও (তাদের Generate / Regenerate লুকানো); admin panel-এ বাড়তি `view_marksheets` লাগে। টেস্ট: `ExamMarksheetsTabTest`
- Table (`MarksheetsTable`): **Generated** (`is_generated`) কলাম `PdfGeneratedColumn::make()`; search - `student.user.name` ও `student.roll_no`; Exam filter-এর option `MarksheetsTable::examFilterOptions(?classId)` - যে exam-এর marksheet আছে (`ManageClassMarksheets::table()` class দিয়ে scope করে, অন্য class-এর exam হলে label-এ class নাম), label `"{examType} - {session_label}"` (`ManageClassMarksheetsTableTest`)
- Layout (`BuildStudentMarksDetail` + marksheet view): লোগো বামে, student photo (না থাকলে gender placeholder), merged subject rowspan, Practical column শুধু কোনো subject-এ practical marks থাকলে, attendance summary (exam totals থাকলে সেটি), signatory (class teacher signature, principal signature, seal - `DocumentSignatoryTest`), optional watermark
- Per-exam subject name override সব document-এ
- **Column names / hidden columns / orientation** - `App\Support\MarksheetLayout` (`label()`, `isVisible()`, `showsOutOf()`, `showsFractions()`, `columns()`, `markPartLabel()`, `orientation()`): class-এর `classes.marksheet_settings` (JSON `{columns: {key: {label, label_bn, visibility: show|hide|null, out_of: show|hide|null, fractions: show|hide|null}}, orientation: P|L|null}`) → school setting `marksheet_columns` (JSON `{key: {label, label_bn, hidden, out_of, fractions}}`) / `marksheet_orientation` → built-in নাম (`__()`)। bn locale-এ প্রতিটা layer-এ `label_bn`, না থাকলে `label`। কলামগুলো `App\Enums\MarksheetColumn` (`full_marks`, `written`, `mcq`, `practical`, `exam_total`, `converted`, `part_obtained`, `part_converted`, `marks`, `merged_total`, `best`, `grade`, `grade_point`); Subject কলাম সবসময়। Form: `MarksheetLayout::formComponents(forClass)` - Institute Settings → Marksheet Settings (`MarksheetSettings` page)-এর **Marksheet Columns & Page** ও `ClassesForm`-এর **Marksheet** section দুটোই এটা ব্যবহার করে। `out_of` শুধু `MarksheetColumn::hasOutOf()` কলামে (`exam_total`, `converted`, `part_obtained`, `part_converted`), ডিফল্ট false। `fractions` শুধু `MarksheetColumn::hasFractions()` কলামে (`converted`, `part_converted`), ডিফল্ট true; false হলে view-এ `round()` করা নম্বর ছাপা হয় - `result_breakdown` / `final_marks` বদলায় না, "/৫০" অংশও আসল থাকে। `converted` = এই exam-এর নিজের অংশ, `part_converted` = অন্য অংশ; আগে একটাই key ছিল, তাই migration `copy_marksheet_converted_column_settings_to_part_converted` পুরনো `converted` সেটিং (school ও class) `part_converted`-এ কপি করে।
- **Title ও rank** - title `{Marksheet}<br>{examType} {session_label}` (দুই লাইন); `.title` width = `Marksheet::titleWidth()` (school setting `Marksheet::TITLE_WIDTH_SETTING` = `marksheet_title_width`, `MIN_TITLE_WIDTH` ৪০ - `MAX_TITLE_WIDTH` ১২০, ডিফল্ট `DEFAULT_TITLE_WIDTH` ৬৪; `titleWidth(MarksheetOrientation::Portrait)` সর্বোচ্চ `MAX_PORTRAIT_TITLE_WIDTH` ৭৫, যাতে গ্রেড টেবিলে না লাগে)। উপরের অংশ float দিয়ে: `.grade-col` (ডানে, portrait ৫০mm / landscape ৫৫mm, grade-scale ৮px) আগে, তারপর `.student-col` (বাকি প্রস্থ) - তার ভেতরে `.photo-col` (৩০ / ২৬mm) ও `.title-col` (width = title width, `margin-left` = পাতার মাঝখান − width/২ − photo column, তাই বক্স পাতার মাঝখানে), clear, তারপর `table.info`। উচ্চতা = দুই পাশের যেটা লম্বা। Table cell নয় কারণ mPDF শুধু block-এ rounded corner আঁকে। `Marksheet::showsRank()` (`SHOW_RANK_SETTING` = `marksheet_show_rank`, ডিফল্ট `1`) false হলে view-এর `$rankText` Class Rank / Section Rank-এর ঘর খালি রাখে (label থাকে), আর `verify-marksheet` view `শ্রেণিতে মেধাক্রম` / `শাখায় মেধাক্রম` লাইন বাদ দেয়। ফেল করা শিক্ষার্থী: `Marksheet::hidesFailedStudentsRank()` (`HIDE_FAILED_RANK_SETTING` = `marksheet_hide_failed_rank`, ডিফল্ট `0`) true হলে শুধু যাদের summary-তে `is_overall_fail` (`BuildStudentMarksDetail` বসায় - ranking-এর `gpa <= 0`, কারণ overall fail / পুরো অনুপস্থিতিতে GPA সবসময় ০) তাদের ঘর খালি ও verify পেজে মেধাক্রম বাদ। দুই view-ই `Marksheet::showsRankFor($summary)` দিয়ে দুটো setting একসাথে দেখে। Tabulation, exam report ও panel-এর মেধাক্রমে এর প্রভাব নেই। Summary-র top-rank label `Highest Marks` / `Highest GPA` (bn: সর্বোচ্চ নম্বর / সর্বোচ্চ জিপিএ)। Class override নেই। টেস্ট: `MarksheetHeaderAndPhotoTest`, `VerifyMarksheetTest`, `SchoolSettingsTest`
- **Student নিজে download** - route `marksheets.student.download` (`GET /my-marksheets/{exam}/download`, `auth` + `throttle:30,1`, permission নয়) → `StudentMarksheetDownloadController`: URL-এ শুধু exam, marksheet খোঁজা হয় লগইন করা user-এর `studentProfile` দিয়ে, তাই অন্যের marksheet পৌঁছানো যায় না। `App\Support\StudentResultAccess::downloadableMarksheet(?StudentProfile, Exam)` null না দিলে 404 - শর্ত: `Marksheet::studentsCanDownload()` (`STUDENT_DOWNLOAD_SETTING` = `marksheet_student_download`, ডিফল্ট `1`), `is_published`, `isCurrentClassExam()` (exam-এর `class_id` + `session_year` = student-এর বর্তমান), `is_generated = true` ও `local` disk-এ file আছে (outdated marksheet দেওয়া হয় না, on-demand generate নেই)। Response `Storage::download()` (attachment), নাম `ExamPdfFileName::forStudent()`। Activity log `marksheet_download` (event `downloaded`, subject marksheet, causer student user)। Student panel: `ExamResultResource::downloadMarksheetAction()` - তালিকার record action ও `ViewExamResult`-এর header action; `ViewExamResult`-এ বাড়তি disabled `marksheetNotReady` (setting চালু + বর্তমান class-এর exam কিন্তু file নেই)। Fee বকেয়া download আটকায় না। টেস্ট: `StudentMarksheetDownloadTest`
- **Result publish date** - Academic Transcript (`.summary`) table-এর ঠিক নিচে বামে `$exam->resultPublishedLabel()` (`.result-published`), footer-এ নয়। উৎস ও setting: [01 - ১.৭ক](01-academic-structure.md#১৭ক-scheduled-result-publish)। টেস্ট: `MarksheetHeaderAndPhotoTest`
- **Logo position** - school setting `marksheet_logo_position` (`MarksheetLogoPosition`: `top` ডিফল্ট / `left`), `MarksheetLayout::logoPosition()`; `left` হলে লোগো header-এর বাম `header-side` cell-এ। Class override নেই।
- **Result-rule result** - `BuildStudentMarksDetail::components()` প্রতিটা held অংশ দেয়: `is_own` (এই exam-এর type-এর exam অংশ), `marks` (রূপান্তরিত), `out_of` (`effective_weight / 100 × final_full_marks`), `raw_marks` / `raw_total` (একটা exam-এর marks / total, অথবা attendance-এর present / working days, হাতে লেখা attendance-এ শুধু marks), `raw_percent` (একাধিক exam-এর গড় শতাংশ), `at_rule_rate` (subject-এর কোনো অংশ `held = false` হয়ে তার weight বাকিদের মধ্যে গেলে false - তখন marksheet-এর Converted ঘরে "-")। `is_own` অংশ সবসময় আসে; বাকিগুলো শুধু `show_on_marksheet` চালু থাকলে। View: দুই সারির header - exam-এর নাম (CQ / MCQ / Practical / Exam Total / Converted) ও প্রতিটা অংশের নাম (Obtained / Converted); ঘরে "60", কলামের `out_of` চালু থাকলে "60/75"। ১০-এর বেশি মার্কস কলামে dense mode (ছোট font, `nowrap`)।
- **Orientation** - `MarksheetOrientation` enum (`P` / `L`)। `GenerateMarksheetsForExamAction::handle(..., ?orientation)` (null = class setting) → `GenerateMarksheetPdfJob(id, lang, ?orientation)` (null = marksheet-এর আগের `orientation`, তারপর setting) ও bundle-এর `orientation`; `GenerateMarksheetsForExamTypeAction` (null = প্রতিটা class-এর setting); `BuildCombinedClassMarksheetPdfAction::handle()/buildBundle()`-এ `?orientation`। `ManageClassMarksheets`-এর Generate ও Download modal-এ `orientation` Radio (Download-এ ডিফল্ট শেষ generate-এর দিক; `MarksheetBundle::isReadyFor(lang, ?orientation)`)। View-এ `$orientation` থেকে page border, title, margin ও landscape-এ ৪-জোড়া summary।

## ৭.৬ Bundle (combined PDF)

`AdmitCardBundle` / `MarksheetBundle` - `is_generated` এবং stale চেক (সদস্য কার্ড বদলালে)। Status text: তৈরি হয়নি / তৈরি হচ্ছে / পুরনো। Download-এ ready থাকলে সাথে সাথে, না হলে sync build (সময় লাগে)। Admit card bundle (`BuildCombinedClassAdmitCardsPdfAction`): A4; প্রতিটা design নিজের পেজ থেকে শুরু - Compact ৩টা করে, তারপর রুটিনসহ ২টা করে।

**ডাউনলোডের নাম:** `App\Support\ExamPdfFileName` - `forClass(document, class, exam, suffix)` (`marksheets-` / `admit-cards-`), `forStudent(Marksheet|AdmitCard)`, `attachmentHeader()` (বাংলা নামে ASCII fallback)। Promotion হয়ে গেলে roll / section `student_class_history` থেকে; সেখানেও না থাকলে বাদ। Disk-এর `file_path` আগের মতো ID দিয়েই।

## ৭.৬ক তৈরির অবস্থা ও polling

- `App\Traits\TracksPdfGeneration` (`Marksheet`, `AdmitCard`, `MarksheetBundle`, `AdmitCardBundle`): `queuedAttributes()` (dispatch-এর সময়), `generatedAttributes()` (job শেষে), scope `generating()` / `generationFailed()`, `isGenerating()`, `hasGenerationFailed()`, `markGenerationFailed()`। `is_generated = false` একা যথেষ্ট নয় - `MarkExamDocumentsOutdatedAction` job ছাড়াই false করে; তখন `queued_at` ও `failed_at` null, তাই "তৈরি হচ্ছে" ধরা হয় না। `queued_at` `GENERATION_STALE_HOURS` (৬)-এর পুরনো হলে failed (job হারিয়ে গেলে polling যেন না চলতে থাকে)
- `App\Support\PdfGenerationProgress::for($documents, $bundles)->toView($documentName)` → `filament.shared.pdf-generation-progress`; `wire:poll.5s` শুধু কিছু তৈরি হতে থাকলে। `ManageClassMarksheets`, `ManageClassAdmitCards` ও `MarksheetsRelationManager`-এ table `description()`, `ListMarksheets` / `ListAdmitCards`-এ view data `generationProgress`। Table `poll()` নয়, কারণ ফিল্টারে তালিকা ফাঁকা হলে Filament সেটা render করে না। Description `<p>`-এর ভেতরে, তাই view-এ শুধু `<span>`
- ৪টা PDF job-এর `failed()` → `failed_at` (bundle-এ শুধু চলতি `generation_token` হলে)
- `NotifyPdfGenerationFinishedAction` - প্রতিটা job শেষে / ব্যর্থ হলে; `notify_user_id`-এর user-এর চাওয়া আর কিছু বাকি না থাকলে একটা database notification, তারপর `notify_user_id = null` (atomic update, একাধিক worker-এও একবার)। লিংক admin panel-এর class পেজ / তালিকা, না হলে teacher panel-এর exam

## ৭.৭ ID card

- Design: `StudentIdCardTemplate` - Royal, Emerald, Sunset, Ocean, Midnight; logo recolour (`#RRGGBB` regex); `PicksIdCardDesign` - preview draft, Submit-এ save; submit না করলে class card দেখায় না। Student, teacher ও staff তিন কার্ডেরই ব্যাকগ্রাউন্ড এক জায়গায় - `documents/student-id-card/{design}/{front,back}-background.blade.php`; এতে কোনো বর্ডার বা কাটার দাগ নেই, কারণ সামনে-পেছনের জোড়ায় সেটা দাগ হয়ে দেখা যায়
- Fields: `ConfiguresIdCardFields` - front / back CheckboxList + order Repeater; `*IdCardLayout::MAX_FIELDS_PER_SIDE`; validity (`issue_date` / `session_end`), issue date, QR toggle
- সবসময় থাকে: photo, নাম, স্কুল তথ্য, ID, স্বাক্ষর; খালি field বাদ
- Student কার্ডের `Subjects` field (`StudentIdCardField::Subjects`, পেছনের দিকের default তালিকায়) - `BuildStudentIdCardSubjectsAction`: group-এর compulsory subject, তারপর student-এর main optional, শেষে 4th subject `(+)` চিহ্নসহ, কমা দিয়ে এক লাইনে; paper-এর বদলে মূল subject একবার। Group না থাকলে field ছাপা হয় না।
- Photo position: `teacher_profiles.id_card_photo_position` ও `staff_profiles.id_card_photo_position` (`IdCardPhotoPosition`, `idCardPhotoPosition()`) - নিজের **My ID Card** পেজ থেকে, অথবা admin `TeacherIdCardPhoto` / `StaffIdCardPhoto` (`?profile={id}`, list পেজের row-এ icon button, ছবি থাকলে ও `canAccess()` হলে) থেকে সেভ হয়; শেষ save-টাই থাকে, কোনো lock নেই। `Build{Teacher,Staff}IdCardsPdfAction` portrait কাটতে ব্যবহার করে। Profile ছবি বদলালে (teacher / admin `EditProfile`) `null` হয়ে যায়। Activity log-এ বাদ (`logExcept`)।
- নিজের কার্ডের PDF: `teacher-id-cards.teacher.view` ও `staff-id-cards.staff.view` route-এ শুধু `auth` middleware - নিজের কার্ড হলে সরাসরি, অন্যের হলে admin panel access + `view_teacher_profiles` / `view_staff_profiles` লাগে (controller-এর `show()`)।
- **সব ক্লাসের student PDF (background):** `StudentIdCards` header action **Generate All (PDF)** (`generateAllClasses`; design submit ও `allClassesCardCount() > 0` হলে দেখায়) → `QueueStudentIdCardBundleAction` (নতুন `generation_token`, `failed_at = null`) → `GenerateStudentIdCardBundlePdfJob` (timeout 1800, tries 1) → `BuildClassStudentIdCardsPdfAction::buildAllClasses()` (active class `order` ক্রমে, প্রতিটা class নতুন পেজে; class card-এর মতো active student roll ক্রমে) → local disk `documents/id_cards/students/all-classes.pdf`, requester-কে database notification (Download লিংকসহ)। পুরনো token-এর job ফলাফল ফেলে দেয়; `failed()` → `failed_at` + notification। **Download All** (`downloadAllClasses`) শুধু `isReady()` হলে; route `student-id-cards.all.download` (`can:view_student_profiles`, তৈরি না থাকলে 404)। পেজে status box - তৈরি হচ্ছে (`wire:poll.5s`), ব্যর্থ, তৈরি আছে (card count / সময়), active student সংখ্যা বদলালে warning। Teacher / staff-এর সব কার্ড আগের মতোই সরাসরি `*-id-cards.download`।
- **বেছে নেওয়া কয়েকজনের PDF:** `SelectsIdCards` (`selectedIds`, `clearIdCardSelection()`, `replaceIdCardSelection()`, link data) তিন পেজেই; bar `partials/id-card-selection-bar`। Student: ক্লাস-প্রতি `selectStudents` action (argument `class`, searchable CheckboxList), অন্য ক্লাসের বাছাই থাকে → route `student-id-cards.selected.{view,download}` → `BuildClassStudentIdCardsPdfAction::handleSelected()` (class `order`, তারপর roll; ক্লাস বদলালে নতুন পেজ নয়)। Teacher / staff: `SelectsEmployeeIdCards` (`employees()`, `employeeSearch`, `selectShownEmployees()`) ও `partials/employee-id-card-list`; আগের `*-id-cards.{view,download}` route-এই `ids[]` → `handle(selectedIds: …)`। `PrintIdCardsRequest`: admin panel access, `ids` থাকলে খালি / ভুল হলে validation error (কখনো সবার কার্ড দেয় না), সর্বোচ্চ `MAX_CARDS` (২০০)। শুধু active profile ছাপা হয়, কেউ না থাকলে 404।
- Teacher ও staff-এর card PDF-এর মূল কোড এক জায়গায় - trait `App\Support\Concerns\BuildsEmployeeIdCards`; controller-এর response ও নিজের কার্ডের যাচাই `Controllers\Concerns\RespondsWithIdCardPdf`।
- Reissue: `ReissuesIdCardQr` → নতুন `id_card_token`, পুরনো QR invalid
- Fee counter: কার্ডের QR (verify URL) USB scanner বা ক্যামেরায় পড়ে student বাছাই (`FindStudentByScannedCardAction`)
- **QR থেকে লগইন:** `HasIdCardToken::idCardLoginUrl()` - verify পেজে "লগইন করুন" বাটন, যা holder-এর প্যানেলের login URL-এ `?card={id_card_token}` যোগ করে (login ID নয়, token যায় - তাই reissue করলে পুরনো লিংকও বাতিল)। Login page `loginIdentifierForIdCardToken()` দিয়ে Student ID (student) বা ইমেইল (teacher / staff) বসিয়ে দেয়। প্রতিটা profile `idCardLoginPanelId()` / `idCardLoginIdentifier()` দেয়: Student → `student`, Teacher → `teacher`, Staff → `admin` শুধু যদি Staff ID Cards-এর **Show Login Button on QR Scan** চালু থাকে (`StaffIdCardLayout::showsLoginButton()`, key `staff_id_card_show_login_button`, ডিফল্ট বন্ধ)। কার্ড বাতিল / trashed / account inactive হলে বাটন নেই। বাটন থাকলে কার্ডের QR caption "Scan to verify this card and log in"।

## ৭.৮ Seat plan ও attendance report

- Seat plan: class card, language toggle, `seat-plan.class.download?language=`
- Attendance report: (ক) class(es) + month + year → `attendance-report.class.download` (form ও action `DownloadsClassAttendanceReports` trait-এ, class teacher-এর `Teacher\Pages\AttendanceReport`-ও এটাই ব্যবহার করে; gate: [Attendance ২.৫](02-attendance.md)); (খ) teachers & staff নির্বাচিত + month + year → `attendance-report.employees.download` (`DownloadEmployeeAttendanceReportRequest`); (গ) সব শিক্ষক sheet → `attendance-report.teachers.download`

## ৭.৮ক Transfer Certificate (TC)

- দেওয়া হয় Student **View** পেজের **Issue TC** থেকে (`HasTransferCertificateActions`) - শুধু Active শিক্ষার্থী, বৈধ TC না থাকলে, `issue_transfer_certificates` থাকলে
- `IssueTransferCertificateAction`: একজনের একটাই বৈধ TC; "অন্যান্য" কারণে `reason_note` বাধ্যতামূলক; class / roll / শেষ প্রকাশিত পরীক্ষার GPA (`StudentMeritRanking` + `exam.is_published`) / বকেয়া (`BuildStudentFeeSummaryAction`) snapshot; বকেয়া **আটকায় না** - শূন্য হলেই PDF-এ "সকল পাওনা পরিশোধিত" ছাপে; student `status = Transferred`, `user.is_active = false` (লগইন বন্ধ)
- `CancelTransferCertificateAction`: কারণ বাধ্যতামূলক; `status = cancelled`; student এখনো Transferred থাকলে `previous_student_status`-এ ফেরে ও লগইন চালু হয়; এরপর নতুন TC দেওয়া যায়
- PDF: `BuildTransferCertificatePdfAction::handle($certificate, 'bn'|'en')` → `documents.transfer-certificate` (A4, বাংলা বা English - action locale বদলে render করে, শেষে আগের locale ফেরায়; স্কুল / class / group-এর নাম locale অনুযায়ী, English-এ শিক্ষার্থীর নাম `user.name`, বাংলায় `name_bn`; পিতা-মাতার নাম `StudentProfile::fatherNameIn()` / `motherNameIn()` - `CertificateText`-ও একই; কারণ / আচরণের ইংরেজি লেবেল `getEnglishLabel()`; QR, পুরো পেজ জুড়ে বর্ডার (absolute `.page-border`, marksheet-এর মতো); QR, সিল ও প্রধান শিক্ষকের স্বাক্ষর `htmlpagefooter` (`tcFooter`)-এ পেজের নিচে - ছবির মাপ marksheet-এর সমান; সিল ও স্বাক্ষর `school_settings` থেকে; সিলের লেবেল "প্রতিষ্ঠানের সীল" / "Institute Seal", স্বাক্ষরের লেবেল `SchoolSetting::headSignatoryTitle()` থেকে (বাংলায় "{পদবি}-এর স্বাক্ষর", English-এ "Signature of the {title}"); বাতিল হলে "বাতিলকৃত" ছাপ); route `transfer-certificates.download` (`can:view_transfer_certificates`, `?lang=en` হলে English, না হলে বাংলা; `?download=1` হলে `attachment`, না হলে `inline`); UI-তে একটাই **TC** মেনু - `TransferCertificatesTable::pdfActionGroup()` (View / Download × বাংলা / English), প্রোফাইল পেজ ও তালিকা দুই জায়গায়
- Admin: Document Management → **Transfer Certificates** (`TransferCertificateResource`, শুধু list) - Download, Cancel; create / delete নেই
- Activity log `transfer_certificate` (`TransferCertificateTest`)

## ৭.৮খ Student certificate (প্রত্যয়নপত্র ও প্রশংসাপত্র)

TC থেকে আলাদা, কারণ student-এর status / login বদলায় না। দুটোর মিল অংশ শেয়ার করা:

- `App\Traits\IsVerifiableCertificate` (model) - নম্বর (`numberColumn()`, `numberPrefix()`), `verification_code` (model-এর `VERIFICATION_CODE_LENGTH`, টেবিলভেদে আলাদা দৈর্ঘ্য), `cancel()`, `issued()` scope, `session_label`, relation
- `CertificateActions` (`app/Filament/Resources/StudentCertificates/Actions/`) - `pdfGroup()`, `cancel()`, `issuedNotification()`, `duesWarning()`; `BuildsCertificatePdfs` (ভাষা ও mPDF); controller concern `RespondsWithCertificatePdf`, `ShowsCertificateVerification`; view `documents/partials/certificate-{header,footer,styles}`, `verify-certificate`

ধাপ:

- `IssueStudentCertificateAction::handle($student, $data, $issuedBy)` - প্রত্যয়নপত্র
- `IssueTestimonialAction::handle($student, $data, $issuedBy)` - প্রশংসাপত্র; `ResolveTestimonialClassesAction::forStudent()` দেয় `CertificateSettings::testimonialClassIds()`-এর কোন class-গুলো (history-তে Promoted / Graduated = পাস; বর্তমান class = প্রকাশিত Main exam-এ `StudentMeritRanking::isPassed()`, ফল না থাকলে `passed = null`), সাথে তখনকার section / roll / session / GPA; এক class-এ একটাই বৈধ; `board` দিলে বোর্ডের ফল ছাপে ও fail আটকায় না
- পুরো ক্লাস: `ResolveTestimonialClassesAction::forClass($class, $sessionYear)` (history + এখনো class-এ থাকা student, রোলের ক্রমে, `student` ও `certificate` সহ) → `IssueClassTestimonialsAction` (প্রতিজনের জন্য `IssueTestimonialAction::issueFor()`; `ValidationException` হলে বাদ ও কারণ) → page `ClassTestimonials` (`/admin/certificates/class-testimonials`; view ও issue দুই permission লাগে; board class-এ bulk বন্ধ); সব এক PDF-এ: route `class-testimonials.download` (`can:view_student_certificates`), `BuildStudentCertificatePdfAction::handleMany()`
- স্কুলের পছন্দ: `App\Support\CertificateSettings` (paper name, orientation, wording, testimonial class, GPA, বকেয়ায় আটকানো), পেজ `CertificateSettingsPage`; default থাকে enum-এর `defaultTitle()` / `defaultOrientation()` / `defaultText()`-এ (key: ১৩.৩)
- দুটোই শেষে `CreateStudentCertificateAction` ডাকে (`blocksOnDues()` হলে এখানেই বকেয়া আটকায়) - snapshot নেয় ও `CertificateText::contentFor()` দিয়ে দুই ভাষার লেখা `content`-এ রাখে, তাই reprint বদলায় না
- লেখা: `CertificateWording` enum (`StudentshipCurrent`, `StudentshipFormer`, `Testimonial`, `TestimonialBoard`)। `CertificateText::fill()` `{শব্দ}` (বাংলা বা ইংরেজি, `CertificateText::WORDS`) বসায় ও escape করে; `[ … ]` অংশের কোনো শব্দ খালি হলে অংশটা বাদ (nested চলে); অজানা শব্দ যেমন লেখা তেমনই থাকে
- UI: `HasStudentCertificateActions` (**Issue Certificate**, **Certificates**) - admin ও teacher-এর `ViewStudentProfile`; testimonial-এর ঘর `Schemas/TestimonialForm`; action-এর `ValidationException` notification হিসেবে দেখায়; তালিকা `StudentCertificateResource` (`/admin/certificates`, create / delete নেই)
- PDF: `BuildStudentCertificatePdfAction` (ডিফল্ট: প্রত্যয়নপত্র portrait, প্রশংসাপত্র landscape), route `student-certificates.download` (`?lang=en`, `?download=1`); activity log `student_certificate` (`StudentCertificateTest`, `TestimonialTest`, `ClassTestimonialsTest`)

## ৭.৯ QR ও public verification

| Route | Lookup | দেখায় |
|---|---|---|
| `/verify/admit-card/{token}` | `admit_cards.verification_token` | student তথ্য, exam, সময়; "বৈধ প্রবেশপত্র" / student inactive / exam শেষ |
| `/verify/marksheet/{code}` | `marksheets.verification_code` | student তথ্য + বর্তমান DB-র result (`BuildMarksheetVerificationAction`); "ফল প্রকাশের তারিখ" সারি (`Exam::resultPublishedDate()`, bn) |
| `/verify/id-card/{token}` | profile `id_card_token` | role, নাম, ID; active হলে class/roll ইত্যাদি ও "লগইন করুন" বাটন (৭.৭); inactive / trashed নোট |
| `/verify/receipt/{code}`, `/r/{code}` | fee payment receipt | payment তথ্য; Total Due, Total Paid, Current Due (`FeePayment::slipTotals()`, পুরনো slip-এ due নেই) |
| `/verify/tc/{code}` | `transfer_certificates.verification_code` | বৈধ / বাতিল, TC নং, নাম, পিতার নাম, ID, শেষ class, roll, session, তারিখ - বকেয়া বা যোগাযোগ নয় |
| `/verify/certificate/{code}` | `student_certificates.verification_code` | বৈধ / বাতিল, নং, নাম, পিতার নাম, ID, class, roll, session, তারিখ; testimonial-এ পরীক্ষা, বোর্ড, সাল, GPA |
| `/verify?code=` | marksheet, receipt, TC বা certificate code | ফর্ম; না পেলে notFound |

সব পেজ `verify-layout` extend করে; layout-এর একদম নিচে (`afterCard` section-এর পরে) `route('home')`-এ "হোম পেজে যান" বাটন (`.home-link` - gradient pill, চকচকে shine ও hover animation, `prefers-reduced-motion`-এ animation বন্ধ) - তাই পাওয়া না গেলে (404) পেজেও থাকে। View `$loginUrl` সেট করলে দুই কলাম (`.actions--two`): বামে হোম, ডানে "লগইন করুন" (`.home-link--login`), `$isLoginIdPrefilled` হলে নিচে "শুধু পাসওয়ার্ড দিন" নোট। Admit card, marksheet, receipt, TC → `StudentProfile::studentLoginUrl()` = student login URL + `?student_id=` (student `Login::mount()` শুধু অঙ্ক হলে বসায়, DB-তে খোঁজে না; `id_card_token` ইচ্ছা করেই দেওয়া হয় না - তা দিয়ে নকল কার্ড বানানো যেত), 404 পেজে ID ছাড়া `getLoginUrl()`; ID card → `idCardLoginUrl()` (৭.৭; null হলে বাটন নেই); `/verify` ও অজানা ID card → শুধু হোম (`VerifyPagesHomeButtonTest`, `IdCardQrTest`, `VerifyAdmitCardTest`)।

তথ্যের টেবিলে (`.details`) লেবেল বাংলা, মান ইংরেজি: `name` (`display_name` নয়), ইংরেজি অঙ্ক ও তারিখ, locale যাই হোক। মার্কশিটের নম্বর ও রসিদের টাকার টেবিলে `BengaliNumber`।

সব `throttle:30,1`, token regex `[A-Za-z0-9]{1,32}`, code `[A-Za-z0-9-]{1,20}`।

## ৭.১০ PDF rendering (mPDF)

- mPDF: table cell-এ `border-radius` কাজ করে না, `rowspan` height ছড়িয়ে দেয় → floated div; hardcoded height নয়
- Image: `PdfImage` resize ও thumbnail cache (`storage`), প্রতি ব্যবহারে touch; ৩০ দিন অব্যবহৃত হলে `PrunePdfThumbnails` মোছে
- QR: `mpdf/qrcode` → `QrCodeImage`
- **Orientation preview (form):** `App\Filament\Resources\Concerns\PageOrientationFields` - `preview(field)` (view `filament.shared.orientation-preview`, field-এর state `P` / `L` বা `MarksheetOrientation` হলে খাড়া / আড়াআড়ি A4 পাতা, `transition-all duration-500`; অন্য কিছু হলে খালি), `radio(field, default)` (live P / L), `section()` (list PDF-এর "Orientation" section)। ব্যবহার: Student List, Subject List, Teacher List, Tabulation Sheet, `ManagesClassMarksheets`-এর Generate ও Download, `ListMarksheets`-এর সব ক্লাসের Generate, `MarksheetLayout::formComponents()` (Institute Settings ও class form)। Preview যে field দেখে সেটা `live()` হতে হবে। টেস্ট: `PageOrientationPreviewTest`
- Bangla font ও digit: `DocumentLocale`, `BengaliNumber`

## ৭.১১ School settings key

`DocumentSettingsSeeder`: `school_logo`, `school_address`, `school_established_year`, `school_seal`, `principal_signature`, `admit_card_footer_text`, `marksheet_use_watermark` ইত্যাদি। ID card layout / design key-ও `school_settings`-এ। বিস্তারিত [Institute Settings](13-school-settings.md)।

## ৭.১২ টেস্ট

`AdmitCardBundleTest`, `ExamPdfFileNameTest`, `AdmitCardRoutineTest`, `GenerateAdmitCardPdfJobTest`, `GenerateAdmitCardsForExamActionTest`, `GenerateAdmitCardsForExamTypeActionTest`, `ManageClassAdmitCardsDownloadTest`, `ManageClassAdmitCardsTableTest`, `MoveSimpleAdmitCardsToCompactMigrationTest`, `PdfGenerationProgressTest`, `VerifyAdmitCardTest`, `GenerateMarksheetBundlePdfJobTest`, `GenerateMarksheetPdfJobTest`, `GenerateMarksheetsForExamActionTest`, `GenerateMarksheetsForExamTypeActionTest`, `ManageClassMarksheetsDownloadTest`, `ManageClassMarksheetsTableTest`, `MarksheetColumnsAndConversionTest`, `MarksheetFilamentPagesSmokeTest`, `MarksheetHeaderAndPhotoTest`, `VerifyMarksheetTest`, `StudentMarksheetDownloadTest`, `DocumentSignatoryTest`, `BuildCombinedClassAdmitCardsPdfActionTest`, `BuildCombinedClassMarksheetPdfActionTest`, `BuildClassSeatPlanPdfActionTest`, `BuildClassStudentIdCardsPdfActionTest`, `StudentIdCardBundleTest`, `SelectedIdCardsTest`, `IdCardQrTest`, `AdmitCardCompactTest`, `StaffIdCardTest`, `TeacherIdCardTest`, `PdfImageTest`, `ActivityLogAdmitCardGenerationTest`, `ActivityLogMarksheetGenerationTest`, `TransferCertificateTest`, `StudentCertificateTest`, `TestimonialTest`, `VerifyPagesHomeButtonTest`।

## ৭.১৩ জানা সমস্যা ও সতর্কতা

1. ~~Document page ও PDF route-এ authorization নেই~~ - দুটোই ঠিক করা হয়েছে (৭.৩)।
2. ~~Transfer Certificate (TC) বাস্তবায়িত নয়~~ - তৈরি হয়েছে (৭.৮ক)। CLAUDE.md-র `document_settings` টেবিল নেই; document settings `school_settings`-এ রাখা হয়।
3. বাকি QR পরিকল্পনা `docs/qr-code-plan.md`-এ।
