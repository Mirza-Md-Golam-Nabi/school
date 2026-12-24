# ১৪. Class Routine - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/14-class-routine.md](../../user-guide/features/14-class-routine.md)

## সূচিপত্র

- [১৪.১ কোড ফাইল](#১৪১-কোড-ফাইল)
- [১৪.২ Database টেবিল](#১৪২-database-টেবিল)
- [১৪.৩ Permission ও রুটিন ইনচার্জ](#১৪৩-permission-ও-রুটিন-ইনচার্জ)
- [১৪.৪ সময়-সংঘর্ষের নিয়ম](#১৪৪-সময়-সংঘর্ষের-নিয়ম)
- [১৪.৫ ঘর সংরক্ষণ ও প্রকাশ](#১৪৫-ঘর-সংরক্ষণ-ও-প্রকাশ)
- [১৪.৬ PDF](#১৪৬-pdf)
- [১৪.৭ টেস্ট](#১৪৭-টেস্ট)
- [১৪.৮ জানা সমস্যা ও পরিকল্পনা](#১৪৮-জানা-সমস্যা-ও-পরিকল্পনা)

---

## ১৪.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Admin resource | `app/Filament/Resources/RoutineSets/RoutineSetResource` (slug `class-routines`, group Academic Structure) - `Schemas/RoutineSetForm`, `Tables/RoutineSetsTable` |
| Pages | `Pages/ListRoutineSets` (header action `routineIncharges`), `CreateRoutineSet` (create-এর পরে grid-এ redirect), `EditRoutineSet`, `ManageRoutine` (`/{record}/routine` - grid, action `editCell`, `publish`, `unpublish`, `downloadPdf`) |
| Grid view | `resources/views/filament/shared/class-routine-grid.blade.php` (দুই panel-এর একই view) |
| Teacher panel | `app/Filament/Teacher/Resources/RoutineSets/` - admin resource ও page-গুলো extend করে, শুধু `$resource`, nav group `Academics` বদলায় |
| Actions | `app/Actions/Routine/SaveRoutineCellAction`, `PublishRoutineSetAction` (`handle` / `unpublish`), `SyncRoutineInchargesAction`, `BuildClassRoutinePdfAction` |
| Support | `app/Support/Routine/TeacherRoutineSchedule` (clash, busy teacher, load), `RoutineCellOptions` (group / subject / teacher dropdown, auto teacher), `RoutineRows` (grid-এর সারি), `RoutineDays` (শনিবার-প্রথম সপ্তাহ, ডিফল্ট কার্যদিবস) |
| Controller ও route | `ClassRoutinePdfController` - `GET /class-routines/{routineSet}/pdf/{type}` (`class-routines.pdf`, `type` = `class` / `teacher` / `master`, `?language=bn`, middleware `auth`, `can:view_class_routines`) |
| PDF view | `resources/views/documents/class-routine.blade.php` |
| Models | `RoutineSet`, `RoutinePeriod`, `RoutineEntry` (factory তিনটারই) |
| Enum | `App\Enums\Permissions\RoutinePermission` (`PermissionRegistry`-তে group "Class Routine") |
| Migrations | `2026_12_25_010444_create_class_routine_tables`, `2026_12_25_010445_grant_class_routine_permissions_to_admin_role` |
| Feature search | `AdminFeatureKeywords` ও `TeacherFeatureKeywords`-এ `RoutineSetResource` |

## ১৪.২ Database টেবিল

| টেবিল | কলাম | নোট |
|---|---|---|
| `routine_sets` | `name`, `session_year`, `working_days` (json, `WeekDay` মান), `max_teacher_periods_per_day` (nullable, ডিফল্ট ৬), `is_active`, `published_at` | এক রুটিন = এক সেট (যেমন প্রাইমারি / সেকেন্ডারি) |
| `routine_set_classes` | `routine_set_id`, `class_id` (unique জোড়া) | `RoutineSet::classes()` - `classes.order` অনুযায়ী |
| `routine_periods` | `routine_set_id`, `sort_order`, `name`, `start_time`, `end_time`, `is_break` | প্রতিটি সেটের নিজস্ব সময় (শিফট আলাদা হতে পারে) |
| `routine_entries` | `routine_set_id`, `routine_period_id`, `day`, `class_id`, `section_id?`, `group_id?`, `subject_id?`, `teacher_id?` (→ `teacher_profiles`), `room?` | এক ঘর = (period, day, class, section)। `group_id` null = পুরো ক্লাস; গ্রুপভিত্তিক হলে এক ঘরে একাধিক row। `room` এখনো UI-তে নেই |

Period মুছলে তার entry cascade-এ মুছে যায়; class / section মুছলেও। Subject / teacher / group মুছলে কলাম null হয়।

Grid-এর সারি (`RoutineRows::for`): সেটের প্রতিটি ক্লাস; `has_section` হলে প্রতিটি **active** সেকশন আলাদা সারি (নাম অনুযায়ী), না হলে ক্লাসের এক সারি (`section_id` null)। Row key `"{class_id}-{section_id|0}"`।

## ১৪.৩ Permission ও রুটিন ইনচার্জ

| Permission | কাজ |
|---|---|
| `view_class_routines` | resource-এর `viewAny` / `view`, grid দেখা, PDF route |
| `manage_class_routines` | বাকি সব resource action (create / edit / delete), grid-এর `editCell`, `publish`, `unpublish`, `Periods & Classes` |
| `assign_routine_incharges` | List page-এর **Routine In-charges** action |

`RoutineSetResource::getAuthorizationResponse()` এক জায়গায় map করে: `viewAny` / `view` → `canViewRoutines()` (view **বা** manage), বাকি সব → `canManage()`। Migration admin role-কে তিনটাই দেয় এবং acting_admin sync করে। Teacher role কিছু পায় না।

**রুটিন ইনচার্জ** = যে শিক্ষকের user-এ `view_class_routines` ও `manage_class_routines` **direct permission** (`model_has_permissions`) আছে। `SyncRoutineInchargesAction::handle($teacherProfileIds)` বাছাই করাদের দেয়, আগে যাদের direct permission ছিল কিন্তু তালিকায় নেই তাদের থেকে কেড়ে নেয়; role-এর permission ছোঁয় না। `current()` = যাদের direct `manage_class_routines` আছে। Teacher panel-এর resource একই permission দেখে, তাই অন্য শিক্ষকের sidebar-এ মেনু আসে না।

## ১৪.৪ সময়-সংঘর্ষের নিয়ম

`TeacherRoutineSchedule::for($routineSet)`:

- **Related sets** = এই সেট নিজে + একই `session_year`-এর সব `is_active` সেট। এর বাইরে (inactive / অন্য সেশন) কিছু দেখা হয় না। Inactive সেট নিজে খুললে তার নিজের entry active সেটগুলোর সাথে মেলানো হয়।
- **Clash** = একই `teacher_id`, একই `day`, আর `RoutinePeriod::overlaps()` - `start < other.end && other.start < end` (মিনিটে)। পিরিয়ড নম্বর দেখা হয় না। শেষ ও শুরু একই মিনিটে হলে clash নয়।
- `clashes()` → এই সেটের entry id => অন্য entry-গুলো (অন্য সেটেরও)। Grid-এ লাল ঘর, উপরের তালিকা, দিনের ট্যাবের badge আর `PublishRoutineSetAction` এটাই ব্যবহার করে।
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

`PublishRoutineSetAction::handle()` - clash থাকলে বা কোনো entry না থাকলে `ValidationException`, না হলে `published_at = now()`। `unpublish()` null করে। প্রকাশের প্রভাব (শিক্ষক / ছাত্রের দেখা) পরের ধাপে।

Form-এ `RoutineSetForm::overlapMessage()` periods repeater-এর rule - দুটো period-এর সময় মিললে সংরক্ষণ হয় না। `level_shortcut` (dehydrated নয়) বাছলে সেই `ClassLevel`-এর active ক্লাসগুলো `classes` CheckboxList-এ বসে। `working_days` ডিফল্ট `RoutineDays::defaultWorkingDays()` (`weekend_days` setting বাদে)।

## ১৪.৬ PDF

`BuildClassRoutinePdfAction::handle($set, $type, $language)` - mPDF, A4 landscape, `DocumentLocale::using()`:

| type | পাতা | সারি | ঘরে |
|---|---|---|---|
| `class` | প্রতি `RoutineRows` সারি | দিন | (group:) subject, teacher |
| `teacher` | প্রতি শিক্ষক (নাম অনুযায়ী) | দিন | class - section (group), subject |
| `master` | প্রতি দিন | class / section | (group:) subject, teacher |

Teacher-wise PDF শুধু এই সেটের entry দেখায় (একজন শিক্ষক অন্য সেটেও থাকলে সেটা সেই সেটের PDF-এ)। নতুন অনুবাদ key `lang/bn.json`-এ: "Class Routine", "Teacher-wise Routine", "Master Routine", "No periods have been filled in yet.", সাত দিনের নাম।

## ১৪.৭ টেস্ট

`tests/Feature/ClassRoutineTest.php` - পিরিয়ড নম্বর আলাদা হলেও সময় মিলে clash, back-to-back ও অন্য শিক্ষক clash নয়, inactive / অন্য সেশন বাদ, busy teacher ও load, ঘর সংরক্ষণ / বদল / খালি, clash থাকলেও সংরক্ষণ, গ্রুপের নিয়ম, break / ছুটির দিন / সেটের বাইরের ক্লাস refuse, clash থাকলে publish বন্ধ, section-শিক্ষক আগে auto-fill, row তৈরি, শনিবার-প্রথম দিন, period overlap rule, admin panel থেকে create ও level shortcut, grid-এর `editCell` auto teacher সহ, grid-এ clash তালিকা, শুধু-view user, রুটিন ইনচার্জ দেওয়া / কেড়ে নেওয়া, teacher panel access, তিন ধরনের PDF ও permission ছাড়া 403।

## ১৪.৮ জানা সমস্যা ও পরিকল্পনা

- পরের ধাপ (২): শিক্ষক ভিউ, দিন কপি ও ঘর অদলবদল, বিষয়ভিত্তিক সাপ্তাহিক পিরিয়ড সংখ্যা, teacher panel-এ "আমার রুটিন" ও student panel-এ ক্লাস রুটিন (শুধু প্রকাশিত)।
- ধাপ ৩: স্বয়ংক্রিয় রুটিন তৈরি, রুম সংঘর্ষ (`room` কলাম আছে), বদলি শিক্ষক।
- দুই সেকশন একসাথে বসিয়ে একজন শিক্ষকের একটা ক্লাস (combined class) এখন clash হিসেবে দেখায়।
- কলেজ ক্লাসের সেশন জুলাই থেকে হওয়ায় একই সময়ে চলা স্কুল ও কলেজ রুটিনের `session_year` আলাদা হলে তাদের মধ্যে clash ধরা পড়ে না - দুই রুটিনে একই `session_year` দিন।
