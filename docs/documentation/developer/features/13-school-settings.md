# ১৩. Institute Settings - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/13-school-settings.md](../../user-guide/features/13-school-settings.md)

## সূচিপত্র

- [১৩.১ কোড ফাইল](#১৩১-কোড-ফাইল)
- [১৩.২ Storage](#১৩২-storage)
- [১৩.৩ Key তালিকা](#১৩৩-key-তালিকা)
- [১৩.৪ Grading scale](#১৩৪-grading-scale)
- [১৩.৫ Question Bank integration](#১৩৫-question-bank-integration)
- [১৩.৬ টেস্ট](#১৩৬-টেস্ট)
- [১৩.৭ জানা সমস্যা ও সতর্কতা](#১৩৭-জানা-সমস্যা-ও-সতর্কতা)

---

## ১৩.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Pages | `app/Filament/Pages/InstituteSettings/` - abstract `InstituteSettingsPage` (`HasSchoolSettingsPermission`, group ও `$navigationParentItem` = `PARENT_ITEM` 'Institute Settings', view `filament.pages.school-settings`, header **Save Settings** → `save()` = authorize → `saveSettings($this->form->getState())` → notification → `afterSave()`; sub-class দেয় `formState()`, `formComponents()`, `saveSettings()`; `parentNavigationItem()` = sidebar-এর parent item, `AdminPanelProvider::navigationItems()`-এ; `extraAttributes(['class' => HAS_SUB_MENU_CLASS])` = `app-sidebar-item-has-sub-menu` - `resources/css/filament/theme.css` এই `<li>`-এর `.fi-sidebar-item-btn::after`-এ heroicon `m-chevron-down` mask আঁকে (`size-5`, gray-400 / dark gray-500, গ্রুপের collapse তীরের মতো), Filament-এর `fi-sidebar-item-has-active-child-items` থাকলে `-rotate-180` (উপরমুখী), label `display: none` হলে (sidebar আইকনে গুটানো) লুকানো; CSS বদলালে `npm run build`) ও সাতটা sub-page: `InstituteProfileSettings` (`/admin/institute-settings/profile`), `BrandingSettings` (`/logo-seal-signature`), `SessionWorkingDaysSettings` (`/session-working-days`), `ResultSettings` (`/result`, `afterSave()`-এ attendance step warning), `MarksheetSettings` (`/marksheet`), `PrintDocumentSettings` (`/print-documents`), `CertificateSettingsPage` (`/certificates`)। প্রতিটা পেজ শুধু নিজের key পড়ে ও লেখে। `routes/web.php`: পুরনো `/admin/school-settings` → 301 ও `/admin/institute-settings` → 302, দুটোই `/admin/institute-settings/profile`-এ। আলাদা: `GradeScaleSettings.php`, `QuestionBankSettings.php` |
| Model / store | `app/Models/SchoolSetting.php` (`get()`, `schoolCode()`, `eiinLine()`), `app/Support/SchoolSettingStore.php` |
| Attendance steps | `app/Support/CommonAttendanceSteps.php` (`steps()`, `outOf()`, `passMarks()`, `stepsFor()`, `passMarksFor()`, `mismatchWarning()`, `rulesNotFitting()`) |
| Seeder | `DocumentSettingsSeeder` |
| Question Bank | `app/Support/QuestionBankConnection.php`, `Http/Middleware/AuthenticateQuestionBank`, `Controllers/QuestionBankClassesController`, `QuestionBankResultsController`, `Requests/SaveQuestionBankMarksRequest`, `Student/Pages/SchoolQuestions` |
| Grade | `app/Models/GradeScale.php`, migration `2026_08_25_120000_create_grade_scales_table` |

## ১৩.২ Storage

`school_settings` টেবিল - `key`, `value`, `description`। `SchoolSetting::get($key, $default)` → `SchoolSettingStore` (request-scoped, এক query-তে সব; save / delete-এ forget)। ফাইল (logo, seal, signature) `public` disk-এ path হিসেবে।

`config('app.school_name')` (`SCHOOL_NAME` env) home page ও কিছু জায়গায়; `school_name` setting document-এ।

## ১৩.৩ Key তালিকা

| Page → Section | Key | ব্যবহার |
|---|---|---|
| Institute Profile → Name & Code | `school_name`, `school_name_bn`, `school_code` | document; `school_code` → `StudentProfile::makeStudentIdNo()` (শুধু নতুন ID) |
| Session & Working Days → Working Days | `weekend_days` (JSON) | `WorkingDaysCalculator` |
| Session & Working Days → Academic Session | college session start month | `AcademicSession::collegeStartMonth()` (ডিফল্ট ৭) |
| Institute Profile → Address & EIIN | `school_address`, `school_address_bn`, EIIN, `school_established_year` | সব document, home page |
| Logo, Seal & Signature → Logo & Seal, Head Signatory | `school_logo`, `school_seal`, head signatory title en / bn, `principal_signature` | সব document, home page |
| Result Settings → Result | `result_full_marks`; `merit_rank_order` (`MeritRankOrder`: `gpa_first` ডিফল্ট / `total_marks_first`); `show_result_published_date` (`Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING`, ডিফল্ট `1`) | `show_result_published_date` → `Exam::resultPublishedLabel()` (marksheet, tabulation, exam report, verify পেজ - [01 - ১.৭ক](01-academic-structure.md#১৭ক-scheduled-result-publish)); `ResultRule::resolvedFullMarks()`; `MeritRankOrder::forClass()` → `CalculateExamRankings` (class-এর `merit_rank_order` থাকলে সেটা আগে, দেখুন [01 - ১.১২](01-academic-structure.md#১১২-ranking-ও-gpa)) |
| Result Settings → Attendance Marks | `result_attendance_steps` (JSON `[{min_percent, marks}]`, বড় থেকে ছোট), `result_attendance_steps_out_of` (ডিফল্ট ১০), `result_attendance_pass_marks` (ডিফল্ট ৪) | `CommonAttendanceSteps` → `use_common_attendance_steps` চালু Result Rule-এর attendance অংশ; ডিফল্ট টেবিল `DEFAULT_STEPS` (৯০→১০ ... ৪০→৪)। Save-এর পর `rulesNotFitting()` থাকলে warning notification। |
| Result Settings → Merged Subjects | default `pass_rule`, `component_pass_rule`, `absent_rule`, `rounding` | merge rule null হলে; বদলালে save-এ `SyncClassSubjectMergesAction` |
| Print Documents → Admit Card | `admit_card_footer_text`, QR toggle | admit card PDF |
| Marksheet Settings → Marksheet | `marksheet_use_logo`, `marksheet_logo_position` (`top` / `left`), `marksheet_use_watermark`, `marksheet_watermark_text`, `marksheet_footer_text`, QR toggle, `marksheet_title_width` (mm, `Marksheet::titleWidth()` - ৪০-১২০-এ আটকানো, portrait-এ সর্বোচ্চ ৭৫, ডিফল্ট ৬৪), `marksheet_show_rank` (`Marksheet::showsRank()`, ডিফল্ট `1`), `marksheet_hide_failed_rank` (`Marksheet::hidesFailedStudentsRank()`, ডিফল্ট `0`; form-এ শুধু `marksheet_show_rank` চালু থাকলে দেখায়, লুকানো থাকলে save-এ আগের মান থাকে), `marksheet_student_download` (`Marksheet::studentsCanDownload()`, ডিফল্ট `1`) | marksheet PDF; `marksheet_show_rank` ও `marksheet_hide_failed_rank` verify পেজেও; `marksheet_student_download` student panel-এর Download Marksheet |
| Marksheet Settings → Marksheet Columns & Page | `marksheet_columns` (JSON - প্রতিটা `MarksheetColumn`-এর `label`, `label_bn`, `hidden`, আর `hasOutOf()` কলামে `out_of`, `hasFractions()` কলামে `fractions`), `marksheet_orientation` (`P` / `L`) - `MarksheetLayout::schoolFormState()` / `saveSchoolSettings()` | marksheet PDF; CQ / MCQ / Practical-এর নাম marks entry, Excel ও subject config-এও |
| Print Documents → Tabulation Sheet, Exam Report | `tabulation_sheet_use_logo`, `tabulation_sheet_logo_position`, `exam_report_use_logo`, `exam_report_logo_position` (`top` / `left` ডিফল্ট) - enum `LogoSheet` (`showsLogo()`, `logoPosition()`, `logoPath()`) | tabulation sheet ও exam result report PDF (`documents.partials.school-header`-এ `logoSheet`) |
| Print Documents → Fee Payment Slip | QR toggle; `fee_slip_student_view` (`FeePayment::studentsCanViewSlips()`, ডিফল্ট `1`) | slip PDF ও slip page; `fee_slip_student_view` student panel-এর Payment Slip বাটন ও gate `view-fee-payment-slip` |
| ID card | design / template / logo colour / fields / validity / issue date (প্রতি card type) | ID card page-এ set |
| Question Bank | url, code, secret (encrypted), connected flag | `QuestionBankConnection` |
| Certificate Settings | `testimonial_class_ids` (JSON), `testimonial_show_gpa` (ডিফল্ট `1`), `certificate_block_on_dues` (ডিফল্ট `0`), `certificate_title_{type}_{bn,en}`, `certificate_orientation_{type}`, `certificate_wording_{wording}_{bn,en}` | `App\Support\CertificateSettings`; লেখা ডিফল্টের সমান হলে খালি সেভ হয়, খালি = enum-এর ডিফল্ট (০৭ §৭.৮খ, `ClassTestimonialsTest`) |

`BrandingSettings::documentImage()`-এর তিনটা `FileUpload`-এ `download` hint action (`downloadAction()`) - path form state থেকে নয়, সেভ করা `school_settings` থেকে (`savedImagePath()`), তাই request বদলে অন্য ফাইল নামানো যায় না; ফাইল disk-এ না থাকলে লুকানো; নাম label-এর slug (`institute-logo.png`)। `view_school_settings` থাকলেই চলে, edit লাগে না।

Document setting বদলালে আগে generate করা PDF বদলায় না।

ফর্মের লেবেল প্রতিষ্ঠান-নিরপেক্ষ (Institute Name, Institute Code, Institute Logo, Institute Seal / Stamp, Institute Address, Show Institute Logo), কিন্তু key আগের মতোই `school_*` - বিদ্যমান ডেটা ও কোড অপরিবর্তিত।

## ১৩.৪ Grading scale

[Academic Structure ১.৯](01-academic-structure.md#১৯-subject-outcome-passfailgrade) দেখুন - `min_mark` cascade lookup, `max_mark` display-only (ইচ্ছাকৃত)।

## ১৩.৫ Question Bank integration

- Settings page: url, connection code, secret → "Save and connect" handshake; secret encrypted, আর দেখানো হয় না, খালি রাখলে পুরনোটা থাকে
- Connected হলে admin ও teacher panel-এ `QuestionBankConnection::navigationItem()` (নতুন ট্যাব)
- Student panel `SchoolQuestions` - স্কুলের প্রশ্ন (exam শেষ হলে, উত্তরসহ) iframe-এ, secret দিয়ে signed short-lived link (`QUESTIONS_LINK_SECONDS = 7200`)
- Question Bank → school API (`/api/question-bank/*`, `throttle:60,1`, `auth.question-bank` signature + replay window):
  - `GET /classes`
  - `GET /classes/{class}/exams` - exam ও MCQ-ওয়ালা subject
  - `GET /exams/{exam}/subjects/{subject}/students` - student list ও আগের নম্বর
  - `POST /exams/{exam}/subjects/{subject}/results` - MCQ নম্বর `student_results`-এ (`SaveQuestionBankMarksRequest`)

## ১৩.৬ টেস্ট

`SchoolSettingsTest` (sub-menu URL ও redirect, sidebar-এ parent-এর নিচে সাতটা child, parent `<li>`-এ তীরের class - অন্য পেজে বন্ধ, sub-menu পেজে `fi-sidebar-item-has-active-child-items`, এক পেজ save করলে অন্য পেজের key অপরিবর্তিত, প্রতিটা পেজ খোলে, logo / seal / signature ডাউনলোড), `SheetLogoTest`, `CommonAttendanceStepsTest`, `GradeScaleSettingsTest`, `GradeScaleTest`, `QuestionBankConnectionTest`, `QuestionBankClassListApiTest`, `QuestionBankResultsApiTest`, `QuestionBankSchoolQuestionsTest`, `CollegeSessionDefaultsTest`।

## ১৩.৭ জানা সমস্যা ও সতর্কতা

1. ঠিক করা হয়েছে - সব settings পেজ (সাতটা sub-page `InstituteSettingsPage`-এর মাধ্যমে, আর Grading Scale ও Question Bank) `App\Filament\Concerns\HasSchoolSettingsPermission` ব্যবহার করে: `view_school_settings` না থাকলে পেজ 403; `edit_school_settings` না থাকলে ফর্ম read-only, Save বাটন লুকানো, আর `save()` / `saveAndConnect()` সরাসরি ডাকলেও 403। Acting Super Admin seeder-এ edit permission পায় না, তাই শুধু দেখতে পারে।
2. Logo, Seal & Signature-এর **Logo & Seal** description-এ "transfer certificates" উল্লেখ আছে, কিন্তু TC feature নেই।
3. `school_code` বদলালে বিদ্যমান Student ID বদলায় না - একই স্কুলে দুই prefix-এর ID থাকতে পারে।
