# ১৪. তিন প্যানেলের কাঠামো - Developer Reference

ব্যবহারকারী নির্দেশিকা: [Admin](../user-guide/panels/admin-panel.md) · [Teacher](../user-guide/panels/teacher-panel.md) · [Student](../user-guide/panels/student-panel.md)

Provider, auth ও middleware: [00-architecture.md](00-architecture.md#০৫-তিনটি-filament-প্যানেল)।

## সূচিপত্র

- [১৪.১ Admin panel](#১৪১-admin-panel)
- [১৪.১ক Admin feature search (Ctrl + K)](#১৪১ক-admin-feature-search-ctrl--k)
- [১৪.২ Teacher panel](#১৪২-teacher-panel)
- [১৪.৩ Student panel](#১৪৩-student-panel)
- [১৪.৪ শেয়ার করা কোড](#১৪৪-শেয়ার-করা-কোড)
- [১৪.৫ টেস্ট](#১৪৫-টেস্ট)
- [১৪.৬ জানা সমস্যা ও সতর্কতা](#১৪৬-জানা-সমস্যা-ও-সতর্কতা)

---

## ১৪.১ Admin panel

Dashboard: `app/Filament/Admin/Pages/Dashboard.php` - columns `default 2, md 2, lg 4`; widgets `app/Filament/Widgets/` (sort অনুযায়ী):

| Sort | Widget | দেখায় |
|---|---|---|
| 1 | `StudentAttendanceOverviewWidget` | Total Students, Present, Absent (আজ) |
| 2 | `TeacherAttendanceOverviewWidget` | শিক্ষকের আজকের উপস্থিতি |
| 3 | `StaffAttendanceOverviewWidget` | স্টাফের আজকের উপস্থিতি |
| 4 | `AcademicStatsWidget` | Total Exams, Published, Pending |
| 5 | `StudentAttendanceRankingWidget` | Top Attendance |
| 6 | `AcademicQuickActionsWidget` | Create Exam, Result Publish, Marksheet, Admit Card, Manage Class |
| 7 | `PendingAlertsWidget` | exam শেষ কিন্তু unpublished; pending leave; due fee invoice সংখ্যা |
| 8 | `MarksEntryPendingWidget` | শুরু হওয়া unpublished exam-এ যে subject-এ মার্কস বাকি (`CalculateMarksEntryProgressAction`; `ExamResource::canViewAny()` লাগে) - [01-academic-structure ১.৮ক](features/01-academic-structure.md#১৮ক-marks-entry-progress-ও-teacher-reminder) |
| 9 | `FinanceOverviewWidget` | Net Balance, Total Due Fee, Defaulted Fee (`view_account_transactions` লাগে) |
| 10 | `IncomeExpenseChartWidget` | Income / Expense chart (`view_account_transactions` লাগে) |

Navigation ম্যাপ: [00-architecture.md ০.৮](00-architecture.md#০৮-admin-প্যানেলের-navigation-ম্যাপ)।

## ১৪.১ক Admin feature search (Ctrl + K)

admin ও teacher প্যানেলে (একই plugin, controller, action ও popup; প্যানেল-ভিত্তিক অংশ `FeatureSearchPanels`-এ)। Filament-এর global search (record খোঁজে) বন্ধই আছে; এটা আলাদা - কোন মেনু / ফিচার কোথায় আছে, user guide থেকে কীভাবে করতে হয়, আর শিক্ষার্থী খোঁজে। ব্যবহারকারী নির্দেশিকা: [admin-panel ক.৪ক](../user-guide/panels/admin-panel.md#ক৪ক-মেনু-ও-ফিচার-খোঁজা-ctrl--k), [teacher-panel খ.৩ক](../user-guide/panels/teacher-panel.md#খ৩ক-মেনু-ও-ফিচার-খোঁজা-ctrl--k)।

| অংশ | কোথায় / কী করে |
|---|---|
| Plugin | `App\Filament\Plugins\FeatureSearchPlugin` - `AdminPanelProvider` ও `TeacherPanelProvider`-এ যুক্ত; popup-এর URL `route("filament.{$panelId}.feature-search")`। `authenticatedRoutes()`-এ route, `GLOBAL_SEARCH_BEFORE` hook-এ topbar বাটন, `BODY_END` hook-এ popup |
| Route | `GET /admin/feature-search?q=` → `filament.admin.feature-search` → `FeatureSearchController@search`, validation `FeatureSearchRequest` (`q` nullable, max 100)। JSON: `results[]` - `id, kind, group, title, breadcrumb, url, description, target, steps, menuPath, guideUrl`। লেখায় অঙ্ক থাকলে শিক্ষার্থী আগে, না হলে ফিচারের পরে। `POST /admin/feature-search/misses` → `filament.admin.feature-search.misses` → `@logMiss` (`LogFeatureSearchMissRequest`, `q` required max 100) → 204। Teacher-এ একই route `/teacher/feature-search` (`filament.teacher.feature-search`, `.misses`)। Controller `Filament::getCurrentPanel()->getId()` দিয়ে প্যানেল বোঝে |
| প্যানেল config | `App\Support\FeatureSearch\FeatureSearchPanels::config($panelId)` - `menus` (keyword map), `places`, `howTos` (extras), `guidePage`, `studentResource`। admin: `AdminFeatureKeywords`, `AdminFeaturePlaces`, `AdminFeatureHowTos`, `Pages\UserGuide`, admin `StudentProfileResource`; teacher: `TeacherFeatureKeywords::menus()`, place নেই, `TeacherFeatureKeywords::howTos()`, `Teacher\Pages\UserGuide`, Teacher `StudentProfileResource` (class teacher-এর নিজের class)। অজানা প্যানেল → `InvalidArgumentException` |
| Catalog | `App\Support\FeatureSearch\FeatureSearchCatalog::entries($panelId = 'admin')` - মেনু, তারপর place, তারপর how-to। মেনু: panel-এর সব Resource ও Page থেকে, যেগুলোর `shouldRegisterNavigation()` ও `canAccess()` true (অর্থাৎ ইউজার যা খুলতে পারে), আর panel-এর নিজস্ব `navigationItems` (যেমন Question Bank, Institute Settings-এর parent item)। Breadcrumb = group › parent item (থাকলে, `NavigationItem::getParentItem()`) › মেনু, যেমন `Institute Settings › Institute Settings › Marksheet Settings`। sidebar-এর ক্রমে সাজানো (group ক্রম, তারপর sort) - সমান score হলে এই ক্রম থাকে। প্রতি keystroke-এ সব পেজের `canAccess()` ধীর, তাই মেনুর তালিকা `feature-search-menus:{fingerprint}` key-তে ১০ মিনিট cache (fingerprint = user id, user_type, রোল, সব permission, locale, panel id, panel-এর class তালিকা - রোল / permission বদলালে সাথে সাথে নতুন key) |
| Keyword | `App\Support\FeatureSearch\AdminFeatureKeywords::menus()` - class => বাংলা / ইংরেজি / বাংলিশ keyword ও এক লাইনের বিবরণ। **নতুন admin মেনু যোগ করলে এখানে entry দিতে হবে** - না দিলে `AdminFeatureSearchTest` fail করে। Teacher মেনু: `TeacherFeatureKeywords::menus()` - নতুন teacher মেনুতে entry না দিলে `TeacherFeatureSearchTest` fail করে |
| Place | `App\Support\FeatureSearch\AdminFeaturePlaces::all()` - পেজের ভেতরের section heading, tab বা header action বাটন: `page` (Page / Resource class), `target` (পেজে যেমন লেখা হুবহু সেই label), বাংলা `title`, keyword, বিবরণ। Catalog এগুলোকে `Place` entry বানায় শুধু যদি তার `page`-এর মেনু ইউজার খুলতে পারে; URL = মেনুর URL + `?fs-target=<target>` (`FeatureSearchCatalog::TARGET_PARAMETER`), breadcrumb = মেনুর breadcrumb › target, keyword-এ target নিজেও থাকে। **কোনো section / বাটনের label বদলালে এখানেও বদলাতে হবে** - test প্রতিটা পেজ খুলে label আছে কিনা দেখে |
| How-to | `App\Support\UserGuide\UserGuideSections::all($panelId)` - `UserGuideFiles::names($panelId)`-এর (admin: `00-getting-started`, `panels/admin-panel`, `features/*`; teacher: `00-getting-started`, `panels/teacher-panel`) প্রতিটা `##` ও `###` অংশ: `file, anchor` (GitHub-এর নিয়মে, `UserGuideFiles::anchor()`), `number, title, chapter` (`#` শিরোনাম), `parent` (`###`-এর `##`), `menuPath` (`**মেনু:**` লাইন, না থাকলে parent-এরটা), `steps` (`**ধাপ …:**` লাইন, না থাকলে প্রথম ৪টা bullet, না থাকলে প্রথম অনুচ্ছেদ; সর্বোচ্চ ৬টা, প্রতিটা ২৪০ অক্ষর)। `সূচিপত্র` ও লেখাহীন `###` বাদ। ফাইলগুলোর mtime-এর md5 দিয়ে `Cache::rememberForever` |
| How-to মেনু | `menuPath`-এ যে sidebar মেনুর label পুরো শব্দ হিসেবে আছে (একাধিক থাকলে সবচেয়ে লম্বা) সেটাই "ওখানে যান"-এর পেজ; `AdminFeatureHowTos::extras()` (`"file|number"` => `keywords`, `menu`) দিয়ে বাড়তি keyword ও মেনু ঠিক করা যায়। সেই মেনু ইউজার খুলতে না পারলে how-to বাদ; কোনো মেনু না মিললে `url` = guide-এর URL। keyword-এ parent, chapter ও menuPath থাকে |
| Guide পেজ | `App\Filament\Pages\UserGuide` (`/admin/user-guide?file=…`, sidebar-এ নেই, সব admin-panel ইউজার) + `filament.pages.user-guide`। `UserGuideRenderer` - `Str::markdown` (GFM, `html_input: strip`), heading-এ GitHub anchor `id` (একই anchor দুবার হলে `-1`), অন্য guide ফাইলের `.md` লিংক → `UserGuide::urlFor()`; প্যানেলের তালিকায় না থাকা ফাইলের লিংক সাধারণ লেখা হয়ে যায় (`data-guide-elsewhere`)। তালিকায় না থাকা `file` → 404। Teacher: `App\Filament\Teacher\Pages\UserGuide` (admin পেজকে extend করে, `guidePanel()` = teacher, `defaultFile()` = `panels/teacher-panel`, `/teacher/user-guide`) |
| Synonym | `FeatureSearchSynonyms::groups()` - বাংলা / ইংরেজি / বাংলিশ সমার্থক দল (exam = পরীক্ষা, mark = মার্কস / নম্বর, দিব = entry …); `expand()` বাংলা বিভক্তিসহ শব্দও ধরে (`পরীক্ষার` → `পরীক্ষা`)। `stopWords()` - কিভাবে, কোথায়, how, kivabe … বাদ (শুধু এগুলোই লিখলে বাদ পড়ে না) |
| শিক্ষার্থী | `App\Actions\FindStudentsForFeatureSearchAction::handle($query, $resource, $limit = 5)` - প্যানেলের `studentResource::canAccess()` হলে, ২+ অক্ষরে: `student_id_no` শুরুতে মেলে, `name_bn` বা `users.name`-এর ভেতরে, অথবা পুরো অঙ্ক হলে `roll_no` সমান। সেই resource-এর `getEloquentQuery()` মানে (teacher-এ শুধু নিজের class), সর্বোচ্চ ৫ জন, `Student` entry → সেই resource-এর view পেজ |
| Miss log | টেবিল `feature_search_misses` (`panel` 20 default `admin`, `query` 100, unique (`panel`, `query`), `times`, `last_user_id` → users nullOnDelete, `last_searched_at`), model `FeatureSearchMiss` (+ factory), `RecordFeatureSearchMissAction::handle($query, $user, $panelId = 'admin')` (lower-case + squish, একই প্যানেল ও লেখায় `times` বাড়ে)। popup কিছু না পেলে ১.৫ সেকেন্ড টাইপ বন্ধ থাকলে POST করে। দেখার পেজ `App\Filament\Pages\FeatureSearchMisses` (Activity Log › Search Misses, `isSuperAdmin()` বা `super-admin` রোল; দুই প্যানেলেরই, প্যানেল badge কলাম ও filter; delete / bulk delete) |
| Entry | `FeatureSearchEntry` (readonly; `target` = place-এর label; `steps`, `menuPath`, `guideUrl` = how-to) + `App\Enums\FeatureSearchEntryKind` (`Menu` "মেনু", `Place` "পেজের ভেতরে", `HowTo` "কীভাবে করবেন", `Student` "শিক্ষার্থী"; popup-এর group label) |
| Matching | `App\Actions\SearchFeaturesAction::handle(query, entries, limit = 15)` = `search(query, index(entries))` - নিচে দেখুন |
| View | `resources/views/filament/shared/feature-search-trigger.blade.php` (বাটন), `feature-search.blade.php` (popup + inline CSS + `window.featureSearch` Alpine component)। Tailwind build লাগে না |

**Matching (`SearchFeaturesAction`):**

- Normalize: ছোট হাতের অক্ষর, যতিচিহ্ন বাদ (বাংলার ZWJ / ZWNJ রাখে), ইংরেজি বহুবচনের শেষের `s` বাদ (`marks` = `mark`)।
- প্রতিটা শব্দের সেরা মিল: title (exact 10 / prefix 7 / ভেতরে 5), keyword (8 / 6 / 4), breadcrumb 3, description 2। শব্দটা নিজেই কোনো শব্দ দিয়ে শুরু হলে (`মার্কশিটের` ⊃ `মার্কশিট`) prefix-এর চেয়ে ১ কম।
- প্রশ্নের শব্দ (`stopWords()`) বাদ, তারপর প্রতিটা শব্দের সমার্থক (`expand()`) দিয়েও মেলানো - সমার্থক দিয়ে মিললে 1 কম।
- ইংরেজি শব্দে বানান ভুল (levenshtein ≤ 1, ৭+ অক্ষরে ≤ 2; শুধু টাইপ করা শব্দে, সমার্থকে নয়): title-এ 6, keyword-এ 3।
- পুরো লেখা title-এর সমান +15, title-এর শুরু +8; কোনো keyword-এর সমান +12, (একাধিক শব্দ হলে) keyword-এর ভেতরে +6।
- title-এর শুরুর bonus শুধু যখন লেখাটা title-এর অন্তত অর্ধেক। এক শব্দের খোঁজায় `Menu` entry +6 (মেনু তার ভেতরের অংশ ও how-to-র আগে আসে)।
- কয়টা শব্দ মিলল সেটা আগে, তারপর score, তারপর catalog-এর ক্রম (মেনু sidebar-এর ক্রমে, তারপর place, তারপর how-to)। অর্ধেকের কম শব্দ মিললে বাদ। একই `id` একবারই।
- `index()` প্রতিটা entry-র শব্দ (word => দৈর্ঘ্য) একবার বের করে; exact মিল `isset` দিয়ে।

**Popup (Alpine):** Ctrl/⌘ + K বা `/` (input-এ টাইপ করার সময় নয়) খোলে; ১৮০ms debounce, `AbortController`; টাইপ শুরু হলেই `pending` = true - input-এর বাঁয়ের 🔍 svg-এর জায়গায় `.fs-spinner` (CSS `@keyframes fs-spin`) ঘোরে ও screen reader-এর জন্য `role=status` "খোঁজা হচ্ছে…"; সর্বশেষ request (`requestId`) শেষ হলে বা বক্স খালি হলে false ("কিছু পাওয়া যায়নি" তখনই দেখায়); ↑ ↓ Enter, Ctrl + Enter নতুন ট্যাব (how-to-তে guide), Esc। How-to-তে প্রথম Enter / click ধাপগুলো খোলে (`expanded`), আবার Enter মেনুর পেজে যায়; ধাপের নিচে "ওখানে যান →" (`url`, guide-এর সমান না হলে) ও "পুরো নির্দেশিকা পড়ুন ↗" (`guideUrl`, নতুন ট্যাব)। ফলাফল শূন্য হলে ১.৫ সেকেন্ড পর `missUrl`-এ POST (`X-CSRF-TOKEN` = `csrf_token()`)। খালি অবস্থায় শেষ ৬টা খোলা result `localStorage` (`feature-search-recent`)-এ থাকে, না থাকলে উদাহরণ chip।

**Deep link ও highlight:** `feature-search.blade.php`-এর `window.featureSearchHighlight(target)` প্রতিটা admin পেজে চলে। URL-এ `fs-target` থাকলে সেটা `history.replaceState` দিয়ে মুছে `.fi-section-header-heading`, `.fi-tabs-item-label`, `.fi-btn / .fi-link / .fi-dropdown-list-item`-এর মধ্যে হুবহু (না পেলে শুরুতে মেলা) লেখা খোঁজে - Livewire দেরিতে আঁকলে ১৫০ms পরপর ৪০ বার পর্যন্ত। Tab হলে click, section হলে `expand` event (ভাঁজ খোলে), তারপর `scrollIntoView` ও `.fs-highlight` (৩.৬ সেকেন্ড)। একই পেজের place বাছলে reload না করে সরাসরি highlight।

## ১৪.২ Teacher panel

### Pages (`app/Filament/Teacher/Pages/`)

| Page | Group / Sort | Access |
|---|---|---|
| `Dashboard` | - | teacher |
| `Notices` | - / 0 | - |
| `MyIdCard` | - / 1 | teacher profile থাকলে (`canAccess`) |
| `MySubjects` | Academics / 1 | - |
| `MyRoutine` ("My Routine") | Academics / 2 | teacher profile থাকলে; প্রকাশিত সব রুটিনে নিজের পিরিয়ড (Today + সপ্তাহ), আজকের বদলি ক্লাস (`RoutineSubstitutes::takenBy`) ও নিজের ক্লাসের বদলি, প্রতি রুটিনের PDF `class-routines.teacher.pdf` - দেখুন [14](features/14-class-routine.md#১৪৫খ-শিক্ষক-ও-শিক্ষার্থীর-নিজের-রুটিন) |
| `MyClassStudents` ("My Class Students", `__()`, bn: "আমার ক্লাসের Students") | Academics / 2 | কোনো class-এর class teacher হলে (`canAccess`); নিজের class-এর student-দের তালিকা (Status filter, default Active) + **Reset Password** row action (`ResetStudentPasswordAction`, action-এর ভেতরে class আবার যাচাই, নইলে 403) + **New Student** header (`__()`, bn: "নতুন Student") ও **Edit** row action (Teacher `StudentProfileResource`, per-class `classes.class_teacher_can_create_students` / `class_teacher_can_edit_students`, দেখুন [03](features/03-user-profile.md#৩৪-student-তৈরি-ও-user-account)) + **View** (Teacher `ViewStudentProfile`) ও **Profile (PDF)** row action (View পেজে `class_teacher_issue_certificates` থাকলে **Issue Certificate** / **Certificates**, দেখুন [07](features/07-document-management.md#৭৮খ-student-certificate-প্রত্যয়নপত্র-ও-প্রশংসাপত্র)) - দুটোই `ActionGroup` (⋮)-এর ভেতরে, header-এ **Update (Excel)** (download; upload শুধু edit-চালু class) ও **Student List (PDF)** - admin-এর একই action/route, দেখুন [03](features/03-user-profile.md#৩১০-pdf) |
| `SubjectExemptions` ("Subject Exemptions", `__()`, bn: "বিষয় অব্যাহতি") | Academics / 3 | কোনো class-এর class teacher হলে (`ClassTeacherAccess::classIds()`); শুধু নিজের class-এর exemption দেখা (student-প্রতি একটা row), দেওয়া, বিষয় যোগ-বিয়োগ, মোছা ও PDF ডাউনলোড - দেখুন [01](features/01-academic-structure.md#১৮গ-বিষয়-থেকে-অব্যাহতি-subject-exemptions) |
| `PromoteIntoMyClass` ("Promote") | Academics / 4 | `ClassTeacherPromotion::targetsFor()` খালি না হলে (`class_teacher_promote_students` + নিজের class / section-এর আগের class আছে); sub-page `TeacherPromoteStudentsForClass`, `TeacherBulkPromoteStudentsForClass` - দেখুন [03 ৩.৯খ](features/03-user-profile.md#৩৯খ-class-teacher-promotion) |
| `StudentAttendance` | Attendance / 1 | `view_attendance` |
| `MarkStudentAttendance` | লুকানো | `mark_attendance` (`ManagesClassAttendance` শেয়ার) |
| `StudentAttendanceDetail`, `StudentAttendanceHistory` | লুকানো | `view_attendance` |
| `MyAttendance` | Attendance / 2 | - |
| `ExamAttendanceTotals` | Attendance / 3 | attendance permission **এবং** কোনো class-এর class teacher; লেখা শুধু নিজের class (`canManageClass`) |
| `LateArrivals` | Attendance / 4 | কোনো class-এর class teacher (`ForClassTeachersOnly`), attendance permission লাগে না; `LateStudents` (লুকানো) এর ট্যাব |
| `AttendanceReport` | Attendance / 5 | কোনো class-এর class teacher; শুধু নিজের class-এর PDF |
| `MyLeave` | Leave / 4 | - |
| `LeaveApplications` | Leave / 5 | - (Apply for Leave action) |
| `MySalary` | Salary / 5 | - |
| `UserGuide` | লুকানো | সব teacher; feature search-এর "পুরো নির্দেশিকা" লিংক - [১৪.১ক](#১৪১ক-admin-feature-search-ctrl--k) |
| `Faqs` | - / 90 | `isTeacher()` ও `view_faqs`; শুধু teacher audience-এর FAQ - দেখুন [05](features/05-communication.md#৫৯ক-faq-central-sync) |
| `MyProfile` | লুকানো (dashboard profile card থেকে) | - |
| `EnterStudentMarks` | লুকানো | `ClassTeacherAccess::canEnterMarksOf()` (assigned subject, অথবা `class_teacher_edit_all_marks` সহ class teacher) নইলে 403; Excel download / upload action-ও একই চেক (`authorizeMarksEntry()`) |

### Resources (`app/Filament/Teacher/Resources/`)

| Resource | Nav | Scope | Permission |
|---|---|---|---|
| `Exams` (`ListExams`, `ManageClassExams`, `ViewExam`) | Academics | `ScopesToTaughtClasses::currentTeacherExamClassIds()` - যে class-এ কখনো কোনো subject পড়িয়েছে **অথবা** যে class-এর class teacher (`ClassTeacherAccess::classIds()`); `TeacherUpcomingExamsWidget`-ও একই | - |
| `RoutineSets` (`ListRoutineSets`, `CreateRoutineSet`, `EditRoutineSet`, `ManageRoutine`, `RoutineSubstitutesPage`) | Academics / 5 | admin `RoutineSetResource` extend করে - `view_class_routines` / `manage_class_routines` direct permission থাকলে (রুটিন ইনচার্জ), দেখুন [14](features/14-class-routine.md) | - |
| `StudentFeeInvoices` | Fee → Fee Invoices | `ScopesToClassTeacherStudents` - class teacher যে class-এর, সেই class-এর student | `HasEntityPermissions` (`*_student_fee_invoices`) |
| `FeePayments` | Fee → Collect Fee | একই | `HasEntityPermissions` (`*_fee_payments`) |
| `FeeStructures` | Fee / 3 | নিজের class (`FeeStructureResource::ownClassIds()`) | `*_fee_structures`; Generate Invoices `generate_fee_invoices` |
| `StudentFeeDiscounts` | Fee / 4 | নিজের class-এর student | `*_student_fee_discounts` |

Fee Invoices-এর class page-এ student row-এ **Waiver** (`waive_fee_invoices`) ও header-এ **Generate Invoices** (`generate_fee_invoices`) - দেখুন [04 ৪.১৩](features/04-fee-and-finance.md#৪১৩-teacher-panel-fee)।

Exam view-এ admin-এর `SubjectConfigsRelationManager` ব্যবহার হয়, কিন্তু `isAdminPanel()` false হওয়ায় create / delete / restore লুকানো, আর `Enter Marks` শুধু assigned subject-এ (`class_teacher_edit_all_marks` থাকলে class teacher-এর সব subject-এ); `Send Marks` ও Merit Rankings-এর এক student-এর `Send Result` দেখায় না (`canSend()` admin panel চায়)।

`ViewExam` header-এ admin-এর `EditExam`-এর একই action: `ExamResultActions::calculateRankings()`, `ExamNotificationActions::sendResult()`, `ExamResultActions::attendanceTotals()`। দেখায় শুধু exam-এর class-এর class teacher-কে (`ExamResultActions::canManage()` → `ClassTeacherAccess::isClassTeacherOf()`); `sendResult` আরও `send_exam_notifications` চায় (`canSendResult()`), `attendanceTotals` চায় `Teacher\Pages\ExamAttendanceTotals::canAccess()` (`mark_attendance`) ও সেই panel-এর পেজে link করে। Calculate Rankings published exam-এও চলে। নিচের ট্যাব: সবার জন্য `SubjectConfigs`; শুধু class teacher-কে `Schedule`, `SubjectMerges` (দুটোয় লেখা যায়; trait `EditableByExamClassTeacher`); result ট্যাব `MeritRankings`, `TabulationSheet`, `ExamReport`, `Marksheets` (trait `SharedAsExamResult` → `ExamResultActions::canViewResults()` → `ClassTeacherAccess::canSeeResultsOf()`) - unpublished exam-এ শুধু class teacher, `is_published` হলে class-এ subject পড়ানো (`ClassTeacherAccess::taughtClassIds()`) সব teacher। Non-class-teacher-এর জন্য `generateMarksheets` ও `regenerate` লুকানো (`canManage()`)।

### Widgets (`app/Filament/Teacher/Widgets/`)

`TeacherProfileOverview`, `TeacherQuickActionsWidget` (Take Attendance, Fee Collection, Exam & Marks - resource `canViewAny()` অনুযায়ী), `TeacherSubjectsOverview` (My Teaching Load), `ClassAttendanceTodayWidget` (class teacher), `TeacherMarksPendingWidget` (per student pending, নিজের section অনুযায়ী), `TeacherUpcomingExamsWidget`, `TeacherAttendanceOverview`, `TeacherLeaveOverview`, `TeacherSalaryOverview`, `TeacherFeeDuesWidget` (`StudentFeeInvoiceResource::canViewAny()`), `TeacherNoticesOverview`।

### Teacher role-এর permission

`teacher` role ডিফল্টে শুধু `send_exam_notifications` (migration `2026_12_12_092211_grant_send_exam_notifications_to_teacher_role`) ও `class_teacher_edit_all_marks` (migration `2026_12_20_023216_grant_class_teacher_edit_all_marks_to_teacher_role`) পায় (একবারই দেয়, seeder নয়, তাই admin সরালে ফেরে না)। Teacher panel-এ Student Attendance / Mark / Attendance Totals / Fee দেখাতে Super Admin-কে `teacher` role-এ অন্তত `view_attendance`, `mark_attendance`, `view/create_student_fee_invoices`, `view/create_fee_payments` দিতে হবে। নতুন class teacher কাজ (`generate_fee_invoices`, `waive_fee_invoices`, `class_teacher_promote_students`, `*_fee_structures`, `*_student_fee_discounts`) ডিফল্ট বন্ধ - teacher role-এ আলাদা দিতে হয়।

## ১৪.৩ Student panel

### Pages / Resources

| Class | Nav | নোট |
|---|---|---|
| `Dashboard` | - | |
| `Notices` | - / 0 | `InteractsWithNotices` (read tracking) |
| `Resources/ExamResults` | Results → Exam Results | শুধু student-এর class-এর `is_published = true` exam; `ViewExamResult` - পুরো class-এর merit list (rank, section rank, roll, name, section, marks, GPA) + নিজের marks detail। `mount()` `StudentResultAccess::canViewExam()` না মিললে 404 - published এবং student-এর বর্তমান class + session অথবা নিজের `student_class_history`-র class + session (Academic History-র link); অন্য class-এর exam ID দিলে খোলে না। তালিকা ও view-এ **Download Marksheet** (নিজের generated marksheet, শুধু বর্তমান class - [07 ৭.৫](features/07-document-management.md#৭৫-marksheet)) |
| `Resources/FeeInvoices` | Fees → Fee Invoices | নিজের invoice; view modal (amount breakdown, payments, প্রতি payment-এ **Payment Slip** - [04 ৪.১১](features/04-fee-and-finance.md#৪১১-receipt-slip-ও-verification)); `AcademicHistoryFees` page |
| `AcademicHistory` | History | `student_class_history` card; `AcademicHistoryClass` (লুকানো) - সেই বছরের attendance, fee paid, Main exam result |
| `MyAttendanceRanking` | লুকানো | class-এর attendance ranking |
| `ClassRoutine` ("Class Routine") | - / 2 | নিজের class-এর প্রকাশিত রুটিন (নিজের section ও group), PDF `class-routines.student.pdf` - দেখুন [14](features/14-class-routine.md#১৪৫খ-শিক্ষক-ও-শিক্ষার্থীর-নিজের-রুটিন) |
| `SchoolQuestions` | - / 89 | Question Bank সংযুক্ত হলে; signed iframe |
| `MyProfile` | লুকানো (dashboard profile card থেকে) | Basic / Guardian / Fee Info tabs |
| `Auth/EditProfile` | user menu | avatar, password, PIN (দুটোই ঐচ্ছিক); নাম ও Student ID read-only |

### Widgets (`app/Filament/Student/Widgets/`)

`StudentProfileOverview`, `StudentTodayAttendance`, `StudentAttendanceRankOverview` (Present Days, Your Rank, Top), `StudentLatestResultWidget` (Class Position), `StudentFeeDueOverview` (Total Due, discount), `StudentUpcomingExamWidget` (subject-wise schedule), `StudentNoticesOverview`।

প্রথম লগইনে পাসওয়ার্ড / PIN বদল বাধ্যতামূলক নয় (আগের `EnsurePasswordIsChanged` middleware মুছে ফেলা হয়েছে)।

## ১৪.৪ শেয়ার করা কোড

| কী | কোথায় |
|---|---|
| Marks entry view | `filament.shared.enter-student-marks` (admin + teacher) |
| Exam attendance totals | `ManagesExamAttendanceTotals` + `filament.shared.exam-attendance-totals` |
| Subject exemptions | `ManagesSubjectExemptions` (`exemptionsTable()`) + `filament.shared.subject-exemptions` - admin `Pages\SubjectExemptions` ও `Teacher\Pages\SubjectExemptions` |
| Class attendance marking | `ManagesClassAttendance` + `SaveClassAttendanceAction`; teacher `MarkStudentAttendance` ও `StudentAttendanceDetail` admin page extend করে, একই view |
| পেজের তারিখ ঘর | `PicksPageDates` + `filament.shared.page-date`, `filament.shared.page-date-range` |
| Late Arrivals | `ListsLateArrivals`; teacher page admin page extend করে (`ListsOwnClassLateArrivals`) |
| ক্লাসের উপস্থিতি রিপোর্ট | `DownloadsClassAttendanceReports` + `filament.shared.attendance-report-downloads` |
| Fee form + scanner | `ScansStudentIdCard`; teacher form admin form-এর কপি |
| My ID Card | `PreviewsIdCard` + `filament.pages.id-card-preview` - teacher panel-এর `Teacher\Pages\MyIdCard` ও admin panel-এ staff-এর `Pages\MyIdCard`; admin-এর `TeacherIdCardPhoto` / `StaffIdCardPhoto` একই trait ও view (`EditsIdCardPhotoForProfile`) |
| Notices | `Teacher/Concerns/InteractsWithNotices`, `Student/Concerns/InteractsWithNotices` |
| PWA / push / locale | সব প্যানেলে render hook ([architecture](00-architecture.md#০১৫-pwa-ও-web-push)) |

## ১৪.৫ টেস্ট

`AdminDashboardWidgetsTest`, `StudentAttendanceOverviewWidgetTest`, `TeacherAttendanceOverviewWidgetTest`, `StaffAttendanceOverviewWidgetTest`, `IncomeExpenseOverviewWidgetTest`, `TeacherDashboardWidgetsTest`, `TeacherSubjectsOverviewTest`, `TeacherSalaryOverviewTest`, `TeacherAttendanceOverviewTest`, `TeacherLateArrivalsAndReportTest`, `TeacherExamClassListTest`, `TeacherExamClassTeacherTabsTest`, `TeacherEnterMarksRestrictionTest`, `TeacherFeeCollectionTest`, `TeacherFeeInvoiceCrudTest`, `ClassTeacherFeeManagementTest`, `ClassTeacherPromotionTest`, `TeacherMyProfileTest`, `ClassTeacherResetStudentPasswordTest`, `ClassTeacherManageStudentsTest`, `TeacherNoticesTest`, `MySalaryPageTest`, `StudentDashboardWidgetsTest`, `StudentAttendanceDashboardTest`, `StudentMyAttendanceRankingTest`, `StudentMyProfileTest`, `StudentNoticesTest`, `AcademicHistoryTest`, `ViewExamResultMarksDetailTest`, `StudentMarksheetDownloadTest`, `PanelLogoutRedirectTest`, `PwaInstallTest`, `FaqPagesTest`, `AdminFeatureSearchTest` (মেনু, place, how-to, synonym, guide পেজ, শিক্ষার্থী, miss log, permission), `TeacherFeatureSearchTest` (teacher মেনুর keyword, teacher URL, teacher guide-এর how-to ও পেজ, class teacher-এর শিক্ষার্থী, প্যানেল-ভিত্তিক miss log, spinner)।

## ১৪.৬ জানা সমস্যা ও সতর্কতা

1. ~~Teacher self-attendance-এ কোনো নিয়ন্ত্রণ নেই~~ - ঠিক করা হয়েছে, বিস্তারিত [Attendance ২.৪](features/02-attendance.md)।
2. ~~Admin dashboard widget-এ `canView()` নেই~~ - ঠিক করা হয়েছে: `FinanceOverviewWidget` ও `IncomeExpenseChartWidget` শুধু `view_account_transactions` থাকলে দেখায়; `PendingAlertsWidget`-এর প্রতিটা alert শুধু তার লিংকের পেজ (`Exam`, `LeaveApplication`, `StudentFeeInvoice`) দেখার অনুমতি থাকলে দেখায় (`DashboardWidgetPermissionTest`)।
3. Teacher `StudentAttendance` সব active class দেখায় (শুধু নিজের নয়); wrong-teacher notification দিয়ে নজরদারি।
4. Teacher Exams resource-এ permission নেই, শুধু class scope (পড়ানো class + class teacher-এর class)। Marks entry তবুও শুধু assigned subject-এ, অথবা `class_teacher_edit_all_marks` সহ class teacher-এর নিজের class-এ।
5. Student exam result পেজে পুরো class-এর নাম ও নম্বর দেখায় - privacy নীতির বিষয়, ইচ্ছাকৃত হলে নথিভুক্ত রাখুন।
