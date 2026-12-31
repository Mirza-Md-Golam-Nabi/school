# ২. Attendance - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/02-attendance.md](../../user-guide/features/02-attendance.md)

## সূচিপত্র

- [২.১ কোড ফাইল](#২১-কোড-ফাইল)
- [২.২ Database টেবিল](#২২-database-টেবিল)
- [২.৩ Permission](#২৩-permission)
- [২.৪ Manual attendance](#২৪-manual-attendance)
- [২.৫ AttendanceSetting ও late নিয়ম](#২৫-attendancesetting-ও-late-নিয়ম)
- [২.৬ Working days](#২৬-working-days)
- [২.৭ Device pipeline (ZKTeco)](#২৭-device-pipeline-zkteco)
- [২.৮ Device API](#২৮-device-api)
- [২.৯ Enrollment lifecycle](#২৯-enrollment-lifecycle)
- [২.১০ Auto absent](#২১০-auto-absent)
- [২.১১ Exam attendance totals](#২১১-exam-attendance-totals)
- [২.১২ Notification ও SMS](#২১২-notification-ও-sms)
- [২.১৩ Laptop sync agent](#২১৩-laptop-sync-agent)
- [২.১৪ টেস্ট](#২১৪-টেস্ট)
- [২.১৫ জানা সমস্যা ও সতর্কতা](#২১৫-জানা-সমস্যা-ও-সতর্কতা)

---

## ২.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Pages | `app/Filament/Pages/` - `StudentAttendance` (class card), `MarkStudentAttendance` (`?classId=&date=`), `StudentAttendanceDetail` (`?studentId=&from=&to=`), `StudentAttendanceHistory` (`?classId=&from=&to=`), `TeacherAttendance`, `TeacherAttendanceDetail`, `TeacherAttendanceHistory`, `StaffAttendance`, `StaffAttendanceHistory`, `StudentAttendanceRanking`, `ClassAttendanceRanking` (`?classId=`), `ExamAttendanceTotals` (`?examId=`), `LateArrivalsReport`, `ManageAttendanceSettings`, `AttendanceModificationDetails` (`?batch=`) |
| Views | `resources/views/filament/pages/{student-attendance,mark-student-attendance,teacher-attendance,staff-attendance,...}.blade.php`, `filament/shared/exam-attendance-totals.blade.php` |
| Concerns | `HasAttendancePagePermission`, `ManagesClassAttendance` (admin ও teacher marking শেয়ার করে), `LinksAttendancePages` (`attendancePageUrl()`, teacher page শুধু `attendancePanelId()` বদলায়), `ListsLateArrivals`, `DownloadsClassAttendanceReports`, `ManagesExamAttendanceTotals`; teacher প্যানেলে `Teacher/Concerns/ForClassTeachersOnly`, `ListsOwnClassLateArrivals` |
| Device resource | `app/Filament/Resources/AttendanceDevices/` - `AttendanceDeviceForm`, `AttendanceDevicesTable`, `CreateAttendanceDevice` (token), `RelationManagers/DeviceUsersRelationManager`, `Actions/CardNumberActions` (কার্ড Excel মেনু ও PDF বাটন - List পেজ ও `DeviceUsersRelationManager` দুটোতেই) |
| Actions (`app/Actions/Attendance/`) | `SaveClassAttendanceAction`, `IngestDevicePunchesAction`, `ProcessAttendancePunchesAction`, `MarkAbsentForDateAction`, `EnrollPersonOnDevicesAction`, `AssignDeviceEnrollIdsAction`, `SaveCardNumbersAction`, `BuildCardRosterAction`, `BuildCardNumberSpreadsheetAction`, `ImportCardNumbersAction`, `BuildCardListPdfAction`, `ApplyProfileStatusToEnrollmentsAction`, `BuildDeviceSyncPlanAction`, `ApplyDeviceSyncReportAction`, `ResolveStudentAttendanceTotals`, `SaveExamAttendanceSummariesAction` |
| Report actions | `BuildClassAttendanceReportRows`, `BuildClassAttendanceReportPdfAction`, `BuildEmployeeAttendanceReportData`, `BuildEmployeeAttendanceReportPdfAction`, `BuildTeacherAttendanceSheetRows`, `BuildTeacherAttendanceSheetPdfAction` |
| Controllers | `DevicePunchController`, `DeviceSyncPlanController`, `DeviceSyncReportController`, `ClassAttendanceReportPdfController`, `EmployeeAttendanceReportPdfController`, `TeacherAttendanceSheetPdfController` |
| Middleware | `AuthenticateAttendanceDevice` (`auth.device`) |
| Requests | `StoreDevicePunchesRequest`, `StoreDeviceSyncReportRequest`, `DownloadEmployeeAttendanceReportRequest`, `DownloadTeacherAttendanceSheetRequest` |
| Observers | `AttendanceObserver` (leave log sync), `DeviceEnrollmentObserver` |
| Command | `MarkAbsentAttendance` (hourly) |
| Service | `app/Services/WorkingDaysCalculator.php` |
| Config | `config/attendance.php` |
| Enums | `AttendanceStatus`, `AttendanceSource`, `AttendanceMode`, `AttendanceDeviceDriver`, `DeviceUserRemovalStatus`, `PunchDirection` |
| Models | `Attendance`, `AttendanceSetting`, `AttendanceDevice`, `DeviceUser`, `AttendancePunch`, `AttendanceStatusChange`, `AttendanceNotification`, `StudentAttendanceSummary`, `StudentAttendanceMark` |

## ২.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `attendances` | polymorphic `attendable_type` / `attendable_id` (Student/Teacher/StaffProfile), `date`, `class_id` (student-এর জন্য; employee-র null), `subject_id` (ClassWise mode; Daily-তে null), `status`, `source`, `entry_time`, `exit_time`, `marked_by` |
| `attendance_settings` | single row (`AttendanceSetting::current()`): `attendance_mode`, `late_threshold_minutes` (default ১৫), `entry_time`, `exit_time`, `teacher_late_after`, `count_late_students/teachers/staff`, `teachers_may_self_mark_absence` |
| `attendance_status_changes` | backdated পরিবর্তনের log - `batch_id`, `old_status`, `new_status` (AttendanceModificationDetails পেজ) |
| `attendance_devices` | `name`, `serial_number`, `driver`, `is_active`, `api_token_hash`, capacity কলাম, `log_retention_days`, `last_synced_at`, শেষ report, sync program-এর heartbeat (`agent_seen_at`, `agent_version`, `device_reachable`, `device_error`) |
| `device_users` | `attendance_device_id`, polymorphic `enrollable`, `enroll_id`, `card_number` (device যা report করেছে), `fingerprint_count`, `removal_status`, `removal_due_at`, `removed_at`, `last_seen_on_device_at` |
| `rfid_cards` | polymorphic `holder` (Student/Teacher/StaffProfile, unique), `card_number` (unique, সামনের শূন্য ছাড়া; null = ইচ্ছা করে মোছা) - নম্বরের চূড়ান্ত উৎস (২.৯ক) |
| `attendance_punches` | raw punch - device, `enroll_id`, `punched_at`, `verify_type`, `state`, processed flag; duplicate-এর জন্য unique index |
| `student_attendance_summaries` | exam অনুযায়ী হাতে লেখা মোট উপস্থিতি ও working days |
| `student_attendance_marks` | Result Rule-এর হাতে লেখা উপস্থিতির নম্বর ([Academic](01-academic-structure.md)) |
| `attendance_notifications`, `late_penalties` | CLAUDE.md-তে তালিকাভুক্ত; late কোনো penalty-তে যুক্ত নয় |

## ২.৩ Permission

`AttendancePermission`: `mark_attendance`, `view_attendance`, `manage_attendance_settings`, `manage_attendance_devices`।

| Page / Resource | Permission |
|---|---|
| `StudentAttendance`, `StudentAttendanceRanking`, `ClassAttendanceRanking`, `LateArrivalsReport`, `LateStudentsSummary`, সব `*Detail` / `*History`, `AttendanceModificationDetails` | `view_attendance` |
| `MarkStudentAttendance`, `TeacherAttendance`, `StaffAttendance`, `ExamAttendanceTotals` | `mark_attendance` |
| `ManageAttendanceSettings` | `manage_attendance_settings` |
| `AttendanceDeviceResource` | `manage_attendance_devices` (সব action) |

সব page `HasAttendancePagePermission::canAccess()` ব্যবহার করে। `RolePermissionEnforcementTest` Mark Attendance গেট যাচাই করে।

**ঠিক করা হয়েছে:** `AttendanceDeviceResource` এখন `HasEntityPermissions` ব্যবহার করে, আর `permissionName()` সব action-এর জন্য `manage_attendance_devices` ফেরত দেয় - তাই দেখা, তৈরি, সম্পাদনা, মোছা সব এই একটা permission চায় (`RemainingPagePermissionTest`)।

## ২.৪ Manual attendance

`SaveClassAttendanceAction::handle($classId, $class, $date, $students, $presentIds, $markedBy, $markedByName)`:

- একটা query-তে existing row (`attendable`, `date`, `class_id`, `subject_id = null`)
- tick → `Present`, না → `Absent`, আগে `Late` থাকলে tick থাকা অবস্থায় `Late`-ই থাকে - সব `AttendanceStatus::fromTick()`-এ (teacher ও staff page-ও এটাই ডাকে)। পেজ টিক বসায় `Attendance::arrived()` scope (Present + Late) দিয়ে, `count_late_*` setting যাই হোক - নইলে গোনা বন্ধ থাকলে সেভ করলেই LP Absent হয়ে যেত
- `entry_time` শুধু নতুন বা status বদলালে নতুন stamp - unchanged row touch হয় না (activity log noise এড়াতে)
- `!$existing || isDirty()` হলেই save
- নতুন বা status বদলালে → `StudentAttendanceMarkedNotification`
- backdated (আজ নয়) + নতুন / বদল → `attendance_status_changes`-এ batch, admin-দের notification (`AttendanceModificationDetails?batch=`)
- আজকের দিনে নতুন / বদল → guardian SMS (`AttendancePresent` / `AttendanceAbsent`) একটা batch-এ `SendAttendanceSmsAction`
- class teacher ছাড়া অন্য teacher mark করলে admin ও class teacher-কে notification (block করে না)

Student list (`ManagesClassAttendance::loadStudents`): `current_class_id` = class, active ও non-trashed, **অথবা** সেই তারিখে যার attendance row আছে (withTrashed) - পুরনো তারিখ সংশোধনে প্রাক্তন শিক্ষার্থী হারায় না।

Teacher-এর নিজের উপস্থিতি (`Teacher\Pages\MyAttendance::markAs()`, `source = manual`, `marked_by` = নিজে): কোনো permission লাগে না। Present সবসময়; Absent / Leave শুধু `AttendanceSetting.teachers_may_self_mark_absence` (Settings → "Teacher Self Attendance", ডিফল্ট বন্ধ) চালু থাকলে (`selfMarkableStatuses()`)। আজকের row device-এর হলে বাটন থাকে না আর server-ও বদলায় না। পরে device punch এলে self-mark বদলে device row হয় (তাই নিজে Present দিয়ে Late লুকানো যায় না)।

Admin দেখেন কে দিয়েছে: `Attendance::manualEntryLabel($personUserId)` - device হলে `null` (কিছু দেখায় না), নিজে দিলে "নিজে (ম্যানুয়াল)", অন্য কেউ দিলে "অ্যাডমিন (ম্যানুয়াল)"; Teacher Attendance পেজে (`getManualEntryLabels()`) আর Teacher Attendance Detail-এ দেখায় (`TeacherSelfAttendanceTest`)।

Teacher / Staff page: একই প্যাটার্ন inline (`TeacherAttendance::save()`, `StaffAttendance::save()`), `class_id = null`; backdated হলে `admin` ও `super-admin` role-এর ইউজারদের database notification "Backdated Attendance Marked"। Teacher list = `EmploymentStatus::Active`; Staff list = active + সেই তারিখে row আছে এমন।

## ২.৫ AttendanceSetting ও late নিয়ম

```php
lateAfterFor(TeacherProfile::class) = teacher_late_after ?? entry_time + late_threshold_minutes
lateAfterFor(others)                = entry_time + late_threshold_minutes
```

`countsLateFor($type)` - `count_late_*` চালু থাকলে Late `countedPresent()` scope-এ present হিসেবে গোনা হয়। `presentStatusesFor($type)` card/summary-তে ব্যবহার হয়।

Late শুধু report - কোনো leave বা penalty-র সাথে যুক্ত নয়। কত মিনিট দেরি: `AttendanceSetting::minutesLate($type, $entryTime)`।

### Late Arrivals পেজ

| Page | কাজ |
|---|---|
| `LateArrivalsReport` | দিন ধরে তালিকা (শিক্ষার্থী, শিক্ষক, স্টাফ) |
| `LateStudentsSummary` (মেনুতে নেই, ট্যাব থেকে) | student-প্রতি `late_days`, `average_entry_minutes`, `last_late_date` - filter করা late row-এর `joinSub`; `lateDates` row action modal-এ তারিখের তালিকা (`filament.shared.late-dates`) |
| `Teacher\Pages\LateArrivals`, `Teacher\Pages\LateStudents` | ওপরের দুটো extend করে, `lateClassIds()` = নিজের class (`attendances.class_id`); permission লাগে না, `ClassTeacherAccess::classIds()` খালি না হলেই চলে |

### ক্লাসের মাসিক রিপোর্ট কে পায়

`attendance-report.class.download` → gate `download-class-attendance-report` (`ClassTeacherAccess::canDownloadAttendanceReportOf()`): সেই class-এর class teacher, অথবা `view_attendance` আছে **এবং** admin প্যানেলে ঢুকতে পারেন এমন user। Teacher role-এ `view_attendance` থাকলেও অন্য class-এর রিপোর্ট পান না। Teacher-এর পেজ: `Teacher\Pages\AttendanceReport`।

## ২.৬ Working days

`WorkingDaysCalculator`: `count()`, `getWorkingDays()`, `isWorkingDay()`। Weekend = Institute Settings key `weekend_days` (JSON); holiday = `public_holidays` (`start_date..end_date`, `is_recurring`)।

`ResolveStudentAttendanceTotals`: `presentCountsForYear($year, $classId)`, `deviceWorkingDays()`, `workingDaysForYear()` - exam summary থাকলে সর্বশেষ exam-এর হাতে লেখা `working_days` অগ্রাধিকার পায়।

## ২.৭ Device pipeline (ZKTeco)

```
K40 ──LAN──> laptop sync agent ──HTTPS──> POST /api/device/punches
                                             │
                          IngestDevicePunchesAction (attendance_punches, unique → dup drop)
                                             │
                          ProcessAttendancePunchesAction (person-day recompute)
                                             │
                                      attendances (source=device)
```

Device-agnostic রাখা হয়েছে, যাতে ভবিষ্যতে ADMS `/iclock/cdata` endpoint একই pipeline-এ ঢুকতে পারে (`AttendanceDeviceDriver::Adms` enum আছে, endpoint নেই)।

`ProcessAttendancePunchesAction`:

- প্রভাবিত প্রতিটা person-day **সব device-এর সব punch** থেকে নতুন করে হিসাব - idempotent; দেরিতে আসা আগের punch entry time ঠিক করে
- Unmapped enroll ID-র punch unprocessed থাকে; mapping যোগ হলে "Process Pending Punches" বা পরের ingest-এ প্রসেস হয়
- প্রথম punch = entry
- Exit: দিনে check-in ও check-out দুই state থাকলে state বিশ্বাসযোগ্য → entry-র পরের শেষ check-out; সব punch একই state হলে শেষ punch, শুধু যদি entry থেকে `attendance.exit_after_minutes` (২৫) দূরে
- Status: entry > `lateAfterFor()` → `Late`, না হলে `Present`
- **অন্য কারো দেওয়া manual row (হাতে দেওয়া Leave-সহ) device কখনো overwrite করে না** - শুধু ফাঁকা `exit_time` পূরণ করতে পারে; Device-sourced row (auto Absent, approved ছুটির Leave) আর ব্যক্তির নিজের self-mark recompute হয়
- শুধু আজকের punch notify করে (laptop অনেকদিন বন্ধ থাকার পর প্রথম sync-এ পুরনো punch notify হয় না)
- guardian SMS একটা batch-এ (`DeviceEntry` / `DeviceExit`)

## ২.৮ Device API

সব রাউট `throttle:120,1` + `auth.device` (per-device bearer token)। Token `Str::random(48)`, শুধু hash (`AttendanceDevice::hashToken`) DB-তে; plain token শুধু create বা regenerate-এর পরে একবার persistent notification-এ দেখায়। Inactive device → 401 `{"message":"Unauthenticated device."}`।

| Method | Path | Request | কাজ |
|---|---|---|---|
| POST | `/api/device/punches` | `punches[]` (১–১০০০): `enroll_id` (string ≤৫০), `punched_at` (date), `verify_type`, `state` (int ০–৬৫৫৩৫, nullable) | ingest + process |
| GET | `/api/device/sync-plan` | - | `users` (device-এ যারা থাকবে, grace/approval-এর অপেক্ষায় থাকারাও; প্রত্যেকের `enroll_id`, `name`, `card_number`, `card_is_final`), `remove` (স্পষ্ট তালিকা - "যারা নেই" নয়), `log_retention_days`, `server_time` (app timezone-এ `Y-m-d H:i:s` - agent এটা দিয়ে device-এর ঘড়ি আর log-এর বয়স মাপে)। নাম ASCII-তে transliterate (K40 বাংলা দেখায় না), সর্বোচ্চ দৈর্ঘ্যে কাটা |
| POST | `/api/device/sync-report` | user list (card, fingerprint), সম্পন্ন deletion, record count, log cleared | `ApplyDeviceSyncReportAction` - card/fingerprint আপডেট, শুধু নির্ধারিত deletion মানে, unknown user রেকর্ড (touch করে না), capacity "used" server-side গণনা |
| POST | `/api/device/heartbeat` | `device_reachable` (bool, required), `agent_version` (≤২০), `error` (≤২৫৫) | `RecordDeviceHeartbeatAction` - `agent_seen_at`, `agent_version`, `device_reachable`, `device_error`; reachable হলে `last_synced_at = now` (program শুধু সব নতুন punch পাঠানো cycle-এর পরে reachable পাঠায়)। উত্তর `{"ok": true}` |

**Sync program-এর অবস্থা:** `AttendanceDevice::agentStatus()` → `App\Enums\DeviceAgentStatus` (`NeverReported` - heartbeat আসেনি; `AgentOffline` - `agent_seen_at` `AttendanceDevice::STALE_AFTER_MINUTES` (৩০)-এর বেশি পুরনো; `DeviceUnreachable`; `Online`)। তালিকার **Sync Program** কলাম (`agent_status`), tooltip-এ সমস্যা, ভার্সন ও সময়। **Last Synced** লাল হওয়ার সীমাও একই constant।

Capacity limit admin form-এ দেয় (pyzk `read_sizes()` নির্ভরযোগ্য নয়), "used" আসে report-এর user list থেকে।

## ২.৯ Enrollment lifecycle

`DeviceEnrollmentObserver` (Student / Teacher / StaffProfile):

| Event | কাজ |
|---|---|
| `created` | `attendance.auto_enroll` চালু থাকলে `EnrollPersonOnDevicesAction` - সব active device-এ পরের খালি numeric enroll ID |
| `updated` (status) | `ApplyProfileStatusToEnrollmentsAction` |
| `deleted` (soft) | approval-এর অপেক্ষা |
| `restored` | removal বাতিল / restore |
| `forceDeleted` | graduation-এর মতো schedule (approve করার কেউ নেই) |

`ApplyProfileStatusToEnrollmentsAction`:

- আবার Active → pending/scheduled removal বাতিল; removed হলে একই enroll ID-তে restore
- Graduated / Transferred → `removal_status = queued`, `removal_due_at = now + removal_grace_hours (২৪)`
- Dropped / Inactive student, Resigned / Terminated / Retired employee, soft-delete → `pending_approval`

`device_users` row কখনো hard delete হয় না (`removed_at`) - enroll ID কখনো পুনর্ব্যবহার হয় না, পুরনো punch সঠিক ব্যক্তির থাকে। এক sync-এ সর্বোচ্চ `max_removals_per_sync` (৫০) deletion।

বড় bulk import-এর আগে `ATTENDANCE_AUTO_ENROLL=false`, পরে device-এ "Auto-Assign Enroll IDs" (`AssignDeviceEnrollIdsAction`)।

## ২.৯ক RFID কার্ড নম্বর

- `App\Models\RfidCard` + `App\Traits\HasRfidCard` (তিন profile-এ): `rfidCard()`, `cardNumber()`; force delete-এ row মুছে যায়।
- `App\Support\CardNumber::normalize()` - একমাত্র রূপান্তর: বাংলা সংখ্যা, স্পেস, সামনের শূন্য, `0` → null। `isValid()`: শুধু সংখ্যা, সর্বোচ্চ `CardNumber::MAX_VALUE` (4294967295) - device কার্ড নম্বর ৪ বাইটে রাখে (pyzk `pack('<I')`)।
- `SaveCardNumbersAction` - সব যাচাই ও সেভের একমাত্র জায়গা; `errors()` ও `handle()` একাধিক `[person, card_number]` নেয় (form = এক জনের তালিকা)। সব অথবা কিছুই না; একই তালিকার মধ্যে কার্ড অদলবদল চলে; চলে যাওয়া ব্যক্তির কার্ড ছাড়া হয় `RfidCard::isReleasable()` হলে (active নয় ও কোনো device-এ নেই)। নম্বর পেলে `EnrollPersonOnDevicesAction` চলে, `enrollOnOtherDevices: false` দিলে নয়।
- `App\Filament\Resources\Concerns\CardNumberField::make()` - নিজেই load, validate ও save করে (relationship hook, `dehydrated(false)`)। তিন profile form, Link Enroll ID ও device-এর Edit-এ একই ঘর। Create-এ খালি ঘর আগের নম্বর মোছে না।
- Sync plan-এর `card_number` = `DeviceUser::expectedCardNumber()`: সফটওয়্যারের নম্বর, কোনো row না থাকলে device-এর report করা নম্বর (সেটা অন্য কারও নামে সেভ থাকলে null)। `card_is_final` (`BuildDeviceSyncPlanAction::card()`): `rfid_cards` row থাকলে বা নম্বর অন্যের নামে থাকলে `true` - program device-এ হুবহু এই নম্বর বসায়, null হলে কার্ড মোছে; নইলে `false` - program শুধু ফাঁকা কার্ড পূরণ করে, কখনো মোছে না (সদ্য link করা কারও কার্ড report-এর আগে মুছে না যায়)।
- Sync report: `device_users.card_number`-এ device-এর নম্বর থাকে; `rfid_cards` row নেই এমন active ব্যক্তির নম্বর সফটওয়্যারে নেওয়া হয়, অন্যের সাথে মিললে বাদ।
- `DeviceUser::isCardWaitingForSync()` - তালিকার "Waiting for sync"।
- `BuildCardRosterAction` - Excel, PDF ও মোট সংখ্যার একই উৎস; audience key `all` / `teacher` / `staff` / `class-{id}`। `App\Enums\CardListFilter`: `WithoutCard` / `WithCard` (শুধু PDF-এর মডালে) / `Everyone`। `App\Enums\CardListOrder` (`SectionWise` default / `GroupWise`) দিয়ে এক শিটের ভিতরে সাজানো হয়: (group, `inSecondaryGroupOrder`) → section নাম (natural) → roll; section / group ছাড়া শিক্ষার্থী শেষে। Excel-এর সারি চেনা যায় `ID` কলামে (`student-12`)। PDF view `documents.card-list`; Group কলাম শুধু গ্রুপ থাকলে।
- Device-ভিত্তিক: `CardNumberActions::excel($device)` / `downloadPdf($device)`; roster, spreadsheet, PDF ও import সবই `?AttendanceDevice $device` নেয়। তখন শুধু ওই device-এর active enrollment, Excel-এ `Enroll ID` কলাম, ফাইলের নামে device। Import-এ device-এর বাইরের কারও নম্বর থাকলে error, আর অন্য device-এ enroll করে না।
- Permission: `manage_attendance_devices`; profile-এর ঘর সেই profile-এর edit permission-এ।

## ২.১০ Auto absent

`MarkAbsentForDateAction` (command `MarkAbsentAttendance`, hourly, `withoutOverlapping`) - নিচের সবগুলো সত্য না হলে 0 ফেরত দেয়:

1. working day
2. `now >= exit_time + MINUTES_AFTER_EXIT (60)`
3. school end-এর পরে কোনো active device-এর `last_synced_at` (punch upload, অথবা `device_reachable: true` heartbeat)
4. সেদিন অন্তত একটা punch আছে

Skip: approved leave, ইতিমধ্যে যেকোনো attendance row আছে, কোনো device-এ enroll নেই। Absent row `source = device` - দেরিতে punch এলে present/late-এ upgrade হয়। ClassWise mode উপেক্ষিত।

Approved leave-এর দিনে `Leave` row আলাদা `RecordLeaveAttendanceAction` (`attendance:record-leave`) লেখে - device-এর ওপর নির্ভর করে না; বিস্তারিত [HR ৮.৬](08-hr-and-staff.md)।

## ২.১১ Exam attendance totals

`ManagesExamAttendanceTotals` (admin `ExamAttendanceTotals`, teacher প্যানেলেও):

- class teacher বা admin লিখতে পারে
- class-এর exam (নতুন আগে), active student + যাদের লেখা total আছে
- পাশে daily attendance-এর সংখ্যা (`getDeviceTotals()`)
- `SaveExamAttendanceSummariesAction` → `student_attendance_summaries`; খালি ঘর = device হিসাব
- "ডিভাইসের হিসাবে ফেরাও" (`resetToDeviceCount`) exam-এর সব summary মুছে দেয়
- Marksheet ও attendance ranking summary থাকলে সেটাই দেখায় (`BuildStudentMarksDetailAttendanceSummaryTest`)
- Result Rule-এর attendance component-ও আগে এই exam-এর summary নেয়, না থাকলে daily rows (`ResolveResultAttendanceDays`, [Academic ১.১১](01-academic-structure.md#১১১-weighted-result-result-rule), `ResultRuleTutorialAttendanceTest`)
- Exam-এর rule-এর attendance `manual_all` হলে (`getAttendanceMarksForAllMax()` non-null) নিচে আলাদা card: `attendanceMarks` property, `saveAttendanceMarks()` → `SaveStudentAttendanceMarksAction` (`subject_id` null), summary save-এর সাথে মেশে না; rule অন্যরকম হলে method 404 (`ManualAttendanceMarksTest`)
- **Section filter:** trait নিজেই `FiltersMarksEntryBySection` use করে (`sectionFilter`, mount / `updatedClassId` / `updatedExamId`-এ `initSectionFilter()`)। অন্য section-এর row শুধু `hidden` class পায়, `presentDays` / `attendanceMarks`-এ মান থেকে যায়, save সবগুলো নেয়। Error থাকা row আবার দেখায় (`studentHasAttendanceErrors()`)। Teacher page `defaultSectionFilter()` override করে - class-এর ঠিক একটা section-এর `sections.class_teacher_id` সেই teacher হলে সেটা, নইলে All।
- **Excel:** header action `downloadAttendanceSpreadsheet` → `App\Actions\Attendance\BuildExamAttendanceSpreadsheetAction` (sheet `Attendance`: B1 label, `E1` working days, row 3 header `ID | Roll | Name | Section | Present Days | Attendance Marks (/ max)`, ID column hidden, very-hidden `Info` sheet = `[exam_id, class_id]`; section filter-এর student, page-এর বর্তমান মান; file name `{exam type} - {class} - {section?} - attendance.xlsx`)। `uploadAttendanceSpreadsheet` → `ImportExamAttendanceFromSpreadsheetAction`: খালি cell = আগের মান (working days খালি = saved), পুরো file আগে validate, একটা ভুলেও কিছু save না; নতুন working days exam-এর সব saved summary-তে বসে (file-এ না থাকা student-এরও), কারো saved present days তার বেশি হলে error। Save `SaveExamAttendanceSummariesAction` + `SaveStudentAttendanceMarksAction` দিয়ে, `DB::transaction`-এ। Attendance Marks column শুধু `manual_all` হলে পড়া হয়।
- **Browser draft:** `filament.shared.marks-entry-draft-script` শেয়ার করে, key `attendance:{user id}:{exam id}`, field `workingDays`, `presentDays.{id}`, `attendanceMarks.{id}`; draft div-এ `wire:key` exam id দিয়ে, তাই exam বদলালে নতুন key। `save()` / `resetToDeviceCount` dispatch করে `marks-saved` with `fields: ['workingDays', 'presentDays']`, `saveAttendanceMarks()` `fields: ['attendanceMarks']` - script শুধু সেই group-এর baseline নতুন করে (অন্য card-এর unsaved খসড়া থাকে); Excel upload সব (`fields` ছাড়া)। Script-এ `workingDays` কোনো student-এ গোনা হয় না, beforeunload `unsavedFieldCount` দেখে। (`ExamAttendanceSpreadsheetTest`)

## ২.১২ Notification ও SMS

| Trigger | Notification / SMS |
|---|---|
| Manual নতুন / বদল | `StudentAttendanceMarkedNotification` (database + webpush) |
| Device entry / প্রথম exit (আজ) | `StudentDevicePunchNotification` |
| Manual আজ | SMS `attendance_present` / `attendance_absent` |
| Device আজ | SMS `device_entry` / `device_exit` |
| Wrong teacher | Filament database notification → admin + class teacher |
| Backdated | Filament database notification → `admin`, `super-admin` |

SMS শুধু `SmsSetting`-এ event চালু থাকলে যায়, অভিভাবকের নম্বরে। ডিফল্ট বন্ধ।

## ২.১৩ Laptop sync agent

Repo-র **বাইরে** আলাদা Python প্রজেক্ট (`sync_agent.py`, pyzk, stdlib urllib; নিজের টেস্ট `test_sync_agent.py`, `python -m unittest`)। ভার্সন `AGENT_VERSION` (এখন 1.2.0) - User-Agent ও heartbeat-এ যায়। কমান্ড: `check`, `sync [--dry-run] [--full]`, `run` (live capture + interval-এ sync)। Windows Task Scheduler দিয়ে চলে (`run_agent.bat` → `sync_agent.py run`)। ইনস্টল, `config.json`-এর সব key ও ডিফল্ট, K40-এর নেটওয়ার্ক সেটিং, Task Scheduler সেটআপ, আপডেট, exit code ও লগ-বার্তার মানে - সব agent-এর নিজের `README.md`-তে (বাংলায়)। User guide ২.১৩-এ শুধু সংক্ষিপ্ত ধাপ। গুরুত্বপূর্ণ আচরণ:

- deletion-এর আগে punch upload
- কোন punch পাঠানো হয়েছে তা সময় নয়, device log-এ অবস্থান দিয়ে রাখা হয় (`state.json`-এ `uploaded_count` + `last_key`) - ঘড়ি ভুল হলেও কোনো punch বাদ পড়ে না, একই punch বারবার যায় না; server batch গ্রহণ করলেই অবস্থান এগোয়। শেষ record আর আগের জায়গায় না থাকলে (log মোছা হয়েছে) শুরু থেকে আবার পাঠায়। পুরনো `cursor`-ওয়ালা state থেকে প্রথমবার পুরো log একবার পাঠায় (server duplicate বাদ দেয়)। Live capture-এ পাঠানো punch পরের cycle-এ আর যায় না।
- কার্ড: plan-এর `card_is_final` হলে device-এর নম্বর হুবহু মেলায় (বদল / মোছা = 0), নইলে শুধু ফাঁকা কার্ড পূরণ; 4294967295-এর বড় বা অসংখ্য নম্বর লেখে না, log-এ error
- প্রতি সফল cycle-এর পরে `heartbeat` (`device_reachable: true`); device-এ সংযোগ না পেলে কারণসহ `false`। পুরনো server-এ endpoint না থাকলে একবার warning, কাজ চলে।
- go-live guard `punch_start_date`
- OS file lock - দুবার চালু হয় না
- `max_removals_per_run` guard
- device clock auto-sync: `ServerClock` প্রতি `sync-plan`-এর `server_time` থেকে ল্যাপটপের ঘড়ির পার্থক্য শেখে (round trip-এর অর্ধেক + ০.৫ সেকেন্ড যোগ করে); plan আনার পরে `max_clock_drift_seconds`-এর বেশি পার্থক্য হলে device-এর ঘড়ি server-এর সময়ে বসায়। log মোছার বয়সও এই সময়ে। ল্যাপটপের ঘড়ি ১২০ সেকেন্ডের বেশি ভুল হলে ঘণ্টায় একবার warning। `server_time` না এলে (পুরনো server) ল্যাপটপের ঘড়ি।
- fingerprint গোনা: সব template নামানো হয় শুধু device-এর মোট fingerprint (`read_sizes`) আগেরবারের চেয়ে বদলালে, বা ২৪ ঘণ্টা পর (`FINGERPRINT_REFRESH_HOURS`); বাকি সময় `state.json`-এর `fingerprint_counts` report-এ যায়।
- retry: সমস্যার ধরন অনুযায়ী আলাদা `Trouble` - device ৫→৬০ সেকেন্ড, server ৩০→৩০০, token ৬০০; অপেক্ষা আবার শুরু থেকে হয় শুধু পুরো cycle সফল হলে (device-এ সংযোগ পেলেই নয়)। log-এ সমস্যা শুরু, কারণ বদল, প্রতি ৩০ মিনিটে মনে করানো আর সমাধান - প্রতি retry-তে নয়। device unreachable heartbeat কারণ বদলালে বা ৫ মিনিটে একবার। একটা live punch না গেলে ওই window-এর বাকিগুলো cycle-এ যায়।
- K40: TCP port 4370; card punch state 4, fingerprint state 1

Agent-এর config-এ device API token লাগে। Server-এর নতুন key / endpoint-এর সাথে পুরনো agent আর পুরনো server-এর সাথে নতুন agent - দুই দিকেই চলে।

## ২.১৪ টেস্ট

`AttendanceDevicePunchApiTest`, `AttendanceDeviceResourceTest`, `AttendanceModificationNotifiesAdminTest`, `DeviceEnrollmentLifecycleTest`, `DeviceSyncApiTest`, `DeviceUserRemovalActionsTest`, `RfidCardNumberTest`, `ProcessAttendancePunchesActionTest`, `MarkAbsentForDateActionTest`, `SaveClassAttendanceActionTest`, `CountLateArrivalsTest`, `LateArrivalsReportTest`, `TeacherLateArrivalsAndReportTest`, `StudentAttendanceNotificationTest`, `ClassTeacherAttendanceNotificationTest`, `ClassAttendanceRankingTest`, `StudentAttendanceRankingTest`, `ExamAttendanceTotalsTest`, `ExamAttendanceSpreadsheetTest`, `LateArrivalsReportTest`, `CountLateArrivalsTest`, `TeacherLateTimeSettingTest`, `StaffAttendanceTest`, `TeacherStaffAttendanceNoSpuriousUpdateTest`, `CollegeSessionAttendanceTest`, `ActivityLogAttendanceTest`, `ActivityLogAttendanceSettingTest`, `BuildClassAttendanceReportRowsTest`, `BuildClassAttendanceReportPdfActionTest`, `EmployeeAttendanceReportTest`, `TeacherAttendanceSheetTest`।

## ২.১৫ জানা সমস্যা ও সতর্কতা

1. ~~`AttendanceDeviceResource`-এ authorization নেই~~ - ঠিক করা হয়েছে (২.৩)।
2. `AttendanceMode::ClassWise` setting আছে, কিন্তু marking UI সবসময় `subject_id = null` (daily) লেখে - ClassWise কার্যত বাস্তবায়িত নয়। Device ব্যবহার করলে Daily রাখতেই হবে।
3. ADMS driver enum আছে, endpoint নেই।
4. Card number হাতে দেওয়ার স্ক্রিন (USB reader) এখনো নেই - card number device থেকে sync report-এ আসে।
5. Teacher / Staff marking logic `SaveClassAttendanceAction`-এ নয়, page-এ inline এবং প্রায় একই কোড দুবার - পরিবর্তন করলে দুই জায়গায় করতে হবে।
6. ~~Sync agent (২.১৩): device-এর ঘড়ি ল্যাপটপের ঘড়ি দেখে ঠিক করে; প্রতি reconcile-এ সব fingerprint template নামায়; server error-এ দ্রুত বারবার চেষ্টা; device বন্ধ থাকলে log ভরে যায়~~ - ঠিক করা হয়েছে (agent 1.2.0)।
