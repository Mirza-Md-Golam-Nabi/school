# ১৪. Class Routine - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/14-class-routine.md](../../user-guide/features/14-class-routine.md)

## সূচিপত্র

- [১৪.১ কোড ফাইল](#১৪১-কোড-ফাইল)
- [১৪.২ Database টেবিল](#১৪২-database-টেবিল)
- [১৪.৩ Permission ও রুটিন ইনচার্জ](#১৪৩-permission-ও-রুটিন-ইনচার্জ)
- [১৪.৪ সময়-সংঘর্ষের নিয়ম](#১৪৪-সময়-সংঘর্ষের-নিয়ম)
- [১৪.৫ ঘর সংরক্ষণ ও প্রকাশ](#১৪৫-ঘর-সংরক্ষণ-ও-প্রকাশ)
- [১৪.৫ক দিন কপি, অদলবদল, নতুন সেশন, সাপ্তাহিক পিরিয়ড](#১৪৫ক-দিন-কপি-অদলবদল-নতুন-সেশন-সাপ্তাহিক-পিরিয়ড)
- [১৪.৫খ শিক্ষক ও শিক্ষার্থীর নিজের রুটিন](#১৪৫খ-শিক্ষক-ও-শিক্ষার্থীর-নিজের-রুটিন)
- [১৪.৫গ রুম ও রুম-সংঘর্ষ](#১৪৫গ-রুম-ও-রুম-সংঘর্ষ)
- [১৪.৫ঘ Auto Fill](#১৪৫ঘ-auto-fill)
- [১৪.৫ঙ বদলি শিক্ষক](#১৪৫ঙ-বদলি-শিক্ষক)
- [১৪.৬ PDF](#১৪৬-pdf)
- [১৪.৭ টেস্ট](#১৪৭-টেস্ট)
- [১৪.৮ জানা সমস্যা ও পরিকল্পনা](#১৪৮-জানা-সমস্যা-ও-পরিকল্পনা)

---

## ১৪.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Admin resource | `app/Filament/Resources/RoutineSets/RoutineSetResource` (slug `class-routines`, group Academic Structure) - `Schemas/RoutineSetForm`, `Tables/RoutineSetsTable` |
| Pages | `Pages/ListRoutineSets` (header action `routineIncharges`), `CreateRoutineSet` (create-এর পরে grid-এ redirect), `EditRoutineSet`, `ManageRoutine` (`/{record}/routine` - grid, `?day=`, `?view=class|teacher`, action `editCell`, `publish`, `unpublish`, `downloadPdf`, method `swapCells` - drag & drop; **Routine Tools** `ActionGroup`-এ `copyDay`, `weeklyPeriods`, `classRooms`, `autoFill`, `clearAutoFill`, `substitutes` লিংক), `RoutineSubstitutesPage` (`/substitutes`, view `filament.shared.routine-substitutes`, action `assign`, `remove`) |
| Table row action | `RoutineSetsTable::copyToNewSessionAction()` - **Copy to New Session** (`ReplicateRoutineSetAction`, তারপর নতুন সেটের grid-এ redirect) |
| Grid view | `resources/views/filament/shared/class-routine-grid.blade.php` (দুই panel-এর একই view) |
| Teacher panel | `app/Filament/Teacher/Resources/RoutineSets/` - admin resource ও page-গুলো (`RoutineSubstitutesPage` সহ) extend করে, শুধু `$resource`, nav group `Academics` বদলায় |
| Actions | `app/Actions/Routine/SaveRoutineCellAction`, `PublishRoutineSetAction` (`handle` / `unpublish`), `SyncRoutineInchargesAction`, `BuildClassRoutinePdfAction`, `CopyRoutineDayAction`, `SwapRoutineCellsAction`, `ReplicateRoutineSetAction`, `SaveRoutineSubjectLoadsAction`, `SaveRoutineClassRoomsAction`, `AutoFillRoutineAction` (`handle` / `clear`), `AssignRoutineSubstituteAction` (`handle` / `remove`) |
| নিজের রুটিন | Teacher `app/Filament/Teacher/Pages/MyRoutine` (Academics / 2, view `filament.teacher.pages.my-routine`), Student `app/Filament/Student/Pages/ClassRoutine` (view `filament.student.pages.class-routine`), `OwnRoutinePdfController` (`teacher`, `student`) |
| Support | `app/Support/Routine/TeacherRoutineSchedule` (clash, busy teacher, load), `RoutineCellOptions` (group / subject / teacher dropdown, auto teacher), `RoutineRows` (grid-এর সারি), `RoutineDays` (শনিবার-প্রথম সপ্তাহ, ডিফল্ট কার্যদিবস), `RoutineSubjectProgress` (বিষয়ের সাপ্তাহিক পিরিয়ড), `OwnRoutine` (শিক্ষক / শিক্ষার্থীর প্রকাশিত রুটিন), `RoutineSubstitutes` (অনুপস্থিত শিক্ষকের পিরিয়ড, ফাঁকা শিক্ষক, ছুটি, দিনের বদলি) |
| Controller ও route | `ClassRoutinePdfController` - `GET /class-routines/{routineSet}/pdf/{type}` (`class-routines.pdf`, `type` = `class` / `teacher` / `master`, `?language=bn`, middleware `auth`, `can:view_class_routines`); `OwnRoutinePdfController` - `GET /my-routine/{routineSet}/pdf` (`class-routines.teacher.pdf`) ও `GET /my-class-routine/pdf` (`class-routines.student.pdf`), middleware `auth`, `throttle:30,1`, যাচাই controller-এ |
| PDF view | `resources/views/documents/class-routine.blade.php` |
| Models | `RoutineSet`, `RoutinePeriod`, `RoutineEntry` (factory তিনটারই), `RoutineSubjectLoad`, `RoutineSubstitution` |
| Enum | `App\Enums\Permissions\RoutinePermission` (`PermissionRegistry`-তে group "Class Routine") |
| Migrations | `2026_12_25_010444_create_class_routine_tables`, `2026_12_25_010445_grant_class_routine_permissions_to_admin_role`, `2026_12_25_014250_create_routine_subject_loads_table`, `2026_12_25_015714_add_rooms_and_auto_fill_to_routines`, `2026_12_25_015718_create_routine_substitutions_table` |
| Feature search | `AdminFeatureKeywords` ও `TeacherFeatureKeywords`-এ `RoutineSetResource`, teacher-এ `MyRoutine` |

## ১৪.২ Database টেবিল

| টেবিল | কলাম | নোট |
|---|---|---|
| `routine_sets` | `name`, `session_year`, `working_days` (json, `WeekDay` মান), `class_rooms` (json, row key => রুম, nullable), `max_teacher_periods_per_day` (nullable, ডিফল্ট ৬), `is_active`, `published_at` | এক রুটিন = এক সেট (যেমন প্রাইমারি / সেকেন্ডারি) |
| `routine_set_classes` | `routine_set_id`, `class_id` (unique জোড়া) | `RoutineSet::classes()` - `classes.order` অনুযায়ী |
| `routine_periods` | `routine_set_id`, `sort_order`, `name`, `start_time`, `end_time`, `is_break` | প্রতিটি সেটের নিজস্ব সময় (শিফট আলাদা হতে পারে) |
| `routine_subject_loads` | `class_id`, `subject_id` (unique জোড়া), `periods_per_week` | ক্লাসভিত্তিক - সব সেকশন ও সব সেশনের রুটিনে একই |
| `routine_entries` | `routine_set_id`, `routine_period_id`, `day`, `class_id`, `section_id?`, `group_id?`, `subject_id?`, `teacher_id?` (→ `teacher_profiles`), `room?` (string 50), `is_auto` (bool) | এক ঘর = (period, day, class, section)। `group_id` null = পুরো ক্লাস; গ্রুপভিত্তিক হলে এক ঘরে একাধিক row। `room` null = ক্লাসের রুম (`effectiveRoom()`)। `is_auto` = Auto Fill বসিয়েছে |
| `routine_substitutions` | `date`, `routine_entry_id` (cascade), `absent_teacher_id?` (null on delete), `substitute_teacher_id`, `note?`, `assigned_by?` (→ `users`) | unique (`date`, `routine_entry_id`) - এক দিনে এক পিরিয়ডের একজন বদলি |

Period মুছলে তার entry cascade-এ মুছে যায়; class / section মুছলেও। Subject / teacher / group মুছলে কলাম null হয়।

Grid-এর সারি (`RoutineRows::for`): সেটের প্রতিটি ক্লাস; `has_section` হলে প্রতিটি **active** সেকশন আলাদা সারি (নাম অনুযায়ী), না হলে ক্লাসের এক সারি (`section_id` null)। Row key `"{class_id}-{section_id|0}"`।

## ১৪.৩ Permission ও রুটিন ইনচার্জ

| Permission | কাজ |
|---|---|
| `view_class_routines` | resource-এর `viewAny` / `view`, grid দেখা, PDF route, বদলি পাতা দেখা |
| `manage_class_routines` | বাকি সব resource action (create / edit / delete), grid-এর `editCell`, `publish`, `unpublish`, `Periods & Classes`, Routine Tools-এর সব action, বদলি পাতার `assign` / `remove` |
| `assign_routine_incharges` | List page-এর **Routine In-charges** action ও শিরোনামের নিচে ইনচার্জদের নাম ব্যাজে (`ListRoutineSets::getSubheading()`, view `filament.shared.routine-incharge-badges`), ব্যাজের ক্রসে `removeRoutineIncharge` action (`SyncRoutineInchargesAction::remove()`) |

`RoutineSetResource::getAuthorizationResponse()` এক জায়গায় map করে: `viewAny` / `view` → `canViewRoutines()` (view **বা** manage), বাকি সব → `canManage()`। Migration admin role-কে তিনটাই দেয় এবং acting_admin sync করে। Teacher role কিছু পায় না।

**রুটিন ইনচার্জ** = যে শিক্ষকের user-এ `view_class_routines` ও `manage_class_routines` **direct permission** (`model_has_permissions`) আছে। `SyncRoutineInchargesAction::handle($teacherProfileIds)` বাছাই করাদের দেয়, আগে যাদের direct permission ছিল কিন্তু তালিকায় নেই তাদের থেকে কেড়ে নেয়; role-এর permission ছোঁয় না। `current()` = যাদের direct `manage_class_routines` আছে। Teacher panel-এর resource একই permission দেখে, তাই অন্য শিক্ষকের sidebar-এ মেনু আসে না।

## ১৪.৪ সময়-সংঘর্ষের নিয়ম

`TeacherRoutineSchedule::for($routineSet)`:

- **Related sets** = এই সেট নিজে + একই `session_year`-এর সব `is_active` সেট। এর বাইরে (inactive / অন্য সেশন) কিছু দেখা হয় না। Inactive সেট নিজে খুললে তার নিজের entry active সেটগুলোর সাথে মেলানো হয়।
- **Clash** = একই `teacher_id`, একই `day`, আর `RoutinePeriod::overlaps()` - `start < other.end && other.start < end` (মিনিটে)। পিরিয়ড নম্বর দেখা হয় না। শেষ ও শুরু একই মিনিটে হলে clash নয়।
- `clashes()` → এই সেটের entry id => অন্য entry-গুলো (অন্য সেটেরও)। `roomClashes()` একই কাজ রুম দিয়ে ([১৪.৫গ](#১৪৫গ-রুম-ও-রুম-সংঘর্ষ)); `allClashes()` দুটো মেলায় - grid-এর লাল ঘর, দিনের ট্যাবের badge, `SaveRoutineCellAction` / `SwapRoutineCellsAction`-এর ফেরত। উপরের তালিকা (`clashLines`) দুটো আলাদা লাইনে দেখায়; `PublishRoutineSetAction` দুটোই আটকায়।
- `busyTeachersAt($period, $day, $ignoredEntryIds)` → teacher id => "Class 6 - A (Science) - Primary Routine, 10:00 - 10:40"; edit modal-এর teacher dropdown-এ "ব্যস্ত: ..." ও helper text। নিজের ঘরের entry বাদ দেওয়া হয়।
- `teacherLoads()` → এই সেটের প্রতিটি শিক্ষকের দিনভিত্তিক পিরিয়ড সংখ্যা (related সব সেট মিলিয়ে; একই set + period একবার গোনা)। `max_teacher_periods_per_day` ছাড়ালে grid-এর Teacher Load টেবিলে হলুদ।

সব entry এক query-তে load হয় (`with(period, class, section, group, subject, routineSet, teacher.user)`), তারপর collection-এ হিসাব - স্কুলের আকারে (কয়েক হাজার entry) যথেষ্ট।

## ১৪.৫ ঘর সংরক্ষণ ও প্রকাশ

`SaveRoutineCellAction::handle($set, $period, $day, $class, $section, $rows)`:

1. ঘরটি সেটের কিনা যাচাই: period এই সেটের, day `working_days`-এ, class সেটে, section এই class-এর - না হলে `ValidationException`।
2. খালি row (subject ও teacher দুটোই নেই) বাদ। Break period-এ row থাকলে error।
3. গ্রুপ: একটাই row ও group null হলে ঠিক; না হলে প্রতিটি row-এ আলাদা ও ক্লাসের group লাগবে।
4. Transaction-এ ঘরের পুরনো entry মুছে নতুন বানায়। কোনো row না থাকলে ঘর খালি।
5. Clash থাকলেও সংরক্ষণ হয়; ফেরত দেয় নতুন entry-গুলোর clash (page হলুদ persistent notification দেখায়)।

Teacher auto-fill (`RoutineCellOptions::suggestedTeacherId`): `teacher_subjects`-এ class + subject + সেটের `session_year`, আর section মিলে বা section null - section-এর শিক্ষক আগে। Teacher dropdown দুই group-এ: "এই বিষয়ের শিক্ষক" ও "অন্যান্য শিক্ষক" (active শিক্ষক, আর busy কেউ inactive হলে সেও)। Subject option `Classes::subjectsForGroup()` থেকে।

`PublishRoutineSetAction::handle()` - clash থাকলে বা কোনো entry না থাকলে `ValidationException`, না হলে `published_at = now()`। `unpublish()` null করে। প্রকাশিত হলে শিক্ষক / শিক্ষার্থী নিজের প্যানেলে দেখে ([১৪.৫খ](#১৪৫খ-শিক্ষক-ও-শিক্ষার্থীর-নিজের-রুটিন))।

Form-এ `RoutineSetForm::overlapMessage()` periods repeater-এর rule - দুটো period-এর সময় মিললে সংরক্ষণ হয় না। `level_shortcut` (dehydrated নয়) বাছলে সেই `ClassLevel`-এর active ক্লাসগুলো `classes` CheckboxList-এ বসে। `working_days` ডিফল্ট `RoutineDays::defaultWorkingDays()` (`weekend_days` setting বাদে)।

## ১৪.৫ক দিন কপি, অদলবদল, নতুন সেশন, সাপ্তাহিক পিরিয়ড

- `CopyRoutineDayAction::handle($set, $sourceDay, $targetDays, $replaceExisting)` - target day কার্যদিবস ও source থেকে আলাদা হতে হবে (না হলে `ValidationException`)। `replaceExisting` হলে target day-এর সব entry মুছে কপি; না হলে শুধু যে ঘর (period + class + section) খালি সেখানে কপি। কয়টি entry কপি হলো ফেরত দেয়।
- `SwapRoutineCellsAction::handle($set, $day, $class, $section, $first, $second)` - দুই ঘরের entry-গুলোর `routine_period_id` অদলবদল; break period বা অন্য সেটের period হলে error; সরে যাওয়া entry-গুলোর clash ফেরত দেয়। Grid-এ Alpine `dragstart` / `drop` (শুধু একই row key) → `$wire.swapCells(rowKey, from, to)`।
- `ReplicateRoutineSetAction::handle($source, $name, $sessionYear, $deactivateSource)` - নতুন সেট (draft, active), একই classes / working days / max, period কপি (পুরনো → নতুন id map), সব entry কপি; চাইলে পুরনোটা `is_active = false`।
- `SaveRoutineSubjectLoadsAction::handle($class, [subject_id => count])` - ০ / খালি হলে row মুছে, নইলে `updateOrCreate` (সর্বোচ্চ ৬০)। Grid-এর **Weekly Periods** modal-এ class বাছলে `RoutineCellOptions::allSubjects()` (সব গ্রুপের বিষয়) অনুযায়ী `loads.{subject_id}` ঘর।
- `RoutineSubjectProgress::for($set)` → row key => subject id => `{name, placed, required}`; placed = এই সেটে সেই row-এর (যেকোনো group) entry সংখ্যা। Cell modal-এর Subject helper text ("এই সপ্তাহে ৪/৬টি পিরিয়ড") ও grid-এর Weekly Periods অংশ (কম লাল, সমান সবুজ, বেশি হলুদ)।
- Teacher view (`viewMode = teacher`) - `teacherRows` (এই সেটের শিক্ষক, নাম অনুযায়ী) ও `teacherCells` (নির্বাচিত দিন, teacher → period); খালি ঘরে "Free"; read-only।

## ১৪.৫খ শিক্ষক ও শিক্ষার্থীর নিজের রুটিন

শুধু `is_active` **এবং** `published_at` আছে এমন সেট দেখায় (`OwnRoutine`)। কোনো permission লাগে না।

- `OwnRoutine::teacherWeek($teacher)` - সব প্রকাশিত সেটের entry, দিন (শনিবার-প্রথম) অনুযায়ী, তারপর `period->startMinute()` অনুযায়ী - আলাদা শিফটের রুটিন সময়ের ক্রমে মেশে। `MyRoutine` page-এ "Today" অংশ (`now()->englishDayOfWeek`) ও সপ্তাহের টেবিল; প্রতিটি সেটের PDF বাটন (`teacherRoutineSets()`)।
- `OwnRoutine::studentRoutineSet($student)` - শিক্ষার্থীর `current_class_id` আছে এমন প্রকাশিত active সেট (বড় `session_year`, তারপর নতুন `published_at` আগে)। `isForStudent()` = একই class, entry-র section null বা শিক্ষার্থীর section, group null বা শিক্ষার্থীর group। `ClassRoutine` page-এ দিন × পিরিয়ড গ্রিড।
- PDF: `BuildClassRoutinePdfAction::handle(..., onlyTeacherId:)` (teacher type, শুধু সেই শিক্ষকের entry) ও `onlyStudent:` (class type, `OwnRoutine::isStudentRow()` অনুযায়ী শুধু নিজের row, entry `isForStudent` দিয়ে ছাঁকা)। `OwnRoutinePdfController::teacher` - সেটটি শিক্ষকের প্রকাশিত সেটগুলোর মধ্যে না থাকলে 403; `student` - প্রকাশিত রুটিন না থাকলে 404।

## ১৪.৫গ রুম ও রুম-সংঘর্ষ

- `RoutineEntry::effectiveRoom()` = entry-র নিজের `room`, না থাকলে `RoutineSet::classRoom($classId, $sectionId)` (`class_rooms[row key]`)। Grid ঘরে, PDF-এ ("Room: ...") ও clash-এ এটাই।
- `TeacherRoutineSchedule::roomEntries()` = related সেটের যেসব entry-র effective room আছে; `roomClashes()` = একই `roomKey()` (lowercase, ফাঁকা জায়গা এক) + একই দিন + সময় overlap। একই সেট + class + section-এর entry-গুলো (একই ঘরের গ্রুপ) পরস্পর clash নয়।
- `SaveRoutineClassRoomsAction::handle($set, [rowKey => room])` - সেটের row key ছাড়া বাকি বাদ, trim, ৫০ অক্ষর, খালি বাদ; কিছু না থাকলে `class_rooms = null`। Grid-এর `classRooms` action (প্রতি row একটি `rooms.{rowKey}` TextInput)।
- `SaveRoutineCellAction` row-এ `room` নেয়; cell modal-এ placeholder ক্লাসের রুম। `ReplicateRoutineSetAction` `class_rooms` কপি করে।

## ১৪.৫ঘ Auto Fill

`AutoFillRoutineAction::handle($set)` → `{placed, problems}`:

1. Demand: প্রতি row × `routine_subject_loads` বিষয়, বাকি = `periods_per_week` - এই সেটে সেই row-এ বসানো। Teacher = `RoutineCellOptions::suggestedTeacherId()`। শিক্ষক না থাকলে, বা `has_group` ক্লাসে বিষয়টি পুরো ক্লাসের (`class_group_subjects.group_id` null) না হলে problem-এ যায়।
2. বেশি পিরিয়ডের শিক্ষক আগে, তারপর round-robin (সব বিষয়ের ১ম, তারপর ২য় ...)।
3. প্রতি unit-এর জন্য row-এর খালি non-break ঘর, যেখানে শিক্ষক related সব সেটে ও এই run-এ ফাঁকা এবং দিনের `max_teacher_periods_per_day`-এর নিচে; score = (সেদিন সেই বিষয়ের সংখ্যা, row-এর সেদিনের পূরণ, শিক্ষকের সেদিনের load, দিনের ক্রম, পিরিয়ডের ক্রম) - সবচেয়ে কম জেতে।
4. Transaction-এ `is_auto = true` entry তৈরি। না বসানো unit row + বিষয় অনুযায়ী গুনে problem-এ।

`clear($set)` = `is_auto` entry মুছে দেয়। হাতে সংরক্ষণ (`SaveRoutineCellAction` নতুন entry বানায়), `CopyRoutineDayAction`, `SwapRoutineCellsAction` ও `ReplicateRoutineSetAction` `is_auto = false` করে - তাই হাতে ছোঁয়া ঘর clear-এ মোছে না।

## ১৪.৫ঙ বদলি শিক্ষক

- `RoutineSubstitutes::periodsOf($teacher, $date)` = `OwnRoutine::teacherWeek()`-এর সেই দিনের entry (শুধু প্রকাশিত active সেট)।
- `onLeave($date)` = `leave_applications`-এ `applicant_type` = TeacherProfile morph, `Approved`, তারিখ `from_date`-`to_date`-এর মধ্যে।
- `freeTeachersFor($entry, $date)` = active শিক্ষক বাদে: ওই সময় related সেটে busy (`busyTeachersAt`), ওই দিনে overlap করা অন্য পিরিয়ডে বদলি, ছুটিতে, entry-র নিজের শিক্ষক। `RoutineCellOptions::subjectTeachersFirst()` দিয়ে "এই বিষয়ের শিক্ষক" (class + subject + session-এর `teacher_subjects`) আগে; সেদিনের load কম আগে।
- `AssignRoutineSubstituteAction::handle($date, $entry, $substitute, $note, $assignedBy)` - entry প্রকাশিত active সেটের ও তারিখের weekday-এর না হলে, বা substitute `freeTeachersFor`-এ না থাকলে `ValidationException`; `updateOrCreate` (date + entry) এবং substitute-এর user-কে Filament database notification। `remove()` মুছে দেয়।
- `on($date)` (entry id অনুযায়ী) ও `takenBy($teacher, $date)` - বদলি পাতা ও teacher `MyRoutine`-এর "আজ আপনার বদলি ক্লাস" / "বদলি: ..."।
- Page: `RoutineSubstitutesPage` - form (`data.date`, `data.teacher_id`, live), computed `periods` / `substitutions`; `mount`-এ `canViewRoutines()` না হলে 403; `assign` / `remove` শুধু `canManage()`।

## ১৪.৬ PDF

`BuildClassRoutinePdfAction::handle($set, $type, $language)` - mPDF, A4 landscape, `DocumentLocale::using()`:

| type | পাতা | সারি | ঘরে |
|---|---|---|---|
| `class` | প্রতি `RoutineRows` সারি | দিন | (group:) subject, teacher, room |
| `teacher` | প্রতি শিক্ষক (নাম অনুযায়ী) | দিন | class - section (group), subject, room |
| `master` | প্রতি দিন | class / section | (group:) subject, teacher, room |

Teacher-wise PDF শুধু এই সেটের entry দেখায় (একজন শিক্ষক অন্য সেটেও থাকলে সেটা সেই সেটের PDF-এ)। নতুন অনুবাদ key `lang/bn.json`-এ: "Class Routine", "Teacher-wise Routine", "Master Routine", "Room", "No periods have been filled in yet.", সাত দিনের নাম।

## ১৪.৭ টেস্ট

`tests/Feature/ClassRoutineTest.php` - list page-এ ইনচার্জদের নাম (শুধু assign permission থাকলে), ব্যাজের ক্রস দিয়ে একজনকে বাদ, পিরিয়ড নম্বর আলাদা হলেও সময় মিলে clash, back-to-back ও অন্য শিক্ষক clash নয়, inactive / অন্য সেশন বাদ, busy teacher ও load, ঘর সংরক্ষণ / বদল / খালি, clash থাকলেও সংরক্ষণ, গ্রুপের নিয়ম, break / ছুটির দিন / সেটের বাইরের ক্লাস refuse, clash থাকলে publish বন্ধ, section-শিক্ষক আগে auto-fill, row তৈরি, শনিবার-প্রথম দিন, period overlap rule, admin panel থেকে create ও level shortcut, grid-এর `editCell` auto teacher সহ, grid-এ clash তালিকা, শুধু-view user, রুটিন ইনচার্জ দেওয়া / কেড়ে নেওয়া, teacher panel access, তিন ধরনের PDF ও permission ছাড়া 403; ধাপ ২: দিন কপি (খালি ঘর / replace), অদলবদল (action ও grid-এর drag), নতুন সেশনে কপি (action ও list-এর row action), সাপ্তাহিক পিরিয়ডের হিসাব ও grid থেকে সংরক্ষণ, teacher view, শিক্ষকের My Routine (শুধু প্রকাশিত, সময়ের ক্রমে, PDF 403), শিক্ষার্থীর Class Routine (নিজের section ও group, PDF, অপ্রকাশিত হলে 404), edit page; ধাপ ৩: রুম-সংঘর্ষ (cell ও class room, case / space, একই ক্লাসের গ্রুপ নয়, publish বন্ধ), grid থেকে cell room ও Rooms, Auto Fill (সংঘর্ষ ছাড়া, দিনে ছড়ানো, হাতের ঘর অক্ষত, শিক্ষক নেই এমন বিষয় problem, clear শুধু auto) ও grid থেকে, বদলি - শুধু ফাঁকা শিক্ষক (busy / ছুটি / নিজে বাদ, বিষয়-শিক্ষক আগে), assign + notification + busy refuse + remove, বদলি পাতা থেকে assign ও My Routine-এ দেখা, শুধু-view user assign পারে না ও permission ছাড়া 403।

## ১৪.৮ জানা সমস্যা ও পরিকল্পনা

- Auto Fill greedy - সব বিষয় বসানোর নিশ্চয়তা নেই (backtracking নেই); গ্রুপের বিষয় বসায় না। না বসানোগুলো problem-এ জানায়।
- বদলি শুধু শিক্ষকের রুটিন সময় দেখে - শিক্ষকের নিজের হাজিরা (attendance) দেখে না; ছুটি মানে শুধু অনুমোদিত `leave_applications`।
- দুই সেকশন একসাথে বসিয়ে একজন শিক্ষকের একটা ক্লাস (combined class) এখন clash হিসেবে দেখায়।
- কলেজ ক্লাসের সেশন জুলাই থেকে হওয়ায় একই সময়ে চলা স্কুল ও কলেজ রুটিনের `session_year` আলাদা হলে তাদের মধ্যে clash ধরা পড়ে না - দুই রুটিনে একই `session_year` দিন।
