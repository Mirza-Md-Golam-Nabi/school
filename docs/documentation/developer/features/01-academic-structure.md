# ১. Academic Structure - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/01-academic-structure.md](../../user-guide/features/01-academic-structure.md)

## সূচিপত্র

- [১.১ কোড ফাইল](#১১-কোড-ফাইল)
- [১.২ Database টেবিল](#১২-database-টেবিল)
- [১.৩ Permission ও Authorization](#১৩-permission-ও-authorization)
- [১.৪ Subject ও Paper](#১৪-subject-ও-paper)
- [১.৫ Class syllabus ও eligible students](#১৫-class-syllabus-ও-eligible-students)
- [১.৬ Academic session](#১৬-academic-session)
- [১.৭ Exam lifecycle](#১৭-exam-lifecycle)
- [১.৭ক Scheduled result publish](#১৭ক-scheduled-result-publish)
- [১.৮ Marks entry ও StudentResult](#১৮-marks-entry-ও-studentresult)
- [১.৮ক Marks entry progress ও teacher reminder](#১৮ক-marks-entry-progress-ও-teacher-reminder)
- [১.৮খ Combined marks entry (Tutorial-এর মার্কস মূল পরীক্ষার পেজে)](#১৮খ-combined-marks-entry-tutorial-এর-মার্কস-মূল-পরীক্ষার-পেজে)
- [১.৮গ বিষয় থেকে অব্যাহতি (Subject Exemptions)](#১৮গ-বিষয়-থেকে-অব্যাহতি-subject-exemptions)
- [১.৯ Subject outcome (pass/fail/grade)](#১৯-subject-outcome-passfailgrade)
- [১.১০ Subject merge](#১১০-subject-merge)
- [১.১০ক Default subject config (exam_subject_templates)](#১১০ক-default-subject-config-exam_subject_templates)
- [১.১০খ Exam থেকে exam-এ Subject Configs কপি](#১১০খ-exam-থেকে-exam-এ-subject-configs-কপি)
- [১.১১ Weighted result (Result Rule)](#১১১-weighted-result-result-rule)
- [১.১২ Ranking ও GPA](#১১২-ranking-ও-gpa)
- [১.১৩ Exam notification (marks / result)](#১১৩-exam-notification-marks--result)
- [১.১৪ PDF](#১১৪-pdf)
- [১.১৫ Activity log](#১১৫-activity-log)
- [১.১৬ Artisan command](#১১৬-artisan-command)
- [১.১৭ টেস্ট](#১১৭-টেস্ট)
- [১.১৮ জানা সমস্যা ও সতর্কতা](#১১৮-জানা-সমস্যা-ও-সতর্কতা)

---

## ১.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Subjects | `app/Filament/Resources/Subjects/` - `SubjectResource`, `Schemas/SubjectForm`, `Tables/SubjectsTable`, `Pages/ListSubjects` (Excel import, PDF list) |
| Groups | `app/Filament/Resources/Groups/GroupResource.php` (form + table inline), `Pages/ManageGroups` (simple/modal resource) |
| Classes | `app/Filament/Resources/Classes/` - `ClassesForm`, `ClassesTable`, RelationManagers: `Sections`, `Groups`, `Subjects`, `SubjectMerges`, `ExamSubjectTemplates` (Default Subject Configs), `TeacherSubjects` |
| Exam Types | `app/Filament/Resources/ExamTypes/` - create/update via `CreateExamTypeAction` / `UpdateExamTypeAction` (config `exam_type_configs`-এ) |
| Exams | `app/Filament/Resources/Exams/` - `ListExams` (class card view `filament.resources.exams.pages.list-exams`), `ExamsByClass` (`?classId=`), `CreateExam`, `EditExam`, `Schemas/ExamForm`, `Tables/ExamsTable`, `Actions/ExamNotificationActions` |
| Exam RelationManagers | `SubjectConfigs`, `Schedule`, `SubjectMerges`, `MeritRankings`, `TabulationSheet`, `ExamReport` |
| Result Rules | `app/Filament/Resources/ResultRules/` - `Schemas/ResultRuleForm` (Repeater `components`, nested Repeater `attendance_slabs`, toggle `use_common_attendance_steps`), `Pages/Concerns/WarnsAboutCommonAttendanceSteps`; `app/Support/CommonAttendanceSteps`; enums `ResultComponentSource`, `AttendanceMarksMethod`, `ResultRounding` |
| Marks entry | `app/Filament/Pages/EnterStudentMarks.php` (admin), `app/Filament/Teacher/Pages/EnterStudentMarks.php` (teacher), view `resources/views/filament/shared/enter-student-marks.blade.php` (নম্বরের কলাম ও উপরের badge-এর ক্রম CQ → MCQ → Practical); traits `EntersAttendanceMarks`, `EntersCombinedExamMarks`, `LocksPublishedExamMarks`, `HasExamMarksSpreadsheetActions`; all-subjects Excel `Filament/Resources/Exams/Actions/ExamAllSubjectsMarksSpreadsheetActions` (Subject Configs relation manager header); actions `ResolveCombinedMarksEntryExams`, `SaveCombinedExamMarksAction`, `PublishCombinedMarksEntryExamsAction` |
| Grade scale | `app/Filament/Pages/GradeScaleSettings.php`, `app/Models/GradeScale.php` |
| Subject exemptions | `app/Filament/Pages/SubjectExemptions.php` (admin), `app/Filament/Teacher/Pages/SubjectExemptions.php` (teacher), trait `Filament\Concerns\ManagesSubjectExemptions`, view `filament.shared.subject-exemptions`; `SaveStudentSubjectExemptionsAction`, `UpdateStudentSubjectExemptionsAction`; PDF `BuildSubjectExemptionListPdfAction` + view `documents.subject-exemption-list`; Enter Marks-এর note trait `ListsSubjectExemptStudents` (১.৮গ) |
| Shared form | `app/Filament/Resources/Concerns/SubjectMergeFields.php`, `app/Filament/Resources/Concerns/ExamSubjectMarksFields.php` (part-এর label owner exam / class-এর `MarksheetLayout::markPartLabel()` থেকে; exam Subject Configs ও class Default Subject Configs-এর marks fields / columns) |
| Actions | `CreateExamAction`, `CreateExamTypeAction`, `UpdateExamTypeAction`, `CopySubjectMergesToExamAction`, `SyncClassSubjectMergesAction`, `ApplyExamSubjectTemplatesAction`, `CopyExamSubjectTemplatesAction`, `ResolveEligibleStudentsForSubject`, `CalculateMarksEntryProgressAction`, `SendMarksEntryReminderAction`, `ResolveSubjectOutcome`, `ResolveMergedSubjectOutcome`, `ResolveIsExtraOptionalSubject`, `CalculateWeightedResults`, `ResolveExamResultSources`, `Attendance/ResolveResultAttendanceDays`, `Attendance/ResolveManualAttendanceMarks`, `Attendance/ResolveGrandTotalAttendanceMarks`, `DeleteExamSubjectDataAction`, `Attendance/SaveStudentAttendanceMarksAction`, `CalculateExamRankings`, `BuildStudentMarksDetail`, `BuildExamTabulationSheetDetail`, `BuildExamResultReport`, `ImportSubjectsFromSpreadsheetAction`, `BuildSubjectImportTemplateAction`, `BuildSubjectListPdfAction`, `BuildExamSchedulePdfAction`, `BuildExamTabulationSheetPdfAction`, `BuildExamResultReportPdfAction`, `app/Actions/ExamNotifications/*` |
| Support | `app/Support/AcademicSession.php`, `ClassDefinitions`, `SubjectDefinitions`, `ClassGroupSubjectDefinitions` (CLI seeding) |
| Traits | `HasAcademicSession`, `MergesTwoSubjects`, `OrdersBySubject`, `OrdersByStudentRoll` |
| Controllers | `SubjectListPdfController`, `ExamSchedulePdfController`, `ExamTabulationSheetPdfController`, `ExamResultReportPdfController` |
| Enums | `ClassLevel`, `SubjectType`, `OptionalSubjectRole`, `ExamConfigType`, `CountMethod`, `MergedPassRule`, `MergedComponentPassRule`, `MergedAbsentRule`, `ResultRounding`, `ExamNotificationChannel`, `ExamNotificationKind`, `PromotionRollPolicy`, `PromotionRollScope`, `BookedRollAction`, `SubjectListColumn` |

## ১.২ Database টেবিল

| টেবিল | মূল কলাম / নোট |
|---|---|
| `subjects` | `name`, `name_bn`, `code` (unique, uppercase), `parent_subject_id` (paper → main), `has_written` (UI-তে সব জায়গায় লেবেল "CQ" - কলাম ও `written_*` নাম অপরিবর্তিত; বাংলা মার্কশিটেও "CQ"), `has_mcq`, `has_practical`, `is_active`, `sort_order`, soft delete |
| `groups` | `name`, `name_bn`, `is_active`, soft delete। ডিফল্ট group: Science, Business Studies, Humanities - আগের `Commerce` group-এর নাম migration `rename_commerce_group_to_business_studies` দিয়ে `Business Studies` হয়েছে (একই id; `Business Studies` আগে থেকে থাকলে বাদ) |
| `classes` | `name`, `name_bn`, `level` (`ClassLevel`), `order`, `class_teacher_id`, `marksheet_teacher_signature` / `exam_sheet_teacher_signature` (`ClassTeacherSignatureMode`: `class_teacher` ডিফল্ট / `by_section`, ১.১৪), `class_teacher_can_create_students` / `class_teacher_can_edit_students` (bool, default true - Teacher প্যানেলে class teacher student যোগ / এডিট করতে পারবেন কি না, দেখুন [03](03-user-profile.md#৩৪-student-তৈরি-ও-user-account)), `has_section`, `has_group`, `promotion_roll_policy` (`merit` / `keep_current` / `merit_then_serial`), `promotion_roll_scope` (`class` ডিফল্ট / `section` / `group`), `promotion_passed_roll_editable` (bool, default false), `promotion_booked_roll_action` (`block` ডিফল্ট / `warn`), `promotion_repeat_next_roll` (bool, default true) - শেষ চারটা শুধু `merit_then_serial`-এ, দেখুন [03 ৩.৯](03-user-profile.md#৩৯-promotion), `batch_year` (`BatchYear`: null / `first` / `second`), `marksheet_settings` (JSON nullable, array cast - class-এর মার্কশিট কলামের নাম / লুকানো / orientation, দেখুন [07](07-document-management.md#৭৫-marksheet)), `merit_rank_order` (`MeritRankOrder` nullable: `gpa_first` / `total_marks_first`, null = Institute Settings, ১.১২), `default_fee_package_id` (nullable FK → `fee_packages`, nullOnDelete; relation `defaultFeePackage()` - নতুন ভর্তির fee step ও Bulk Promote-এর invoice অংশে আগে থেকে বাছাই; ClassesForm-এ "Default Admission Package" শুধু active package থাকলে, দেখুন [03 ৩.৪](03-user-profile.md#৩৪-student-তৈরি-ও-user-account)), `is_active`, soft delete |
| `sections` | `class_id`, `name`, `class_teacher_id` (nullable → `teacher_profiles`; শুধু সিগনেচারের জন্য, access নয়), `signs_marksheets` / `signs_exam_sheets` (bool, default true), soft delete |
| `class_groups` | class ↔ group pivot; `main_optional_count` (ডিফল্ট ১) - এই class + group-এ student কয়টা main optional subject নেবে (HSC Humanities ৩, Science ১, Business Studies ০) |
| `class_group_subject` | class syllabus - `class_id`, `subject_id`, `group_id` (null = all groups), `subject_type` (`SubjectType`: `compulsory`, `optional` = "Main or 4th", `main_only`, `extra_only` = "4th only") |
| `student_optional_subjects` | student-এর বাছাই করা optional subject ও role (`main_optional` / `extra_optional`), class অনুযায়ী; একাধিক `main_optional`, `extra_optional` একটাই |
| `student_subject_exemptions` | বিষয় থেকে অব্যাহতি (১.৮গ) - `student_id`, `class_id`, `session_year`, `subject_id` (class syllabus-এর subject; paper হলে parent), `exam_id` nullable (null = session-এর সব exam), `reason`, `created_by`; index `(class_id, session_year, student_id)`। Model `StudentSubjectExemption` (activity log `student_subject_exemption`, factory আছে) |
| `teacher_subjects` | `teacher_id`, `subject_id`, `class_id`, `section_id`, `session_year` |
| `exam_types` + `exam_type_configs` | নাম; config-এ `type` (`main`/`general`), `count_method` (`all`/`best_n`), `best_n_count` |
| `exams` | `exam_type_id`, `class_id`, `session_year`, `start_date`, `end_date`, `is_published`, `scheduled_publish_at`, `scheduled_publish_handled_for`, `scheduled_publish_blocked_for` (তিনটাই nullable datetime - ১.৭ক), `result_published_on` (nullable date - ১.৭ক), `subject_marks_channels`, `result_channels`, `notify_result_on_publish`, `has_custom_subject_merges`, `result_rule_snapshot`, `result_source_exam_ids` (json, null = default), `combined_marks_entry` (bool, default false - ১.৮খ), `attendance_from`, `attendance_to`, soft delete |
| `result_publish_schedules` | exam type + session-এর সাধারণ publish সময় - `exam_type_id` (cascade), `session_year`, `publish_at`, `created_by` (nullable, users); `exam_type_id` + `session_year` unique (১.৭ক) |
| `exam_subject_configs` | `exam_id`, `subject_id`, `subject_name`, `subject_name_bn`, `mcq_total`, `written_total`, `practical_total`, `check_*_pass`, `*_pass_mark`, `check_joint_pass`, `joint_pass_parts` (`JointPassParts` enum: `written_mcq` / `written_practical` / `mcq_practical`), `joint_pass_mark`, `total_marks`, `pass_mark`, `contributes_to_target`, soft delete। Soft delete-এ `student_results` থাকে, কিন্তু `StudentResult::scopeInExamSubjects()` (non-trashed config-এর `whereExists`) দিয়ে `CalculateExamRankings::summarizeStudents()`, `BuildStudentMarksDetail`, `BuildExamTabulationSheetDetail`, `BuildExamResultReport::partRows()` এই বিষয় বাদ দেয় - restore করলে আবার গোনা হয়। Force delete (`forceDeleted` event) → `DeleteExamSubjectDataAction`: exam+subject-এর `student_results`, `exam_schedules` query-delete, আর `student_attendance_marks` (storage subject = parent ?? নিজে; exam-এ ওই main subject-এর অন্য কোনো config - trashed সহ - না থাকলে তবেই); কিছু মুছলে `exam_subject_config` log-এ একটা activity |
| `exam_subject_templates` | class-এর default subject config - `class_id`, `exam_type_id`, `subject_id` (তিনটা মিলে unique), বাকি কলাম `exam_subject_configs`-এর মতো (`subject_name*`, `*_total`, `*_pass_mark`, `check_*_pass`, `check_joint_pass`, `joint_pass_parts`, `joint_pass_mark`, `total_marks`, `pass_mark`, `contributes_to_target`); soft delete নেই |
| `exam_schedules` | `exam_id`, `subject_id` (exam-এ unique), `exam_date` |
| `subject_merges` | class default merge (first/second subject, rule override nullable) |
| `exam_subject_merges` | exam-এর merge - rule fully resolved; auto paper merge চিহ্নিত |
| `student_results` | `exam_id`, `subject_id`, `student_id`, `class_id`, `mcq_marks`, `written_marks`, `practical_marks`, `total_marks`, `is_absent`, `is_theory_absent`, `is_practical_absent`, `final_marks`, `final_full_marks`, `result_breakdown` |
| `student_merit_rankings` | `exam_id`, `student_id`, `section_id`, `total_marks` (grand-total attendance সহ), `attendance_marks` / `attendance_full_marks` (decimal nullable - rule-এর attendance part `grand_total` হলে), `gpa`, `grade`, `class_rank`, `section_rank` |
| `result_rules`, `result_rule_components`, `result_rule_classes` | rule (`target_exam_type_id`, `full_marks`, `full_marks_mode` (enum `ResultFullMarksMode`: `fixed` default / `subject`), `rounding`, `round_each_component`, `show_on_marksheet`, `show_on_tabulation_sheet`, `show_on_result_report`); component (`source` exam/attendance, `exam_type_id` nullable, `weight_percent`, `must_pass`, `count_method`, `best_n_count`, `attendance_method`, `attendance_input` (enum `AttendanceMarksInput`: `calculated` default / `manual_all` / `manual_per_subject`), `attendance_placement` (enum `AttendanceMarksPlacement`: `each_subject` default / `grand_total`), `max_marks` (decimal nullable - শুধু `grand_total`-এ), `attendance_slabs`, `use_common_attendance_steps` bool default false, `count_late_as_present`, `count_leave_as_present`, `pass_marks`, `sort_order`); class pivot - unique `(result_rule_id, class_id)` |
| `student_attendance_marks` | হাতে লেখা উপস্থিতির নম্বর - `exam_id`, `student_id`, `subject_id` nullable (null = সব subject; paper-এর নম্বর parent subject-এ রাখা), `marks` decimal(6,2), `entered_by`; index `(exam_id, student_id, subject_id)`। Model `StudentAttendanceMark` (activity log `student_attendance_mark`) |
| `grade_scales` | `letter_grade`, `min_mark`, `max_mark`, `grade_point`, `color` |
| `exam_notification_batches` | প্রতিটা Send Marks / Send Result batch-এর রেকর্ড (`audience`: all / selected / sms_not_received) |
| `exam_notification_recipients` | প্রতিটা batch-এ কোন student কোন subject (result-এ `subject_id` null) পেল, আর কোন `sms_log_id`-এ |
| `student_class_history` | promotion / academic history |

## ১.৩ Permission ও Authorization

Enum: `AcademicPermission` - `view_academic`, `create_academic`, `edit_academic`, `delete_academic`, `force_delete_academic`, `restore_academic`, `send_exam_notifications`, `class_teacher_edit_all_marks` (`teacher` role-এ ডিফল্টে দেওয়া, migration `2026_12_20_023216_grant_class_teacher_edit_all_marks_to_teacher_role`)। Trait: `app/Traits/Permissions/HasAcademicPermissions.php`।

**অবস্থা (ঠিক করা হয়েছে):** Academic Structure-এর সব Resource ও admin মার্কস এন্ট্রি পেজ এখন এই permission চেক করে (`AcademicPermissionTest`)।

| Class | গেট |
|---|---|
| `Pages\SubjectExemptions` (admin) | `canAccess()` → `view_academic`; Exempt Students / Delete → `edit_academic`। Teacher panel-এর পেজ: class teacher হলেই, শুধু নিজের class (action-এ class আবার যাচাই, নইলে 403) |
| `SubjectResource`, `GroupResource`, `ClassesResource`, `ExamTypeResource`, `ExamResource`, `ResultRuleResource` | `HasAcademicPermissions` - `HasEntityPermissions`-এর উপর বানানো, permission নাম `{action}_academic` (সব `get*AuthorizationResponse()` সহ) |
| `Pages\EnterStudentMarks` (admin) | `canAccess()` → `edit_academic`; Exam view-এর Enter Marks বাটনও admin panel-এ এই চেক মানে |
| `Pages\GradeScaleSettings` | `HasSchoolSettingsPermission` (দেখতে `view_school_settings`, save করতে `edit_school_settings`) |

ব্যতিক্রম: `ExamNotificationActions::canSend()` ঠিকভাবে `send_exam_notifications` এবং admin panel চেক করে; `canSendResult(Exam)` = `send_exam_notifications` এবং `ExamResultActions::canManage()` (admin panel, বা teacher panel-এ exam-এর class teacher)। Teacher-কে মার্কস বাকির রিমাইন্ড (`SubjectConfigsRelationManager::canRemindTeachers()`) = admin panel এবং `edit_academic`।

Teacher প্যানেলে marks entry ঠিকভাবে সীমিত - `Teacher\Pages\EnterStudentMarks::teacherCanEnterMarks()` → URL-এর `classId` exam-এর class হতে হবে, তারপর `ClassTeacherAccess::canEnterMarksOf($user, $exam, $subjectId)`: `TeacherProfile::isAssignedToTeach()`, অথবা `canEnterAllMarksOf()` (`class_teacher_edit_all_marks` permission **এবং** exam-এর class-এর class teacher) ও বিষয়টা exam-এর config-এ আছে; না হলে 403। `SubjectConfigsRelationManager::canEnterMarks()` একই মেথড ডাকে। টেস্ট: `ClassTeacherEditAllMarksTest`। Teacher প্যানেলের SubjectConfigs table-এ Create/Delete bulk action `isAdminPanel()` দিয়ে লুকানো।

## ১.৪ Subject ও Paper

- `parent_subject_id` দিয়ে paper → main subject। Main subject-এর paper থাকলে তাকে অন্য subject-এর paper বানানো যায় না (form-এ disabled)।
- Class syllabus-এ শুধু main subject থাকলেই paper-গুলো exam-এ ব্যবহারযোগ্য (`Subject::taughtInClass()`) - **শুধু `ClassLevel::College` ক্লাসে**। School ক্লাসের সাথে main subject-এর row এক (Class 1-5-এর Bangla, Class 9-10-এর Physics / Chemistry / Biology / Higher Mathematics / Accounting / Economics), কিন্তু সেখানে তার paper আসে না; school ক্লাসের syllabus-এ paper নিজে থাকলে (Class 9-এর Bangla 1st Paper) সেটা আসে। এই scope থেকে exam subject config, default subject config, schedule, merge ও teacher-subject dropdown তৈরি হয়। `ClassGroupSubject::recordsBySubjectForClass()` level দেখে না - সেটা শুধু exam-এ থাকা paper-এর group / type বের করে।
- Paper student-এর optional selection ও compulsory/optional type parent থেকে inherit করে।
- Paper syllabus-এ শুধু `Compulsory` হতে পারে: `SubjectsRelationManager::subjectTypeSelect()`-এর rule Assign Subject (`recordId`) ও Edit (`subject_id`) দুই জায়গায় non-compulsory paper আটকায়। উল্টোটাও আটকানো - `SubjectForm`-এর `parent_subject_id` rule: যে subject কোনো syllabus-এ non-compulsory, তাকে paper বানানো যায় না। ফলে main/4th তালিকা (`mainOptionalSubjectOptions()` ইত্যাদি) ও `student_optional_subjects`-এ কেবল parent থাকে।
- পুরনো ডেটা: `MoveOptionalPapersToMainSubjectAction` (migration `2026_12_04_164129_move_optional_subject_papers_to_main_subject`) non-compulsory paper row-কে parent-এ বদলায় (একই class+group-এ parent থাকলে row মোছে), আর `student_optional_subjects`-এর paper choice-ও parent-এ নেয় (একই student+class-এ parent থাকলে মোছে)। Compulsory paper row অপরিবর্তিত। `down()` কিছু ফেরায় না।
- একই exam-এ parent ও তার paper একসাথে নয় - `SubjectConfigsRelationManager::paperConflict()`।
- Exam-এর Subject Configs টেবিল (`SubjectConfigsRelationManager`) `->paginated(false)` - সব বিষয় এক পাতায়; admin (`EditExam`) ও teacher (`Teacher\Resources\Exams\Pages\ViewExam`) দুই প্যানেলে একই relation manager (টেস্ট: `ExamSubjectNameTest`, `TeacherEnterMarksRestrictionTest`)।
- Teacher panel-এ পুরো row-ই Enter Marks link: `->recordUrl()` → `resolveEnterMarksUrl()`, শুধু যেখানে `canEnterMarks()` সত্য (teacher-এর `ClassTeacherAccess::canEnterMarksOf()`); বাকি row-এ `null`। Admin panel-এ row link নেই (টেস্ট: `TeacherEnterMarksRestrictionTest`)।
- Subject list reorderable (`sort_order`) - marksheet ও result-এর বিষয়ক্রম।
- Import: `ImportSubjectsFromSpreadsheetAction::COLUMNS`, `MAX_ROWS = 300`, all-or-nothing; ফাইল ৫ MB; নতুন subject বিদ্যমানগুলোর পরে `sort_order` পায়।

## ১.৫ Class syllabus ও eligible students

### Class → Subjects (`SubjectsRelationManager`)

- Class edit পেজের Subjects ও Teacher Subjects (`TeacherSubjectsRelationManager`) টেবিল `->paginated(false)` - সব row এক পাতায়।
- Table-এর ডিফল্ট ক্রম: General (group ছাড়া) আগে, তারপর Science, Business Studies, Humanities (`ClassGroupSubjectDefinitions::SECONDARY_GROUPS`), অন্য group শেষে; প্রতিটা ব্লকে subject-এর ইংরেজি নাম অনুযায়ী। Attach dropdown-ও নাম অনুযায়ী।
- `Type` badge কলাম; Subject Type select-এ চার ধরন। "Main only" দিতে group লাগবে - All Groups subject কখনো main তালিকায় আসে না, তাই সেখানে validation error।
- **Main Subject Count** header action (class-এ group থাকলে) - প্রতিটা group-এর `main_optional_count` (০-১০)। ০ দিলে student form-এ main subject field দেখায় না। সংখ্যা না মিললে শুধু সতর্কতা, সেভ আটকায় না ([User Profile ৩.৭](03-user-profile.md#৩৭-optional-subject))।
- `ClassGroupSubject::mainOptionalSubjectOptions()` = group-এর `Optional` + `MainOnly`; `extraOptionalSubjectOptions()` = group-এর `Optional` + `ExtraOnly` + All Groups optional (একই subject-এর group row অগ্রাধিকার পায়)।
- Edit action-এ type বদলের সতর্কতা (সেভ আটকায় না): `before()` আগের `pivot->subject_type` রাখে, `after()` `FindSubjectTypeChangeWarningsAction::handle($classId, $groupId, $subject, $oldType, $newType)` ডেকে persistent warning notification দেখায়। Student = class-এর active student, group row হলে সেই group-এর; All Groups row হলে যে group-এর ওই subject-এর নিজস্ব row আছে তারা বাদ। বার্তা: Compulsory → chosen type হলে যাদের `student_optional_subjects` choice নেই; নতুন type-এ `canBeExtra()`/`canBeMain()` না মিললে সেই role-এর choice-এর সংখ্যা (stale choice মোছা হয় না)।
- একই subject একই class-এ একাধিক row-তে থাকতে পারে (যেমন Statistics: All Groups 4th only + Humanities Main only)। তাই table `allowDuplicates()` আর `Classes::subjects()` / `Subject::classes()`-এ `withPivot('id', ...)`। তালিকার সারির key = `class_group_subject.id`; তালিকার record-এ pivot relation থাকে না, pivot কলাম সরাসরি record-এ আসে - `syllabusRow()` দুটোই সামলায়। Edit / Remove নির্দিষ্ট row-এ খাটে; Bulk Remove নিজস্ব (`removeSyllabusRows()`, class + group + subject দিয়ে row মোছে), কারণ Filament-এর bulk detach এখানে pivot পায় না। `duplicateSyllabusRowRule()` Assign Subject (`recordId`) ও Edit (`subject_id`)-এ একই class + group (All Groups সহ, কারণ NULL group unique index আটকায় না) দ্বিতীয় row আটকায়। Test-এ table record key হিসেবে row id দিন।
- `allowDuplicates()`-এর কারণে Filament নিজে attach dropdown থেকে আগে যুক্ত subject বাদ দেয় না, তাই `recordSelectOptionsQuery()`-এ `assignedSubjectIdsQuery($groupId)` (একই class + একই `group_id`, NULL = All Groups / group ছাড়া class) `whereNotIn` দিয়ে বাদ যায়। `group_id` আসে `$action->getRawData()` থেকে; Assign Subject ফর্মে `group_id` field সবার উপরে ও `->live()`, তাই group বদলালে তালিকা বদলায়। অন্য group-এর row বাদ যায় না।
- Assign Subject-এর **Attach & attach another** footer action `extraModalFooterActions()`-এ নতুন করে বানানো, `->keyBindings(['mod+enter'])` (Ctrl/Cmd+Enter) - `CreateSubject`-এর মতো। Test: `ClassAssignSubjectHidesAssignedTest`।

### Eligible students

`ResolveEligibleStudentsForSubject::execute($classId, $subjectId, ?$sessionYear, ?$examId)` - marks sheet-এ কোন student আসবে:

- class-এর active student; `$sessionYear` দিলে (exam থেকে সবসময় `$exam->session_year`) শুধু সেই session-এর
- subject নির্দিষ্ট group-এর হলে শুধু সেই group-এর student
- optional subject হলে শুধু যারা `student_optional_subjects`-এ বেছে নিয়েছে
- `$sessionYear` দিলে সেই session-এর whole-year `student_subject_exemptions` (subject = syllabus record-এর subject, তাই paper parent-এর exemption মানে) বাদ; `$examId`-ও দিলে সেই exam-এর exemption-ও বাদ (১.৮গ)। সব exam-caller (`EnterStudentMarks` দুই panel, `CalculateMarksEntryProgressAction`, Question Bank) exam id দেয়

`executeForSubjects($classId, $subjectIds, ?$sessionYear, ?$examId)` একই নিয়মে একসাথে কয়েকটা subject-এর student দেয় (subject_id => students) - syllabus, optional choice ও student একবারই load হয়; `execute()` এটাকেই এক subject দিয়ে ডাকে। একটা exam-এর সব subject-এর জন্য (seeder ইত্যাদি) এটা ব্যবহার করুন।

Optional-এর role (`main_optional` / `extra_optional`) GPA হিসাবে আলাদা আচরণ পায় (১.১২)। `ResolveIsExtraOptionalSubject` paper-এর ক্ষেত্রে parent-এর role দেখে।

## ১.৬ Academic session

`App\Support\AcademicSession` - একমাত্র উৎস:

- `session_year` = session যে বছরে **শুরু** হয়
- School class: জানুয়ারি–ডিসেম্বর, label `2026`
- College class (`ClassLevel::College`): Institute Settings-এর college start month (ডিফল্ট জুলাই) থেকে, label `2026-27`
- `currentYearFor($class)`, `yearForDate()`, `periodFor()`, `label()`, `optionsFor()`
- `Classes::currentSessionYear()`, `sessionLabel()`

### ব্যাচ সেশন (SSC / HSC)

`session_year` সবসময় **শিক্ষাবর্ষ** (exam, fee, attendance, teacher assignment, `sittingExam()` - সব এটা দিয়ে)। Class 9-12-এর student-এর **ব্যাচ সেশন** (ভর্তি সেশন) আলাদা কলামে: `student_profiles.batch_session_year` - promotion-এ বদলায় না।

- `classes.batch_year` (`App\Enums\BatchYear`): `First` (Class 9, 11, offset 0), `Second` (Class 10, 12, offset 1), null (Class 1-8)। `ClassDefinitions` / `create:class` নতুন class-এ বসায়।
- `AcademicSession::label($year, $class)` - batch class হলে `batchLabel($year - offset)`, তাই Class 12-এর academic year 2026 → `2025-26`, Class 9-এর 2026 → `2026-27`। Exam, section, fee, teacher subject, dropdown, PDF - সব এখান থেকে। `AcademicSession::batchLabel()` সবসময় `YYYY-YY`।
- `Classes`: `hasBatchSession()`, `batchSessionForAcademicYear()`, `academicYearForBatchSession()` (= `max(batch + offset, currentSessionYear())` - পুরনো ব্যাচের repeater ও জুলাইয়ের আগে ভর্তি দুটোই ঠিক), `sessionColumnsFromEntered()` (form / Excel-এর মান → দুই কলাম), `enteredSessionFor()`, `enteredSessionOptions()`।
- `StudentProfile`: `session_label` = `batch_session_year` থাকলে batch label, নইলে class label। `saving` hook - batch class-এ `batch_session_year` null থাকলে নিয়মিত ব্যাচ বসায়। `scopeWithEnteredSession($class, $year)` - batch class-এ `batch_session_year` (backfill না হওয়া row-এ `session_year - offset`) দিয়ে খোঁজে।
- `PromoteStudentsAction::batchSessionAfterPromotion()` - অন্য class থেকে `First` class-এ ঢুকলে নতুন ব্যাচ (= নতুন `session_year`), `Second`-এ ওঠা বা Repeated-এ আগেরটাই, batch ছাড়া class-এ null।
- `transfer_certificates.batch_session_year` snapshot; `TransferCertificate::session_label`।
- পুরনো ডেটা: `php artisan students:fill-batch-session [--dry-run]` (`FillBatchSession`) - কোনো class-এ `batch_year` না থাকলে secondary-র প্রথম দুই group class ও college-এর প্রথম দুই class-কে First/Second ধরে; তারপর null `batch_session_year` ভরে - `student_class_history`-তে একই level-এর First class-এর সবচেয়ে পুরনো `session_year` (repeater), নইলে `session_year - offset`। আগে ভরা row বদলায় না। Migration নয় - user-এর সিদ্ধান্ত।
- টেস্ট: `BatchSessionTest`।

`ExamForm::mixesDifferentCurrentSessions()` - জানুয়ারি–জুনে college ও school-এর current session আলাদা থাকায় একসাথে multi-class exam তৈরি আটকায়।

### পরের বছরে গড়ানো exam (session-crossing)

একটা exam তার **নিজের session-এর** student নেয়, শুধু class নয় - `StudentProfile::scopeSittingExam($exam)` = `current_class_id = exam.class_id` **এবং** `session_year = exam.session_year`। তাই session 2026-এর SSC test (ডিসেম্বর–মার্চ) জানুয়ারিতে Class 10-এ promote হওয়া পরের ব্যাচকে marks sheet, marksheet, admit card, notification, student-এর exam তালিকায় আনে না। এটা ব্যবহার করে: `GenerateAdmitCardsForExamAction`, `GenerateMarksheetsForExamAction`, `ComposeExamSubjectMarksMessagesAction`, Question Bank marks action, `NotifiesExamResultPublished`, admin ও teacher `EnterStudentMarks`, student `ExamResultResource` / `StudentUpcomingExamWidget`।

`Exam::scopeInCurrentSessionOrCarriedOver()` - চলতি session-এর exam, **সাথে** আগের session-এর unpublished exam যার `end_date` চলতি session শুরুর (school / college আলাদা) পরে। Result publish না হওয়া পর্যন্ত এগুলো `PendingAlertsWidget`, `TeacherMarksPendingWidget` ও `TeacherUpcomingExamsWidget`-এ থাকে। Teacher-এর pending marks exam-এর নিজের session-এর `teacher_subjects` assignment-এর সাথে মেলানো হয়। টেস্ট: `SessionCrossingExamTest`।

## ১.৭ Exam lifecycle

1. **Create** (`CreateExam::handleRecordCreation`): একাধিক class বাছলে প্রতিটার জন্য `CreateExamAction` → `Exam::create` → `ApplyExamSubjectTemplatesAction` (class + exam type-এর default subject config কপি) → `CopySubjectMergesToExamAction` (class default merge কপি; subject config-এর পরে, যাতে paper merge হয়) → published হলে `notifyExamResultPublished()`। যেসব class-এ ওই exam type-এর default নেই, `CreateExam::afterCreate()` সেগুলোর নামসহ warning notification ("কিছু ক্লাসে বিষয় বসেনি") দেখায়।
2. **Subject configs** - default থেকে আসে, বা হাতে যোগ; দুটো paper এক exam-এ এলে auto paper merge।
3. **Schedule** - `exam_date` exam-এর `start_date..end_date`-এর মধ্যে; `subject_id` exam-এ unique।
4. **Marks entry**
5. **Calculate Rankings** (`ExamResultActions::calculateRankings()` → `CalculateExamRankings::execute`; `combined_marks_entry` চালু থাকলে আগে `ExamResultActions::combinedExamsToRank()`-এর unpublished source exam-গুলোর জন্যও, modal-এ `combinedExamsRankingNote()` ও `missingAttendanceMarksWarning()`)
6. **Publish** (`EditExam::handleRecordUpdate`, বা নির্দিষ্ট সময়ে নিজে থেকে - ১.৭ক): শুধু `false → true` হলে notify, আর তখন `PublishCombinedMarksEntryExamsAction` source exam-গুলো publish করে (notification ছাড়া)। class বদলালে ও unpublished থাকলে merge আবার কপি। Publish হলে marks entry lock (১.৮)।
7. **Send Marks / Send Result** - যেকোনো সময়, permission লাগে।

`EditExam` header actions: `ExamResultActions::calculateRankings()`, `ExamNotificationActions::sendResult()`, `ExamResultActions::attendanceTotals()` (→ current panel-এর `ExamAttendanceTotals?examId=`), Delete/ForceDelete/Restore। Teacher panel-এর `ViewExam` একই তিনটা action ব্যবহার করে - দেখায় শুধু exam-এর class teacher-কে (`ExamResultActions::canManage()`)।

Teacher `ExamResource::getRelations()` admin-এর relation manager-গুলোই নেয়: `SubjectConfigs`, `Schedule`, `SubjectMerges`, `MeritRankings`, `TabulationSheet`, `ExamReport`, `Marksheets`। `Schedule` ও `SubjectMerges`-এ trait `Filament\Resources\Exams\RelationManagers\Concerns\SharedWithExamClassTeacher` - `canViewForRecord()` = `ExamResultActions::canManage($exam)` (admin panel-এ সবসময় true) **এবং** parent। Result ট্যাব `MeritRankings`, `TabulationSheet`, `ExamReport` ও `Marksheets`-এ trait `SharedAsExamResult` - `canViewForRecord()` = `ExamResultActions::canViewResults($exam)` (admin panel-এ true; teacher panel-এ `ClassTeacherAccess::canSeeResultsOf()`: class teacher সবসময়, exam `is_published` হলে `taughtClassIds()`-এ class থাকা যেকোনো teacher) **এবং** parent। Marksheets ট্যাবে `generateMarksheets` ও `regenerate` (`MarksheetsTable::configure(..., canRegenerate:)`) শুধু `canManage()`-এ। টেস্ট: `TeacherExamResultVisibilityTest`। `Schedule` ও `SubjectMerges` নেয় `EditableByExamClassTeacher` (ওই trait + `isReadOnly(): false`, কারণ teacher panel-এ এগুলো `ViewRecord`-এ বসে, যেখানে Filament ডিফল্টে relation manager read-only করে)। Published exam-এ merge lock (`is_published`) দুই panel-এ একই। টেস্ট: `TeacherExamClassTeacherTabsTest`।

Notification settings (`exams` কলাম): `subject_marks_channels` (null = push only), `result_channels` (null = push + SMS), `notify_result_on_publish` (default true)। `ExamForm::channelsField()` null হলে default দিয়ে hydrate করে।

## ১.৭ক Scheduled result publish

- **সাধারণ সময়:** `ResultPublishSchedule` (`result_publish_schedules`) - exam type + session-এ একটা। Admin: Academic Structure → **Result Publish Schedule** (`ResultPublishScheduleResource`, `HasAcademicPermissions` → `*_academic`; Exams list / by-class page-এর header-এ লিংক)। Form: exam type (session-সহ unique), session, `publish_at` (`after('now')`); create-এ `created_by`। Table-এর **Classes** কলাম class-গুলোর অবস্থা গোনে (পাবলিশড / অপেক্ষায় / আটকে আছে / নিজস্ব সময়)। Activity log `exam`।
- **Class-এর নিজস্ব সময়:** `exams.scheduled_publish_at` - `ExamForm::scheduledPublishAtField()` (`Published` বন্ধ থাকলে দেখায়; বদলালে অতীত সময় নয়, অপরিবর্তিত পুরনো মান চলে), `CreateExamAction` / `EditExam` save করে।
- `Exam::effectiveScheduledPublishAt()` = নিজস্ব সময় ?? সাধারণ সময় - তবে exam সাধারণ সময়ের **পরে তৈরি** হলে null (শিডিউল তখনকার exam-গুলোকেই ধরে)। `Exam::isScheduledPublishBlocked()` = unpublished এবং `scheduled_publish_blocked_for` == কার্যকর সময় (নতুন সময় দিলে নিজে থেকেই আর blocked নয়)।
- **চালায়:** `exams:publish-scheduled` (`PublishScheduledExamResults`) প্রতি মিনিটে, `withoutOverlapping()` → `PublishScheduledExamResultsAction::handle()`। Due = unpublished exam যার কার্যকর সময় ≤ now এবং `scheduled_publish_handled_for` ≠ সেই সময়। প্রতিটা exam আলাদা:
  - `CalculateMarksEntryProgressAction`-এ কোনো বিষয়ের `pending > 0` (সাথে unpublished combined source exam-এরও - ১.৮খ), বা কোনো বিষয়ে eligible student নেই → **block**: `handled_for` = `blocked_for` = সময়, admin / super-admin-কে Filament database notification ("রেজাল্ট পাবলিশ আটকে আছে - {exam}", বাকি বিষয়সহ, exam edit লিংক)। মার্কস পরে এলেও নিজে থেকে publish হয় না (user-এর সিদ্ধান্ত) - হাতে Published, বা নতুন সময়।
  - নইলে **publish**: unpublished combined source exam ও exam-এর `CalculateExamRankings` → `is_published` true (+ `handled_for`) → `PublishCombinedMarksEntryExamsAction` → `NotifiesExamResultPublished`। Exception হলে `report()` করে block।
- হাতে unpublish (`EditExam`, true → false) করলে কার্যকর সময় পার হয়ে গিয়ে থাকলে `handled_for`-এ বসে - scheduler আবার publish করে না।
- Exams table: **Scheduled Publish** badge কলাম (সময়, বা লাল "আটকে আছে - মার্কস বাকি")।
- **ফল প্রকাশের তারিখ** - `exams.result_published_on` (date): scheduler-এর `publish()` বসায় `$exam->result_published_on ?? $publishAt->toDateString()` (আগে দেওয়া তারিখ থাকলে সেটাই)। বাকি সব publish (`EditExam`, `CreateExamAction`, model update) - `Exam::booted()`-এর `saving` hook: `is_published` false → true হলে আর `result_published_on` null হলে আজকের তারিখ (আগে দেওয়া তারিখ, বা আবার publish করলে আগের তারিখ, থেকে যায়)। `PublishCombinedMarksEntryExamsAction` source exam-এ নিজের তারিখ না থাকলে মূল exam-এর তারিখ দেয়। Form: `DatePicker` **Result Published On** - edit পেজে সবসময় (`visibleOn('edit')`; publish-এর আগেও, কারণ মার্কশিট আগে প্রিন্ট হয়; অতীত তারিখ চলে)। পুরনো published exam-এ null (backfill নেই)। `Exam::resultPublishedDate()` - `result_published_on`, না থাকলে unpublished exam-এ `effectiveScheduledPublishAt()` (exam-এর নিজের, নয়তো common schedule); locale-অনুযায়ী `translatedFormat('j F Y')` + `BengaliNumber::localize()`। `resultPublishedLabel()` (`__('Result Published').': '`, bn: ফল প্রকাশের তারিখ) - তারিখ ও schedule কোনোটা না থাকলে, published কিন্তু তারিখ null হলে, বা school setting `Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING` (`show_result_published_date`, ডিফল্ট `1`, `showsResultPublishedDate()`) বন্ধ হলে null। ছাপা হয়: marksheet-এ Academic Transcript table-এর নিচে বামে (`.result-published`), tabulation sheet-এর তিন view-এ subtitle-এর নিচে এক লাইনে - মাঝে `$partLegend`, ডানে তারিখ (`documents.partials.tabulation-legend-line`, ২৫/৫০/২৫% তিন ঘরের table), exam result report-এ subtitle-এর নিচে ডানে (`documents.partials.result-published-line`), `verify-marksheet`-এ "ফল প্রকাশের তারিখ" সারি (`DocumentLocale::using('bn')`)। টেস্ট: `PublishScheduledExamResultsTest`, `CombinedMarksEntryTest`, `MarksheetHeaderAndPhotoTest`, `ExamTabulationSheetTest`, `ExamResultReportTest`, `VerifyMarksheetTest`, `SchoolSettingsTest`।
- টেস্ট: `PublishScheduledExamResultsTest`, `ResultPublishScheduleResourceTest`।

## ১.৮ Marks entry ও StudentResult

`EnterStudentMarks`:

- URL param: `examId`, `subjectId`, `classId` (তিনটাই লাগবে, না হলে 404)
- `marksAbsencePerPart()` - subject-এ practical **এবং** (MCQ বা written) থাকলে absence অংশভিত্তিক (theory / practical)
- Validation: প্রতি অংশ `nullable|numeric|min:0|max:{config total}`
- Save: একটা query-তে existing row লোড, তারপর fill + save (updateOrCreate-এর N query এড়াতে)
- Lock (trait `Filament\Concerns\LocksPublishedExamMarks`): exam `is_published` হলে `isMarksEntryLocked()` true - view-এ সব input disabled, লাল banner, Save Marks-এর বদলে badge; `save()` ও `uploadMarksSpreadsheet` শুরুতে `refuseLockedMarksEntry()` (danger notification, কিছু save হয় না); upload action hidden, download থাকে। সব exam-এ প্রযোজ্য।
- Section ফিল্টার (দুই প্যানেলের Enter Marks, trait `Filament\Concerns\FiltersMarksEntryBySection`): `public string $sectionFilter` (`all` / section id / `none`), `wire:model.live`; mount-এ `initSectionFilter()` → `defaultSectionFilter()` (admin `all`; teacher page override - `teacher_subjects`-এ এই class + subject + session-এর সব row-এ `section_id` থাকলে নাম ক্রমে প্রথম section, নইলে `all`); অজানা মান `updatedSectionFilter()`-এ `all`। `getSectionFilterOptions($students)` - class-এর section (নাম ক্রমে), section-হীন student থাকলে `No Section`; class-এ section না থাকলে `[]` (ফিল্টার দেখায় না)। শুধু display filter: অন্য section-এর `<tr>` DOM-এ থাকে (`hidden` class), তাই `$marks` / খসড়া / `save()` সব student নিয়েই চলে - section বদলালে লেখা নম্বর হারায় না। `studentHasMarksErrors(id)` (error key `marks.{id}.*`, `attendanceMarks.{id}`, `combinedMarks.{exam}.{id}.*`) true হলে লুকানো সারিও দেখায়। `downloadMarksSpreadsheet` = `getStudentsInSectionFilter()`, file name-এ `getSectionFilterLabel()` (`BuildExamMarksSpreadsheetAction::fileName(exam, subject, ?section)`); upload সব eligible student নেয়। টেস্ট: `MarksEntrySectionFilterTest`।
- Excel (trait `Filament\Concerns\HasExamMarksSpreadsheetActions`, header action `downloadMarksSpreadsheet` / `uploadMarksSpreadsheet`, প্রতি action-এ page-এর `authorizeMarksEntry()` - admin `canAccess()`, teacher `teacherCanEnterMarks()`): `BuildExamMarksSpreadsheetAction` - sheet `Marks` = লুকানো `ID` (student_profiles.id), `Roll`, `Name`, `Section` (`LEADING_COLUMNS` = 4; নাম `Section` query থেকে, না থাকলে `-`; import header দিয়ে মেলায় তাই Section-হীন পুরনো ফাইলও চলে), তারপর `ImportExamMarksFromSpreadsheetAction::columnsFor()` (config অনুযায়ী `CQ (70)` / `MCQ (30)` / `Practical (25)`, ক্রম `ResolveCombinedMarksEntryExams::PARTS` (CQ → MCQ → Practical, Enter Marks পেজের মতো) - নাম `MarksheetLayout::markPartLabel(part, class)` থেকে, তাই class / school-এর মার্কশিট কলামের নাম; পুরনো ফাইলের `Written` header ও built-in নাম (`MCQ` / `CQ` / `Practical`) header-ও সংশ্লিষ্ট part-এ যায়, `Absent` অথবা per-part `Theory Absent` + `Practical Absent` Yes/No dropdown, manual per-subject attendance হলে `Attendance (max)`), saved marks আগে থেকে বসানো; very hidden sheet `Info` = `[exam_id, subject_id, class_id]`। Import (OpenSpout): Info না মিললে reject; header মেলে "(" এর আগের লেখা দিয়ে; খালি ঘর = আগের মান অপরিবর্তিত; বাংলা সংখ্যা (`BengaliNumber::toWestern()`); ID তালিকায় না থাকলে বা দুবার থাকলে error; absent অংশে নম্বর দিলে error; একটা error থাকলেও কিছু save হয় না (`DB::transaction`), সব error ফেরত (UI প্রথম ১৫টা দেখায়)। বদল না হলে row save হয় না, শুধু attendance লেখা থাকলে result row তৈরি হয় না; attendance → `SaveStudentAttendanceMarksAction` (parent subject-এ)। Combined entry (১.৮খ) থাকলে `columnsFor()`-এর শেষে key `combined.{exam_id}.{field}` / `combined.{exam_id}.is_absent` (header `Tutorial-1 (10)`, একাধিক part হলে `Tutorial-1 CQ (5)`, আর `Tutorial-1 Absent`); এই কলামগুলো optional (না থাকলে missing error নয়); locked (published) source exam-এর কলাম ধূসর, upload-এ উপেক্ষা ও `locked_columns`-এ নাম; বাকিগুলো `SaveCombinedExamMarksAction` দিয়ে একই transaction-এ। `handle()` এখন `combined` ও `locked_columns`-ও ফেরত দেয়।
- All-subjects Excel (exam page → Subject Configs relation manager header, দুই প্যানেলেই): `ExamAllSubjectsMarksSpreadsheetActions::group()` = `ActionGroup` "All Subjects Excel" → `downloadAllSubjectsMarks` / `uploadAllSubjectsMarks` (upload published exam-এ hidden ও server-side refuse)। বিষয় = `subjectIdsFor(exam)`: admin panel-এ `EnterStudentMarks::canAccess()` হলে সব config; teacher panel-এ `ClassTeacherAccess::canEnterAllMarksOf()` (class teacher + `class_teacher_edit_all_marks`) হলে সব, নইলে `teacher_subjects` (class + session) ∩ config; খালি হলে group hidden, action-এ 403। `BuildExamAllSubjectsMarksSpreadsheetAction` - sheet `Marks`: row 1 = `ID` / `Roll` / `Name` (row 1-2 merged) + বিষয়ের নাম (তার কলামগুলো জুড়ে merged), row 2 = part header (`columnsFor(config, perPart, null, [], class)` - attendance / combined কলাম নেই), data row 3 থেকে; student = `ResolveEligibleStudentsForSubject::executeForSubjects()`-এর union (roll ক্রমে), যে বিষয়ে student eligible নয় সেই ঘর ধূসর (`D1D5DB`) ও খালি; very hidden `Info` row 1 = `[exam_id, class_id, 'all-subjects']`, row 2 = প্রতি কলামের key `{subject_id}:{field}`। `ImportExamAllSubjectsMarksAction::handle(path, exam, subjectIds)` - Info / marker না মিললে, অথবা key তালিকা বা row 2 header এখনকার `subjectsFor()`-এর সাথে হুবহু না মিললে reject (নতুন করে download); প্রতি বিষয়ের ঘর `ImportExamMarksFromSpreadsheetAction::resolveRow()` (এখন public) দিয়ে যাচাই, error label `Row N (Roll x), {subject}`; ineligible ঘর পড়া হয় না; সব error থাকলে কিছুই save হয় না, নইলে এক `DB::transaction`-এ। ফেরত `saved` / `students` / `subjects` / `errors`।
- Browser draft (শুধু client-side, কোনো টেবিল নেই): `resources/views/filament/shared/marks-entry-draft-script.blade.php` - global `window.marksEntryDraft(storageKey)` Alpine data, view-এর root div-এ `x-data`। localStorage key `marks-entry-draft:{user_id}:{exam_id}:{subject_id}:{class_id}`, মান `{savedAt, entries}`; `entries` = শুধু যে ঘর server মান থেকে আলাদা (`data-draft-field="marks.{id}.mcq_marks"` / `attendanceMarks.{id}` / `combinedMarks.{exam_id}.{id}.written_marks` ইত্যাদি, প্রতি `input`/`change`-এ লেখা)। Baseline = `$wire.marks` / `$wire.attendanceMarks` / `$wire.combinedMarks` (সংখ্যা normalize, যেমন `45.50` = `45.5`)। পরের visit-এ এখনো আলাদা entry থাকলে banner (wire:ignore) - restore = `$wire.$set(key, value, false)` সব + `$commit()`, কখনো auto-fill নয়; discard = মুছে ফেলা। `save()` ও সফল Excel upload `marks-saved` event dispatch করে → baseline নতুন, draft মুছে যায় (restore/discard না করা পুরনো draft বাদে)। Event-এ `fields` (যেমন `['presentDays']`) থাকলে শুধু সেই group-এর baseline নতুন হয় - Attendance Totals পেজও এই script ব্যবহার করে ([Attendance ২.১১](02-attendance.md#২১১-exam-attendance-totals))। ৭ দিনের পুরনো draft purge। Unsaved থাকলে `beforeunload` prompt ও Back link-এ `confirmLeave()` (বাংলা confirm); footer-এ `অসংরক্ষিত: N জন` badge।

`StudentResult::booted()` saving hook:

- `is_absent` → দুই অংশই absent
- দুই অংশ absent → `is_absent = true` (যদি না `is_absent` নিজে বন্ধ করা হয়)
- theory absent → `mcq_marks`, `written_marks` null; practical absent → `practical_marks` null
- `total_marks` = তিন অংশের যোগ (২ দশমিক)

`StudentResult::markEntryAttributes()` form state → attributes রূপান্তর (view ও save দুই জায়গায় একই)।

`effective_marks` - weighted result থাকলে `final_marks`, না হলে `total_marks`।

## ১.৮ক Marks entry progress ও teacher reminder

কোনো টেবিল / migration নেই - সব হিসাব চলতি অবস্থা থেকে, প্রতি request-এ।

- `StudentResult::scopeWithEnteredMarks()` - "দেওয়া হয়েছে" = `mcq_marks` / `written_marks` / `practical_marks`-এর কোনোটা null নয়, অথবা `is_absent` / `is_theory_absent` / `is_practical_absent`। Enter Marks save খালি ঘরেও row বানায়, তাই শুধু row থাকা মানে entered নয়।
- `CalculateMarksEntryProgressAction`:
  - `handle(Exam, ?array $subjectIds)` → subject_id keyed `{config, subject_id, students, pending_students, eligible, entered, pending}`, `orderedBySubject()` ক্রমে। Eligible students = `ResolveEligibleStudentsForSubject::executeForSubjects()` (exam-এর `session_year` সহ - Enter Marks sheet-এর একই তালিকা)।
  - `teacherAssignments(Exam)` → exam-এর class + `session_year`-এর `teacher_subjects`, subject_id অনুযায়ী group।
  - `byTeacher(progress, assignments)` → teacher_id keyed `{teacher_id, user, teacher_name, section_names, eligible, entered, pending}`। `section_id` null assignment = পুরো class; না হলে শুধু সেই section-এর (`student_profiles.current_section_id`) student গোনা হয়।
- `SendMarksEntryReminderAction::handle(Exam, ?array $subjectIds)` - pending > 0 এমন প্রতি (teacher, subject)-এ একটা `MarksEntryReminderNotification`; নিজের section-এ pending 0 হলে teacher বাদ। ফেরত `{reminders, teachers, subjects_without_teacher}`। `lastRemindedAt(Exam)` - `notifications` টেবিল থেকে (`type` = notification class, `data->exam_id`) subject_id অনুযায়ী শেষ সময়। `reminderBody()` - বাংলা সংখ্যায় count।
- `MarksEntryReminderNotification` (`ShouldQueue`) - channel `database` + `PerDeviceWebPushChannel`; `viaConnections()` `database => sync` (bell entry ও **Reminded** কলাম queue-র অপেক্ষা ছাড়াই), push queued। Data-তে `exam_id`, `subject_id`; action URL teacher panel-এর `EnterStudentMarks` (`examId`, `subjectId`, `classId`)। শুধু manual - কোনো scheduled job নেই, SMS নেই।
- UI:
  - `SubjectConfigsRelationManager` (দুই panel): কলাম `marks_entry` (`entered/eligible` badge, danger / warning / success / gray, description "N জন বাকি") - teacher panel-এও। Admin-only: `teachers` (toggleable), `marks_entry_reminded_at` (`canRemindTeachers()`)। Filter `marks_pending` (toggle, `whereIn subject_id`)। Row action `remindTeacher` (pending > 0 হলে দেখায়, teacher না থাকলে disabled + tooltip), header action `remindAllTeachers` (কোনো subject pending থাকলে)। Progress / assignments / last reminded component-এর private property-তে প্রতি request-এ একবার লোড।
  - `ExamsTable` কলাম `marks_entry` - "N/M বিষয় বাকি" / "সম্পূর্ণ" / "-" (eligible 0 এমন subject গোনা হয় না); প্রতি row-এ `CalculateMarksEntryProgressAction::handle()`।
  - `App\Filament\Widgets\MarksEntryPendingWidget` (admin dashboard, sort 8, full width, view `filament.widgets.marks-entry-pending`) - `inCurrentSessionOrCarriedOver()`, unpublished, `start_date <= today`; `canView()` = `ExamResource::canViewAny()`। এর জন্য `FinanceOverviewWidget` sort 9, `IncomeExpenseChartWidget` sort 10।
  - `TeacherMarksPendingWidget` - এখন per student: teacher-এর নিজের section-এ pending > 0 হলেই দেখায় (আগে কোনো একটা `student_results` row থাকলেই subject "done" ধরা হতো)। Sublabel ":pending of :total students left"।
- Permission: remind = admin panel **এবং** `edit_academic` (নতুন permission নেই)। দেখা = Subject Configs / Exams-এর বিদ্যমান access।
- টেস্ট: `MarksEntryProgressTest`।

## ১.৮খ Combined marks entry (Tutorial-এর মার্কস মূল পরীক্ষার পেজে)

Result rule-এ তৈরি exam-এ (যেমন Half Yearly) `exams.combined_marks_entry` = true হলে rule-এর source exam-গুলোর (Tutorial-1, Tutorial-2...) মার্কস ওই exam-এর Enter Marks পেজ ও Excel-এ পাশাপাশি দেওয়া যায়। Data model বা weighted result-এর হিসাব বদলায় না - প্রতিটা কলামের মার্কস নিজের exam-এর `student_results`-এ যায়।

- Setting: `ExamForm::resultRuleSection()`-এ Toggle `combined_marks_entry` (source exam option থাকলে দেখায়); `EditExam::handleRecordUpdate()` save করে।
- `ResolveCombinedMarksEntryExams`:
  - `sourceExams(Exam)` - setting বন্ধ বা rule না থাকলে খালি; নাহলে rule-এর exam component-এর type (published হলে `result_rule_snapshot`, নাহলে live `ResultRule::forExam()`; নিজের type বাদ) → `ResolveExamResultSources::selectedExamIdsByType()` → `start_date`, `id` ক্রমে।
  - `entriesFor(Exam, subjectId)` → প্রতি source exam-এ `{exam_id, label, date, storage_subject_id, subject_name, is_shared_by_papers, parts, is_locked}`। Config খোঁজে subject-এ, না পেলে parent subject-এ (তখন `is_shared_by_papers` - দুই পত্রের পেজ একই row edit করে); config বা part না থাকলে entry বাদ। `parts` = `{written|mcq|practical}_marks => {label, max}` (`PARTS` ক্রমে - CQ, MCQ, Practical, Enter Marks পেজের মূল কলামের মতো)। `is_locked` = source exam `is_published`।
  - `labels()` - একই type-এ একাধিক হলে `Tutorial-1`, `Tutorial-2` (তারিখ ক্রমে), একটা হলে শুধু নাম।
- Page (admin + teacher): trait `Filament\Concerns\EntersCombinedExamMarks` - property `combinedMarks[exam_id][student_id] = {part fields..., is_absent}`, `getCombinedMarksEntries()` (`once()`), `loadCombinedMarks()`, `validateCombinedMarks()` (exam marks validation-এর পরে, attendance ও কোনো save-এর আগে; `max:` = source config total), `saveCombinedMarks()` (exam marks save-এর পরে)। View-এ Absent কলামের পরে প্রতি entry-র part কলাম + `{label} Absent` checkbox; locked entry-র input disabled ও header-এ "প্রকাশিত"।
- `SaveCombinedExamMarksAction::handle(entries, classId, marks, studentIds)` - locked entry বাদ; `attributesFor()` = saved row-এর ওপর entry-র part ও Absent বসিয়ে `StudentResult::markEntryAttributes(..., true)` (exam-এর নিজের পেজে দেওয়া part-wise absence থাকে, পুরো absent থেকে present করলে দুটোই খোলে); নতুন row শুধু কিছু দেওয়া থাকলে, existing row শুধু মান বদলালে save। Excel import-ও এটা ব্যবহার করে।
- Calculate Rankings ও Publish cascade: ১.৭ দেখুন (`ExamResultActions::combinedExamsToRank()`, `PublishCombinedMarksEntryExamsAction` - শুধু unpublished source exam, কোনো notification নয়; পরে আলাদাভাবে unpublish করা যায়)।
- Progress (১.৮ক) আলাদা কিছু লাগে না - মার্কস source exam-এর নিজের row-তে যায়।
- টেস্ট: `CombinedMarksEntryTest`।

## ১.৮গ বিষয় থেকে অব্যাহতি (Subject Exemptions)

একাডেমিক নিয়মে কোনো student কোনো subject-এ পরীক্ষা দেয় না - সেই subject তার GPA-র divisor, total marks ও overall pass/fail-এ গোনা হয় না।

- টেবিল / model: `student_subject_exemptions` / `StudentSubjectExemption` (১.২)। Scope `applyingTo($classId, $sessionYear, ?$examId)` = whole-year (`exam_id` null) + সেই exam-এর; `applyingToExam(Exam)`; `subjectIdsByStudentForExam(Exam)` → student_id → exempt subject id-গুলো (keyed)।
- **হিসাব কীভাবে বাদ যায়:** exempt student `ResolveEligibleStudentsForSubject`-এ বাদ (১.৫), তাই Enter Marks / Excel / combined entry / progress / Question Bank-এ আসে না এবং `student_results` row হয় না। `CalculateExamRankings` শুধু বিদ্যমান row থেকে হিসাব করে, তাই GPA = বাকি unit-গুলোর GP যোগফল ÷ বাকি unit সংখ্যা - ranking কোডে আলাদা branch নেই।
- `SaveStudentSubjectExemptionsAction::handle($classId, $sessionYear, $subjectId, $studentIds, ?$examId, ?$reason, ?User)` → `{created, exempted_student_ids, already_exempted, refused, cleared_results}`। Subject class syllabus-এ না থাকলে, exam অন্য class/session-এর হলে, বা class+session-এর কোনো student না থাকলে `ValidationException`। Student-এর syllabus row (group row আগে, নাহলে All Groups) `Compulsory` না হলে শুধু `main_optional` choice থাকলে অনুমতি - extra optional → `refused`। আগে থেকে প্রযোজ্য exemption → `already_exempted`। Whole-year exemption একই subject-এর one-exam exemption মুছে দেয়। Transaction-এর ভেতরে `clearUnpublishedResults()` - covered exam-গুলোর (whole-year = class+session-এর সব) মধ্যে **unpublished**-গুলোয় subject ও তার paper-এর `student_results` delete; published exam অপরিবর্তিত।
- `handleForSubjects($classId, $sessionYear, $subjectIds, ...)` - কয়েকটা subject-এ `handle()` এক transaction-এ (একটা `ValidationException` হলে কিছুই সেভ হয় না); ফেরত `{created, exempted_student_count, already_exempted, refused, cleared_results}`, একাধিক subject হলে তালিকার নামের পরে " - {subject}"। UI এটাই ডাকে।
- UI: trait `ManagesSubjectExemptions` - দুই ধাপ, `#[Url] public ?int $classId`: null হলে view (`filament.shared.subject-exemptions`) class card দেখায় (`getExemptionClassCards()` - class-এর current session-এর exemption ও student সংখ্যা, card link `getExemptionsClassUrl()`); থাকলে `mountManagesSubjectExemptions()` যাচাই করে class টা user-এর (`exemptionClassOptions()`-এ না থাকলে 404), table শুধু সেই class-এর (class কলাম / filter নেই), title `exemptionsPageTitle()` = "Subject Exemptions - {class}", form-এর `class_id` সেই class-এ disabled ও `dehydrated(false)` - action সবসময় `$this->classId` নেয়। `exemptionsTable()` (page-এর `table()` এটা ফেরত দেয়; trait-এর `table()` `InteractsWithTable`-এর সাথে collision করত), abstract `exemptionClassIds()` (null = সব class) ও `canEditExemptions()`। Header action `exemptStudents` (class → session (current, বদলানো যায় না) → `subject_ids` (multiple; `Compulsory` বা `canBeMain()` syllabus subject) → `exam_id` (খালি = সব exam) → `student_ids` (`ResolveEligibleStudentsForSubject::executeForSubjects()`-এর union, roll অনুযায়ী) → `reason`)। Table-এর record **`StudentProfile`** (student-প্রতি একটা row): `whereHas('subjectExemptions', scopeToOpenSession)` + সেই exemption eager load (`subject`, `exam.examType`, `exam.class`); শুধু class-এর current session (`currentExemptionSessionYear()` = `AcademicSession::currentYearFor()`), session কলাম / filter নেই, পুরনো session-এর row DB-তে থাকে। কলাম roll, `user.name`, `exempted_subjects` (`exemptedSubjectsLabel()` - subject একবার, `sort_order` অনুযায়ী; শুধু one-exam হলে বন্ধনীতে exam label), `exemption_reason` (distinct reason); সব কলামে `ResponsiveText::CLASSES`। Subject filter `whereHas` দিয়ে। Record action (দুটোই `iconButton()`, `canEditExemptions()`): `editExemptions` (pencil; form `subject_ids` = whole-session subject, `one_exam_exemptions` `TextEntry` শুধু দেখায়, `reason`) → `UpdateStudentSubjectExemptionsAction::handle($student, $classId, $sessionYear, $subjectIds, ?$reason, ?User)` → `{added, removed, refused, cleared_results}` (transaction: তালিকায় নেই এমন whole-session row delete, রাখা row-এ reason update, নতুন subject `SaveStudentSubjectExemptionsAction::handleForSubjects()` দিয়ে; one-exam row অপরিবর্তিত); `deleteExemptions` (trash, confirm) ও bulk `deleteExemptions` → `removeOpenSessionExemptions()` - student-এর current session-এর সব exemption (one-exam সহ) delete, student নয়। Relation `StudentProfile::subjectExemptions()`। `exemptStudents` form-এর `session_year` disabled ও `dehydrated(false)` - action সবসময় current session নেয়। Header action `downloadExemptionListPdf` ("Download PDF", শুধু class খোলা থাকলে, view অনুমতিই যথেষ্ট; class আবার যাচাই, নইলে 403) - abstract `exemptionPdfAsksForSession()`: admin `true` → modal-এ শুধু `session_year` (default current); teacher `false` → modal নেই, current session সরাসরি download। `BuildSubjectExemptionListPdfAction`: `students($class, $sessionYear)` student-প্রতি একটা row (roll, name, section, group, `subjects[]` - unique subject, `sort_order` অনুযায়ী), roll অনুযায়ী; `handle()` A4 portrait mPDF (`documents.subject-exemption-list`, school header; Applies To / Reason কলাম নেই); `fileName()` = `subject-exemptions-{class-slug}-{session}.pdf`। কোনো exemption না থাকলে download নয়, warning notification। Label `__()` - bn: "বিষয় অব্যাহতি", "অব্যাহতি" ইত্যাদি `lang/bn.json`-এ।
- Enter Marks: trait `ListsSubjectExemptStudents::getExemptStudentLabels()` (subject বা তার parent-এর exemption), শুধু `StudentProfile::active()` ছাত্র (sheet-এর মতোই; টেস্ট: `StudentSubjectExemptionTest`) - view-এ table-এর উপরে "অব্যাহতি (N): roll - name"।
- মার্কশিট: `BuildStudentMarksDetail::exemptRows()` - exam-এর config subject-গুলোর মধ্যে যেগুলোতে student exempt ও result নেই, প্রতিটা (merge হলে একবার, merge-এর নামে) একটা row: `is_exempt` true, marks / grade / `full_marks` null, `obtained_marks` 0 - তাই Obtained Marks-এর পূর্ণমানে যোগ হয় না। সব row-এ এখন `is_exempt` key; ক্রম `position_group` তারপর `subject_order` (subject `sort_order`, id)। `documents.marksheet` exempt row-এ subject cell + `$exemptColspan` (= `$markColumnCount`) জুড়ে `__('Exempted')`; `student-marks-detail` ও `verify-marksheet`-এ "অব্যাহতি"।
- Tabulation: `BuildExamTabulationSheetDetail` `mergeContext['exemptSubjectIds']`; cell-এ `is_exempt` (result নেই + exempt), দুই paper-ই না থাকলে merge cell-ও; তিনটা tabulation view-এ `__('Exempted')`।
- Exemption বদলালে ranking নিজে থেকে আবার হিসাব হয় না - Calculate Rankings চাপতে হয়।
- টেস্ট: `StudentSubjectExemptionTest` (`UpdateStudentSubjectExemptionsAction`-ও এখানে)।

## ১.৯ Subject outcome (pass/fail/grade)

`ResolveSubjectOutcome::execute($result, $config, $gradeScales)` → `{percentage, grade, is_fail}` - ranking ও marksheet দুটোই এটা ব্যবহার করে, তাই কখনো অমিল হয় না।

- Weighted result: percentage F হলে অথবা `must_pass` component-এ pass না হলে fail
- নিজের exam-এর result: absent (যেকোনো অংশে), F grade, overall `pass_mark` না পেলে, `check_*_pass` চালু অংশে pass mark না পেলে, অথবা `check_joint_pass` চালু থাকলে `joint_pass_parts`-এর দুই অংশের marks-এর যোগফল `joint_pass_mark`-এর কম হলে fail
- Joint pass: `ExamSubjectConfig::checkedJointPass()` (`{parts, pass_mark}` বা null) - `passesPartMarks()` অংশের নিজের pass mark-এর পরে এটাও দেখে, তাই একই বিষয়ে আলাদা pass, joint pass ও overall pass একসাথে খাটে। `checksPartPassMarks()` = কোনো part বা joint check চালু কিনা। Form: `ExamSubjectMarksFields::jointPassSection()` - অন্তত দুটো `*_applicable` অংশ থাকলে দেখায়, options শুধু applicable অংশের জোড়া, `joint_pass_mark` max = দুই অংশের total; toggle বন্ধ বা joint-এর কোনো অংশ বন্ধ করলে তিনটা field clear। Table-এ `Joint Pass` কলাম ("CQ + MCQ: 8")। কপি `ExamSubjectTemplate::MARKS_ATTRIBUTES` দিয়ে (Apply Class Default, Copy From Exam/Class)।
- Merged subject-এ joint pass: `MergedPassRule::EachPaper` বা `MergedComponentPassRule::EachPaper` হলে প্রতিটা paper-এর joint pass নিজে যাচাই হয় (`isPassedBy` / `passesPartMarks`); combined + combined-এ joint pass দুই paper মিলিয়ে হিসাব **হয় না** (user-এর সিদ্ধান্ত, এখনো লাগবে না)।
- Fail হলে grade সবসময় F

`GradeScale::fromMarks()` - **শুধু `min_mark` দেখে, বড় থেকে ছোট cascade** (`marks >= min_mark`, প্রথম match)। `max_mark` শুধু দেখানোর জন্য। এটা ইচ্ছাকৃত - 79.5-এর মতো ফাঁকে পড়া নম্বর যেন grade হারায় না। `max_mark`-কে lookup-এ আনা বা gap validation যোগ করার আগে product owner-এর সাথে কথা বলুন। `fromGpa()` একইভাবে `grade_point` desc-এ।

ডিফল্ট scale migration `2026_08_25_120000_create_grade_scales_table`-এ seed হয়: A+ ৮০/৫.০, A ৭০/৪.০, A- ৬০/৩.৫, B ৫০/৩.০, C ৪০/২.০, D ৩৩/১.০, F ০/০।

`GradeScaleSettings` save: অন্তত একটা row লাগবে; `min_mark > max_mark` হলে আটকায়।

## ১.১০ Subject merge

- Class default: `subject_merges` (`Classes → SubjectMergesRelationManager`); rule কলাম nullable = Institute Settings default
- Exam copy: `exam_subject_merges`, rule fully resolved; `CopySubjectMergesToExamAction` exam তৈরির সময়; `SyncClassSubjectMergesAction` class default বদলালে যেসব exam `has_custom_subject_merges = false` ও unpublished সেগুলোতে sync
- Exam-এ নিজে বদলালে `has_custom_subject_merges = true`; "Apply Class Default" action আবার কপি করে
- সর্বোচ্চ ২টা subject এক merge-এ (`MergesTwoSubjects`)
- Auto paper merge: একই parent-এর দুটো paper exam-এ এলে parent-এর নামে তৈরি; একটা paper সরালে মুছে যায়; admin মুছে দিলে আর ফেরে না (শুধু Apply Class Default-এ ফেরে)
- Student-এর group যদি দুটো paper-ই না নেয় (syllabus অনুযায়ী, result অনুযায়ী নয়), merge খাটে না - paper আলাদা গোনা হয়

Math (`ResolveMergedSubjectOutcome` - একমাত্র জায়গা):

```
merged % = (p1 + p2) / (full1 + full2) × 100  → rounding rule
grade    = rounded % থেকে
combined pass = rounding-এর আগের merged % ≥ Σ(pass% × full) / Σfull  (round 2 ঘরে তুলনা)
merit total-এ merged (converted) marks যায়, raw sum নয়
GPA-তে merge একটা subject
```

Rules: `MergedPassRule` (combined / each_paper), `MergedComponentPassRule` (combined / each_paper - শুধু combined pass-এ), `MergedAbsentRule` (fail / count_as_zero), `ResultRounding` (decimal / nearest / up / down)।

Result rule-এর must-pass অংশ (weighted paper, `StudentResult::hasWeightedResult()`):
- `each_paper` → প্রতিটা paper `ResolveSubjectOutcome` দিয়ে (`failsARequiredComponent()`), আগের মতো।
- `combined` → `ResolveMergedSubjectOutcome::passesRequiredComponentsCombined()`: দুই paper-এর `result_breakdown`-এর `must_pass` + `held` অংশ `exam:{exam_type_id}` (বা `attendance`) অনুযায়ী group; যৌথ % = Σ(`percentage` × w) / Σw, পাস % = Σ(`pass_percentage` × w) / Σw, w = ওই অংশের `exams[].total_marks`-এর গড় (এক exam হলে = (m1 + m2) / (T1 + T2))। এক exam-এর অংশে `exams[0].part_marks` (checked MCQ / written / practical-এর `obtained` / `required`) `component_pass_rule` অনুযায়ী যোগ করে, বা `parts_passed` দিয়ে প্রতি paper। `absent_rule = fail` হলে অংশের `is_absent` / `exams[].is_partly_absent` → fail। Attendance অংশ, বা `pass_percentage` ছাড়া পুরনো breakdown → প্রতি paper-এর `passed`।
- এর জন্য `CalculateWeightedResults::examPart()` breakdown-এ রাখে `pass_percentage`, আর `exams[]`-এ `pass_marks`, `is_partly_absent`, `part_marks`, `parts_passed` (`scored()` থেকে)।
- টেস্ট: `CombinedMergeMustPassTest`, `ResolveMergedSubjectOutcomeTest`।

## ১.১০ক Default subject config (exam_subject_templates)

- Model `ExamSubjectTemplate` (`Classes::examSubjectTemplates()`), UI `Classes → ExamSubjectTemplatesRelationManager` ("Default Subject Configs" ট্যাব) - `examType.name` দিয়ে grouped, `exam_type_id` filter। Form = exam type + subject + `ExamSubjectMarksFields::form()`; subject validation: একই class + exam type-এ duplicate নয়, আর `Subject::paperConflictAmong()` (মূল subject ও তার paper একসাথে নয়)।
- **শুধু exam তৈরির সময় কপি** (`CreateExamAction` → `ApplyExamSubjectTemplatesAction`), আর exam-এর Subject Configs-এ **Apply Class Default** action (admin panel, unpublished)। Template বদলালে কোনো exam-এ নিজে sync হয় না - merge-এর মতো `has_custom_*` flag নেই (user-এর সিদ্ধান্ত)।
- `ApplyExamSubjectTemplatesAction::handle(Exam)`: template-এ আছে কিন্তু exam-এ নেই → create (class-এ পড়ানো হয় না বা paper conflict হলে skip); exam-এ আছে (trashed সহ) → `ExamSubjectTemplate::MARKS_ATTRIBUTES` fill, trashed হলে restore; ওই subject-এ `student_results` থাকলে বদলায় না (`skipped_with_marks`); template-এ নেই এমন exam subject অপরিবর্তিত। ফেরত দেয় `{added, updated, has_template, skipped_with_marks, skipped_other}`।
- `CopyExamSubjectTemplatesAction`: `fromTemplates(sourceClass, sourceExamType, class, examType, ?subjectIds)` ("Copy From Class" - অন্য class বা একই class-এর অন্য exam type) ও `fromExam(Exam, ?classId, ?subjectIds)` ("Copy From Exam" - যেকোনো class-এর exam-এর subject config → owner class-এ ওই exam type-এর default)। Preview-এর জন্য `planFromTemplates()` / `planFromExam()` প্রতিটা subject-এর `SubjectCopyStatus` দেয় (Add / Update / Unchanged / NotTaught / PaperConflict)। একই subject-এর default থাকলে overwrite, বাকি default থাকে; class-এ পড়ানো হয় না বা paper conflict হলে skip; `subjectIds` দিলে শুধু সেগুলো। ফেরত `{copied, skipped}` (Unchanged গোনা হয় না)।
- "Copy From Class"-এর **From Class**-এ সব class আসে (আগে শুধু template-ওয়ালা class আসত, তাই কোনো class-এ default না থাকলে dropdown খালি থাকত); default নেই এমন class-এর label-এ "(Default নেই)" আর From Exam Type-এর helper text "Copy From Exam"-এ পাঠায়। "Copy From Exam"-এ এখন From Class (যেকোনো class) → Exam।

## ১.১০খ Exam থেকে exam-এ Subject Configs কপি

- UI: `Exams → SubjectConfigsRelationManager`-এর header action `copyFromExam` ("Copy From Exam"; admin panel, unpublished exam)। Form: `source_class_id` (সব class, default exam-এর class) → `source_exam_id` (`SubjectCopyPreview::examOptions()` - subject config আছে এমন exam, নিজেকে বাদ দিয়ে, label `{type} ({session}) - {start_date}`) → `update_existing` toggle (default on) → preview।
- `CopyExamSubjectConfigsAction::plan(source, target, updateExisting, ?onlySubjectIds)` প্রতিটা source subject-এর `SubjectCopyStatus` দেয়: target-এ নেই → `Add` (class-এ পড়ানো হয় না → `NotTaught`, paper conflict → `PaperConflict`); trashed → `Restore` (marks থাকলে `HasMarks`); আছে → `update_existing` off হলে `KeepExisting`, `MARKS_ATTRIBUTES` একই হলে `Unchanged`, target-এ `student_results` থাকলে `HasMarks`, নইলে `Update` (মোট নম্বর বদলালে `detail`)। `handle(source, target, subjectIds, updateExisting)` ticked subject-গুলোর plan আবার হিসাব করে চালায় → `{added, updated, skipped}`। Rules `ApplyExamSubjectTemplatesAction`-এর মতো।
- `App\Enums\SubjectCopyStatus` (label বাংলায়, `willCopy()` = Add / Restore / Update)।
- `App\Filament\Resources\Concerns\SubjectCopyPreview` - তিনটা copy modal-এর shared preview: `subject_ids` CheckboxList (status description রঙিন, `willCopy()` নয় এমন option disabled - CheckboxList নিজে থেকেই শুধু enabled option validate করে, error key `subject_ids.N`), source বদলালে `selectAll()` সব copyable tick করে, আর `copy_preview` TextEntry-তে গণনা। Plan প্রতি request-এ dependent field-এর মান অনুযায়ী একবার হিসাব হয়।
- Schedule ও subject merge কপি হয় না (user-এর সিদ্ধান্ত)।
- Group-ভিত্তিক আলাদা default নেই - class-এর সব group-এর subject এক তালিকায় (exam config-এর মতোই)।
- Activity log name: `exam_subject_template`।

## ১.১১ Weighted result (Result Rule)

`CalculateWeightedResults` (`CalculateExamRankings`-এর ভেতর থেকে চলে):

- Exam-এর type যদি class-এর কোনো ResultRule-এর `target_exam_type_id` হয় (`ResultRule::forExam()`)। একটা class-এ প্রতিটা target exam type-এর জন্য একটা করে rule থাকতে পারে (Half Yearly, Yearly, Test...) - `result_rule_classes`-এ unique `(result_rule_id, class_id)`, আর একই class + target দুইবার `classesTakenByOtherRules($classIds, $targetExamTypeId, $exceptRuleId)` আটকায়।
- Component দুই ধরনের (`result_rule_components.source`, enum `ResultComponentSource`): `exam` (exam type) ও `attendance` (rule-এ সর্বোচ্চ একটা, `exam_type_id` null)।
- **Exam component:** কোন exam গুনবে - `ResolveExamResultSources::selectedExamIdsByType()`: exam-এর `result_source_exam_ids` (admin-এর বাছাই) থাকলে সেটা, নাহলে default = একই class + session-এর ওই type-এর exam যাদের `start_date` <= target-এর `start_date`। Target-এর নিজের share সবসময় শুধু এই exam থেকে। প্রতি student × subject percentage; একাধিক exam → component-এর `count_method` (`all` = গড়, `best_n` = সেরা N-এর গড়; null হলে exam type config-এর); absent = ০।
- **Paper matching:** অন্য exam-এ একই subject না থাকলে - target subject paper হলে তার parent-এর config/result; target subject parent হলে ওই exam-এর তার paper-গুলো একসাথে (marks ও total যোগ, pass = সব paper-এ `isPassedBy`)।
- **Attendance component:** `ResolveResultAttendanceDays::tally()` একবারে class-এর হিসাব করে, `daysFor()` প্রতি student × subject: (১) এই exam-এর `StudentAttendanceSummary` (Attendance Totals) থাকলে সেটা আগে; (২) নাহলে `attendances` - `ResolveExamResultSources::attendanceFrom()` (exam-এর `attendance_from`, নাহলে session-এর প্রথম দিন) থেকে `attendanceTo()` (`attendance_to`, নাহলে exam `start_date`-এর আগের দিন)। Working days = class-এর distinct date; row না থাকা দিন absent। Present = `present` + (`count_late_as_present` হলে `late`) + (`count_leave_as_present` হলে `leave`)। `AttendanceSetting::attendance_mode` ClassWise হলে subject অনুযায়ী (paper ↔ parent একসাথে), Daily হলে সব subject-এ এক। Marks = `AttendanceMarksMethod::marksFor()` - `proportional` বা `slab` (`attendance_slabs` = `[{min_percent, marks}]`, সর্বোচ্চ যে ধাপে পৌঁছায়)। `must_pass` হলে marks >= `pass_marks`।
- **হাতে লেখা attendance (`attendance_input` ≠ `calculated`):** `CalculateWeightedResults::manualAttendancePart()` - day tally চলে না, `ResolveManualAttendanceMarks::marksFor()` থেকে `student_attendance_marks`। `manual_all`: `subject_id` null-এর নম্বর সব subject-এ। `manual_per_subject`: target subject-এর storage subject = parent ?? নিজে; নম্বর ÷ exam-এ ওই storage-এর config থাকা subject সংখ্যা (papers-এ সমান ভাগ - rule সব subject-কে নিজের full marks-এ scale করে, তাই প্রতি paper-এর part marks সমান)। Part marks-এর বেশি হলে cap। নম্বর না থাকলে ০, `held` = true, breakdown-এ `is_missing` true (`written_marks`, `attendance_input`-ও থাকে)। `must_pass` আগের মতো `pass_marks` দিয়ে। Limit (`maxMarks()`): part marks, per-subject parent-এ × paper সংখ্যা। `missing()` - target result আছে কিন্তু নম্বর নেই এমন (student, storage subject) গুনে subject-name অনুযায়ী; `ExamResultActions::missingAttendanceMarksWarning()` Calculate Rankings modal-এ দেখায়। `settingsFor()` published exam-এ snapshot, নাহলে live rule। `ResultRule::hasCalculatedAttendanceComponent()` false হলে ExamForm-এ `attendance_from` / `attendance_to` লুকানো। Input: `manual_per_subject` → `EnterStudentMarks` (admin + teacher, trait `Filament\Concerns\EntersAttendanceMarks`, `attendanceMarks` property, exam marks-এর আগে validate + save); `manual_all` → `ManagesExamAttendanceTotals::saveAttendanceMarks()` (আলাদা save, summary-কে ছোঁয় না)। দুটোই `SaveStudentAttendanceMarksAction` (খালি = delete, `max:` limit)।
- **বিষয়ের নিজের পূর্ণমান (`full_marks_mode` = `subject`):** snapshot-এ `full_marks_mode`। `CalculateWeightedResults::apply()` প্রতি target result-এ `$subjectFullMarks` = target exam-এর config `total_marks` (০ হলে rule full marks), `$scale` = subject full ÷ rule full; parts-এর marks ও `final_full_marks` এই subject full-এ। Attendance steps (`attendance_slabs.marks`) ও `pass_marks` × `$scale`; `manual_all` নম্বর × `$scale`; `manual_per_subject` নম্বর papers-এ প্রতিটার নিজের full marks অনুপাতে ভাগ (fixed mode-এ সমান ভাগ)। `ResolveManualAttendanceMarks::settingsFor()` `weight_percent`, `uses_subject_full_marks` দেয়; `maxMarks()` per-subject-এ = share × storage subject-এর papers-এর `total_marks` যোগফল। `grand_total` attendance-এ প্রভাব নেই। Form: `full_marks_mode` Select (live), Full Marks ও Share helper text বদলায়; table-এ "Each subject's own"। `ResultRuleForm`-এর সব helper text, section description, Share-এর নিচের নম্বর ও validation message admin-এর ভাষা যা-ই হোক বাংলায় (`self::bn()` = `__($key, $replace, 'bn')`; বাইরের text - `componentsProblem()`, `CommonAttendanceSteps` - `self::inBangla()` দিয়ে locale সাময়িক `bn`); label ভাষা অনুযায়ী।
- **সর্বমোট নম্বরে attendance (`attendance_placement` = `grand_total`):** কোনো subject-এর part নয় - `weight_percent` 0 (normalize), নম্বর `max_marks`-এর মধ্যে (`ResultRuleComponent::partMarks()` / `addsToGrandTotal()`; form-এ Share লুকানো, `max_marks` required, `manual_per_subject` option বাদ ও normalize-এ `manual_all`)। Snapshot-এ `attendance_placement`, `max_marks`; সাধারণ ধাপ / pass marks `max_marks`-এ scale। `CalculateWeightedResults::apply()` এই component বাদ দেয় (`ResolveGrandTotalAttendanceMarks::isGrandTotal()`), তাই breakdown-এ আসে না ও ভাগ redistribute হয় না। `ResolveGrandTotalAttendanceMarks::marksFor($exam, $studentIds)` exam-এর `result_rule_snapshot` থেকে প্রতি student: `manual_all` হলে `student_attendance_marks` (`subject_id` null, cap `max_marks`, নেই = ০ + `is_missing`); নাহলে `ResolveResultAttendanceDays` tally (class-wise-এ সব subject key একসাথে), `AttendanceMarksMethod::marksFor()`; rule-এর `rounding` প্রয়োগ হয় **না** - শুধু ২ দশমিকে `round()` (১৪.২৯ যেমন আছে তেমনই `total_marks`-এ); `passed` = `must_pass` ও working days > ০ হলে marks ≥ `pass_marks`, নাহলে null। `CalculateExamRankings::summarizeStudents()` এটা `total_marks`-এ যোগ করে (GPA-তে নয়), `attendance_marks` / `attendance_full_marks` / `is_attendance_fail` দেয়; ফেল হলে `is_overall_fail` true (GPA ০) কিন্তু `failed_subject_keys`-এ কিছু যোগ হয় না। `execute()` দুই কলাম `student_merit_rankings`-এ save করে। Display: `BuildStudentMarksDetail` summary-তে `attendance_marks` / `attendance_full_marks`, `obtained_marks` / `obtained_full_marks` ও 1st position obtained-এ যোগ (marksheet summary, `student-marks-detail`, `verify-marksheet`); `BuildExamTabulationSheetDetail` → `attendanceFullMarks` + row `attendance_marks` (Total-এর আগে "Att." কলাম, `partLabels()` থেকে বাদ); `BuildExamResultReport` - `failed_subject_count` ০ ফেল → `ATTENDANCE_ONLY_FAIL_LABEL` সারি / তালিকা, `partRows()`-এ এই part `is_attendance_fail` দিয়ে গোনা। `ResolveManualAttendanceMarks::settingsFor()`-এর `part_marks` = `max_marks`।
- **রেজাল্ট পেজে না-বদলানো অংশ:** `BuildStudentMarksDetail::components()` প্রতি অংশে `is_unconverted` দেয় - exam source, raw marks = converted marks ও raw total = `out_of` (২ দশমিকে) হলে true। `student-marks-detail` view (চোখ বাটন / শিক্ষার্থীর রেজাল্ট পেজ) তখন শুধু `95/100` দেখায়, `→` অংশ নয়; attendance অংশে (দিন বনাম নম্বর) কখনো true নয়। মার্কশিট PDF এই flag ব্যবহার করে না - Converted কলাম থাকে।
- **সাধারণ উপস্থিতির ধাপ:** `slab` + `use_common_attendance_steps` (`ResultRuleComponent::usesCommonAttendanceSteps()`) হলে component-এর নিজের `attendance_slabs` / `pass_marks` null থাকে; snapshot-এ `resolvedAttendanceSlabs($partMarks)` / `resolvedPassMarks($partMarks)` Institute Settings-এর টেবিল (`CommonAttendanceSteps::stepsFor()` / `passMarksFor()`) কপি করে, part marks (`weight_percent / 100 × full marks`) টেবিলের `outOf()`-এর সমান না হলে প্রতিটা ধাপ ও পাস নম্বর অনুপাতে scale (২ দশমিক)। Snapshot-এ `uses_common_attendance_steps` flag থাকে। Form toggle নতুন অংশে default চালু; মিল না থাকলে form-এ লাল `TextEntry` সতর্কবার্তা (`CommonAttendanceSteps::mismatchWarning()`) আর Create/Edit-এর পর persistent warning notification (`WarnsAboutCommonAttendanceSteps`) - save আটকায় না। `ResultRule::commonAttendancePartMarks()` সাধারণ ধাপের অংশের নম্বর দেয়।
- যে component-এ subject-এর exam-ই হয়নি, `contributes_to_target = false`, বা attendance-এর working days ০, তার weight বাকিদের মধ্যে আনুপাতিক ভাগ: `effectiveWeight = weight / heldWeight × 100`
- Weighted sum rule-এর full marks-এ; `round_each_component` হলে প্রতিটা অংশ আগে `rounding` অনুযায়ী round, তারপর মোট আবার round → `student_results.final_marks`, প্রতিটা component `result_breakdown`-এ (`source`, `name`, `marks`, `passed`...; attendance-এ `working_days`, `present_days`, `present_percent`)
- প্রতিবার শুরু থেকে হিসাব - পুরনো weighted result থাকে না
- Published হলে exam-এ রাখা rule snapshot দিয়ে হিসাব, পরে rule বদলালেও না বদলায়। Snapshot-এ component-এর resolved count method, attendance setting, `round_each_component` ও `display` থাকে; পুরনো snapshot-এ `source` না থাকলে `exam` ধরা হয়।

Validation (`ResultRule::componentsProblem()`): duplicate exam type নয়, attendance component একটার বেশি নয়, `grand_total` attendance-এ `max_marks` > 0, মোট ঠিক ১০০% (`grand_total` attendance বাদে), target type অবশ্যই component। Form থেকে save-এর আগে `ResultRuleComponent::normalizeFormData()` - attendance-এ exam field null, exam-এ attendance field null; সাধারণ ধাপ চালু থাকলে `attendance_slabs` ও `pass_marks` null। `resolvedFullMarks()` → `full_marks` অথবা Institute Settings `result_full_marks` (ডিফল্ট ১০০)।

**Exam form:** `ExamForm::resultRuleSection()` - শুধু edit-এ, `ResultRule::forExam()` থাকলে: `result_source_exam_ids` (CheckboxList, `ResolveExamResultSources::options()`; default টিক `defaultExamIds()`), `attendance_from` / `attendance_to` (rule-এ attendance থাকলে)। `EditExam::handleRecordUpdate()` এগুলো save করে।

**কোন কাগজে অংশ দেখাবে:** `result_rules.show_on_marksheet` (ডিফল্ট true), `show_on_tabulation_sheet`, `show_on_result_report` - `Exam::showsResultBreakdownOn($document)` (বর্তমান rule, rule না থাকলে snapshot-এর `display`)।
- Marksheet / student result: `BuildStudentMarksDetail::components()` বন্ধ থাকলে খালি।
- Tabulation: `BuildExamTabulationSheetDetail` - প্রতিটা mark cell-এ `mark_parts` (`written` / `mcq` / `practical` → নম্বর, অনুপস্থিত অংশে `ABSENT_MARK`, নম্বর না থাকলে null) ও `parts` (rule-এর **অন্য** অংশ, যেমন `T 12`; এই exam-এর নিজের component `isOwnPart()` দিয়ে বাদ); `partLegend` = C / M / P (নাম `MarksheetLayout::markPartLabel()`) + rule-এর অংশ। Short label = প্রতিটা শব্দের প্রথম অক্ষর; অন্য অংশ বা C / M / P-এর সাথে মিলে গেলে পুরো নাম। অনুপস্থিত part-এ নম্বরের জায়গায় `BuildExamTabulationSheetDetail::ABSENT_MARK` (`'A'`)।
- Tabulation টেবিল: তিনটা view-ই `documents.partials.tabulation-table` include করে (view-এ শুধু CSS, `$reservedColumnsPercent`; header ও লোগো `documents.partials.school-header` থেকে, `logoSheet` = `LogoSheet::TabulationSheet`, exam result report-এ `LogoSheet::ExamReport` - [13 - School settings](13-school-settings.md))। `columns[].mark_parts` = paper id → `examinedParts()` (config-এ যে `*_total` > ০; একটাও না থাকলে `written`), header-এ `MARK_PART_LETTERS`। প্রতি student দুই `<tr>`: C / M / P, তারপর `parts` + subject total; সব cell `$paperCell` (exempt / absent / এক অংশই total) হলে এক `<tr>` - খালি `<tr>` mPDF-এর টেবিল ভেঙে দেয়। Merged কলামের নাম `MarksheetLayout::label(MarksheetColumn::MergedTotal, $exam->class)`। টেস্ট: `ExamTabulationSheetTest`, `SubjectMergeResultTest`।
- Tabulation absent cell: তিনটা tabulation view (`tabulation-sheet-primary`, `-secondary`, `-secondary-grouped`) `is_absent` cell-এ `BuildExamTabulationSheetDetail::ABSENT_MARK` (`'A'`) ছাপে, "Absent" নয় - একটাই constant, admin ও teacher panel একই route / action ব্যবহার করে। টেস্ট: `ExamTabulationSheetTest`।
- Result report: `BuildExamResultReport::partRows()` - `must_pass` component অনুযায়ী `Failed in :part` row।

Rule-এর অংশ হওয়া exam type-এর subject config-এ "রেজাল্টে যোগ হবে?" toggle - `ResultRule::fedByExamType($classId, $examTypeId)` (target ছাড়া যেসব rule-এ type-টা component)।

## ১.১২ Ranking ও GPA

`CalculateExamRankings::execute(Exam)`:

1. Weighted result হিসাব
2. `summarizeStudents()` - প্রতি student `total_marks` (merged subject-এ `ResolveMergedSubjectOutcome`-এর `papers_marks` / `papers_full_marks` - দুই paper-এর নিজের নম্বর, converted `marks` নয়; তাই `BuildStudentMarksDetail`-এর `obtained_marks`-এর সমান, টেস্ট `SubjectMergeResultTest`), `gpa`, `is_overall_fail`, `is_fully_absent`, `failed_subject_count`, `failed_subject_keys` (`subject:{id}` / `merge:{id}`)। Exam result report-ও এটা ব্যবহার করে।
3. Ranking save + activity log `merit_ranking`

GPA:

```
GPA = min(5.00, (Σ GP of compulsory + main_optional units + additionalBonus) / count(compulsory + main_optional units))
additionalBonus = max(0, GP_extra − 2.0)          // ADDITIONAL_SUBJECT_GRADE_POINT_DEDUCTION
extra total     = max(0, marks − full × 40%)      // ADDITIONAL_SUBJECT_MARKS_DEDUCTION_PERCENTAGE
compulsory/main_optional fail বা absent → is_overall_fail, GPA = 0
extra optional fail → কোনো প্রভাব নেই (marksheet-এর obtained_marks-এও ০ যোগ)
exempt subject (১.৮গ) → result row নেই, তাই unit-ই নয় - divisor ও total থেকে বাদ
```

Rank (`calculateTieredRanks`):

- Tier 1: overall pass → `MeritRankOrder::compare()` অনুযায়ী sort: `gpa_first` = GPA desc, তারপর total_marks desc (ডিফল্ট); `total_marks_first` = total_marks desc, তারপর GPA desc
- Tier 2: overall fail → একই, tier 1-এর পরে offset (দুই order-এই fail student কখনো pass student-এর উপরে যায় না)
- Order: `MeritRankOrder::forClass($class)` = `classes.merit_rank_order` → school setting `merit_rank_order` (`MeritRankOrder::SETTING`, Institute Settings → Institute Settings → Result Settings → **Merit Position Order**, `ResultSettings` page) → `GpaFirst`। শুধু পরের Calculate Rankings-এ প্রযোজ্য - সেভ করা `student_merit_rankings` নিজে থেকে বদলায় না।
- RANK() style ties (১, ২, ২, ৪) - GPA ও total দুটোই সমান হলে
- সব subject-এ absent → rank নেই
- Section rank একই নিয়মে section-এর ভেতরে

## ১.১৩ Exam notification (marks / result)

`app/Filament/Resources/Exams/Actions/ExamNotificationActions.php` + `app/Actions/ExamNotifications/*`:

- `canSend()` = admin panel **এবং** `send_exam_notifications` (Send Marks, এক student-এর Send Result); `canSendResult(Exam)` = `send_exam_notifications` **এবং** `ExamResultActions::canManage()` (exam page-এর Send Result - admin, বা teacher panel-এ class teacher)
- `sendSubjectMarks()` (row), `sendSeveralSubjectMarks()` (header, subject checklist → প্রতি student এক মেসেজ), `sendResult()` (EditExam header; ranking লাগবে), `sendStudentResult()` (`MeritRankingsRelationManager` row - সেই student-কে `Selected` audience-এ)
- Audience (`ExamNotificationAudience` enum, modal-এ `audience` Radio + `student_ids` multi Select): `All`, `Selected` (options = `ComposeExamNotificationMessagesAction::studentOptions()` - marks আছে / ranking আছে এমন active student), `SmsNotReceived`
- `ComposeExamNotificationMessagesAction` audience resolve করে `ComposeExamSubjectMarksMessagesAction` (`$studentIds`, `$skipSubjectsByStudent`) / `ComposeExamResultMessagesAction` (`$studentIds`, `$skipStudentIds`)-কে ডাকে; send ও preview দুটোই এটা ব্যবহার করে
- "SMS পেয়েছে" = `ExamNotificationRecipient::receivedSms()` scope - `sms_logs.status` Pending বা Sent। Push কখনো গোনা হয় না; Failed / `sms_log_id` null = পায়নি। Subject marks-এ per subject skip হয় (message-এ শুধু না পাওয়া subject)
- `SendExamNotificationAction::recordRecipients()` প্রতিটা send-এ (All-ও) student × subject row লেখে; `SmsBatchResult::$batchId` (queued হলে) দিয়ে `sms_logs` থেকে `phone|message` মিলিয়ে `sms_log_id` বসায়। `ExamNotificationMessage::$smsSubjectIds` বলে কোন SMS text কোন subject বহন করে
- এই feature-এর আগের batch-এর recipients নেই - preview-এর `untracked_sent_at` এগুলো আলাদা সতর্কবার্তায় দেখায়, "পায়নি" হিসাবে এগুলো ধরা হয় না
- Preview: recipients, push, SMS count / parts / cost বনাম balance, ফোন নম্বর নেই এমন, মার্কস নেই এমন, শেষ পাঠানোর সময় (`All`-এ class-wide batch, `Selected`-এ `previously_sent` - প্রতি student-এর শেষ সময়, প্রথম ৫ জন), নমুনা
- `ExamNotificationChannel::availableFor($kind)` - `SmsSetting::isEventEnabled()` false হলে শুধু Push: modal-এ SMS checkbox ও `SmsNotReceived` option লুকানো, `send()` SMS বাদ দেয়; `ExamForm` channel field-এ SMS লুকানো, কিন্তু `dehydrateStateUsing` আগের সংরক্ষিত `sms` রেখে দেয়
- SMS অভিভাবকের নম্বরে (`BuildsStudentSms::studentPhone` - নিজের নম্বরে fallback); `SmsSetting` event (`ExamSubjectMarks` / `ExamResult`) চালু থাকতে হবে; `QueueSmsBatchAction` দিয়ে all-or-nothing
- প্রতিটা পাঠানো `exam_notification_batches`-এ - Subject Configs-এর **Marks Sent** কলাম এখান থেকে (`Selected` audience বাদে)
- Resend allowed (সতর্কবার্তা সহ)
- Notification class: `ExamMarksNotification`, `ExamResultPublishedNotification` (teacher-কে মার্কস বাকির রিমাইন্ড আলাদা - `MarksEntryReminderNotification`, [১.৮ক](#১৮ক-marks-entry-progress-ও-teacher-reminder)); trait `NotifiesExamResultPublished`
- `{failed_subjects}` placeholder ইচ্ছাকৃতভাবে বাদ (optional subject rule-এর কারণে গণনা নির্ভরযোগ্য নয়)

## ১.১৪ PDF

| PDF | Route | Action |
|---|---|---|
| Subject list | `subject-list.download?columns[]=&orientation=P\|L` | `BuildSubjectListPdfAction` |
| Exam schedule | `exams.schedule.download` (`pageSize` A5/A4, `subjectLanguage` en/bn) | `BuildExamSchedulePdfAction` |
| Tabulation sheet | `exams.tabulation-sheet.download` (orientation, pageSize, subjectLanguage, `section` = section id / `separate`; না থাকলে পুরো ক্লাস এক তালিকায়) | `BuildExamTabulationSheetPdfAction` + `BuildExamTabulationSheetDetail` |
| Result report | `exams.result-report.download` | `BuildExamResultReportPdfAction` + `BuildExamResultReport` |

**Tabulation sheet-এর সেকশন:** `BuildExamTabulationSheetPdfAction::handle(..., ?Section $section, bool $separateSections)` - ranking-এর `section_id` ধরে ভাগ করে প্রতি ভাগে `BuildExamTabulationSheetDetail::handle($exam, $rankings, $section)` চালায়, মাঝে `AddPage()`; সেকশন ছাড়া student শেষ পাতায়। অন্য class-এর section বা ranking ছাড়া section → 404। ফাইলের নামে `-Section-A` / `-section-wise`।

**ক্লাস টিচারের সিগনেচার:** `App\Support\ClassTeacherSignatures` - `forMarksheet($marksheet)` একটা path বা null, `forSheet($exam, ?$section)` পাশাপাশি বসার তালিকা (`path`, `label`)। `has_section` false বা mode `class_teacher` হলে `classes.class_teacher_id`; `by_section` হলে সেকশনের teacher (না থাকলে class-এর), টিক না থাকলে ফাঁকা। Marksheet-এ student-এর সেকশন `StudentProfile::sectionAndRollFor($exam)` থেকে (promotion-এর পর `student_class_history`)। Tabulation ও exam report-এর footer: `documents.partials.sheet-signatures`।

**একাধিক `WriteHTML()`-এর PDF-এ footer:** mPDF নতুন পাতায় আগের document-এর footer রেখে দেয়, তাই marksheet ও tabulation view-এ `<htmlpagefooter>`-এর পরে `<sethtmlpagefooter ... show-this-page="1" />` আছে - সরালে এক student-এর পাতায় আগের জনের টিচারের সিগনেচার বসবে।

mPDF সীমাবদ্ধতা: table cell-এ border-radius নেই, rowspan height ছড়িয়ে দেয় - floated div ব্যবহার করুন, hardcoded height নয়।

## ১.১৫ Activity log

- `ExamType` তৈরি: logging বন্ধ করে save, তারপর `activity('exam_type')` দিয়ে config সহ একটা custom log
- `StudentResult` নিজের label সহ log (student label cache `ActivityLogLabelCache`)
- Merit ranking calculate → `activity('merit_ranking')`
- টেস্ট: `ActivityLogExamTest`, `ActivityLogExamTypeActionTest`, `ActivityLogExamSubjectConfigTest`, `ActivityLogStudentResultTest`, `ActivityLogMeritRankingTest`, `ActivityLogClassRelationsTest`

## ১.১৬ Artisan command

| Command | কাজ |
|---|---|
| `php artisan create:class` | প্রতিটা level-এর (pre-primary / primary / secondary / college) ডিফল্ট ক্লাস তালিকা `firstOrCreate` দিয়ে - বিদ্যমান ক্লাস আবার তৈরি হয় না |
| `php artisan create:subject` | primary / secondary / college-এর ডিফল্ট বিষয় তালিকা (college-এ পত্রের Paper Of সহ - ১.১৬ক) |
| `php artisan attach:subject` | Science / Business Studies / Humanities group তৈরি (বাংলা নাম বিজ্ঞান / ব্যবসায় শিক্ষা / মানবিক - `SECONDARY_GROUP_NAMES_BN`; বিদ্যমান group-এর `name_bn` খালি থাকলেই বসায়), ক্লাসে link, এবং প্রতিটা বিষয় class + group-এ attach। অপশন: `--primary`, `--class-6-8`, `--secondary`, `--college` (Class 11-12, `ClassGroupSubjectDefinitions::college()`)। `--college` শেষে প্রতিটা group-এর `class_groups.main_optional_count` বসায়: `--main-optional="Humanities:3,Science:1"` দিলে সেটা, বাকি group-এর জন্য প্রশ্ন করে (ডিফল্ট = সংরক্ষিত মান; সর্বোচ্চ = ওই group-এর Main or 4th + Main only বিষয়ের সংখ্যা)। `--no-interaction`-এ প্রশ্ন না করে সংরক্ষিত মান রাখে |
| `php artisan exams:publish-scheduled` | সময় হয়ে যাওয়া scheduled result publish (১.৭ক) - scheduler প্রতি মিনিটে চালায় |

নতুন স্কুল দ্রুত সেটআপের জন্য এই তিনটা ক্রমানুসারে চালানো যায়। ডেটা আসে `ClassDefinitions`, `SubjectDefinitions`, `ClassGroupSubjectDefinitions` থেকে।

ব্যবহারের আগে `php artisan <command> --help` দেখুন।

### ১.১৬ক College বিষয় ও পত্র (`SubjectDefinitions::college()`)

`App\Support\SubjectDefinitions::college()` - HSC-র বিষয় তালিকা (৬১টা: ২০টা মূল বিষয় + তাদের ৪০টা ১ম / ২য় পত্র + Information and Communication Technology, বোর্ড কোডসহ যেমন Physics 1st Paper = `174`; মূল বিষয়ের `code` নেই)। `php artisan create:subject --college` এই তালিকা ব্যবহার করে।

- প্রতিটা মূল বিষয় তার পত্রের আগে থাকে। পত্রের `paper_of` = মূল বিষয়ের নাম; তৈরির সময় সেটা `parent_subject_id` (Paper Of) হয়ে বসে।
- Bangla ও English-এর পত্রেও `paper_of` আছে (Bangla 1st / 2nd Paper → Bangla, English 1st / 2nd Paper → English), তাই Tutorial / Half Yearly পুরো Bangla-য় নিলে তার নম্বর পত্র-ভিত্তিক পরীক্ষায়ও যায় (`CalculateWeightedResults`)। `ClassGroupSubjectDefinitions::college()`-এর compulsory তালিকায় তাই Bangla, English ও ICT - পত্র নয়। ICT একক বিষয়, পত্র নেই।
- প্রতিটা বিষয় `name` দিয়ে `firstOrCreate` - বিদ্যমান বিষয়ের কিছু বদলায় না, শুধু বিদ্যমান পত্রের `parent_subject_id` খালি থাকলে `paper_of` থেকে বসায় (`CreateSubject::linkToMainSubject()`; admin-এর বসানো Paper Of বদলায় না)। তাই secondary আগে চালালেও পরে `--college` চালালে Bangla / English পত্রে Paper Of বসে।
- `--secondary --college` একসাথে দিলে secondary আগে চলে, তাই একই নামের বিষয়ের (Bangla 1st / 2nd Paper, English 1st / 2nd Paper, Physics ইত্যাদি) কোড ও flag secondary তালিকা থেকে আসে।
- **বিদ্যমান ইনস্টলেশন:** কোনো data migration নেই (ইচ্ছাকৃত - Paper Of বসলে Class 6-10-এর exam-এও Bangla পত্রের merge paper-pair নিয়মে চলে, `SyncExamPaperMergesAction`)। Admin নিজে Bangla / English পত্রে Paper Of বসান, Class 11-12-এর syllabus-এ Bangla ও English যোগ করেন আর পুরনো চার পত্রের row সরান (user guide-এর "কলেজে Bangla ও English" অংশ)। Developer চাইলে `create:subject --college` (Paper Of বসায়) ও `attach:subject --college` (Bangla / English যোগ করে; পুরনো পত্রের row মোছে না) চালাতে পারেন।

## ১.১৭ টেস্ট

`ClassTeacherEditAllMarksTest`, `CombinedMergeMustPassTest`, `CalculateExamRankingsOptionalSubjectTest`, `CalculateExamRankingsPassFailTierTest`, `StudentSubjectExemptionTest`, `CalculateWeightedResultsTest`, `CollegeSubjectPapersTest`, `CollegeSessionDefaultsTest`, `EnterStudentMarksValidationTest`, `ExamMarksNotificationTest`, `ExamMarksSpreadsheetTest`, `ExamAllSubjectsMarksSpreadsheetTest`, `ExamResultPublishedNotificationTest`, `ExamResultReportTest`, `ExamScheduleRelationManagerTest`, `ExamSubjectConfigApplicableToggleTest`, `ExamSubjectJointPassTest`, `TeacherExamResultActionsTest`, `TeacherExamClassTeacherTabsTest`, `TeacherExamResultVisibilityTest`, `ExamMarksheetsTabTest`, `ExamSubjectNameTest`, `ExamSubjectTemplateTest`, `CopyExamSubjectConfigsTest`, `ExamTabulationSheetTest`, `TabulationSheetBySectionTest`, `SectionClassTeacherSignatureTest`, `GradeScaleSettingsTest`, `GradeScaleTest`, `MeritRankingsRelationManagerTest`, `PartAbsenceMarksEntryTest`, `PartialGroupMergeTest`, `ResolveEligibleStudentsForSubjectTest`, `ResolveMergedSubjectOutcomeTest`, `ResultRuleResourceTest`, `ResultRuleTutorialAttendanceTest`, `ManualAttendanceMarksTest`, `GrandTotalAttendanceMarksTest`, `ResultRuleSubjectFullMarksTest`, `RemovedExamSubjectTest`, `MarksEntryDraftTest`, `MarksEntrySectionFilterTest`, `MarksEntryProgressTest`, `CommonAttendanceStepsTest`, `StudentResultPassFailRulesTest`, `SubjectMergeResultTest`, `SubjectMergesRelationManagerTest`, `SubjectOrderTest`, `ClassAssignDropdownOrderTest`, `ClassAssignSubjectHidesAssignedTest`, `ClassGroupSubjectOptionalSubjectOptionsTest`, `CombinedMarksEntryTest`, `MultipleMainOptionalSubjectsTest`, `SessionCrossingExamTest`, `SubjectSpreadsheetImportTest`, `SubjectTypeChangeWarningTest`, `ClassSubjectsDuplicateRowsTest`, `TeacherEnterMarksRestrictionTest`, `TeacherExamClassListTest`, `ViewExamResultMarksDetailTest`, `CreateClassCommandTest`, `CreateSubjectCommandTest`, `AttachSubjectCommandTest`, `RenameCommerceGroupMigrationTest`, `PublishScheduledExamResultsTest`, `ResultPublishScheduleResourceTest`।

## ১.১৮ জানা সমস্যা ও সতর্কতা

1. ~~Authorization নেই~~ - ঠিক করা হয়েছে (১.৩): সব Academic resource `*_academic` permission চায়, admin marks entry `edit_academic` চায়।
2. `ClassesTable`-এ row-level Delete action নেই, কিন্তু bulk Delete/ForceDelete/Restore আছে।
3. ~~`Classes → SubjectsRelationManager`-এর `DeleteBulkAction` subject নিজেই মুছে দিত~~ - ঠিক করা হয়েছে: এখন শুধু `DetachBulkAction` (Remove) আছে (`ClassSubjectsBulkRemoveTest`)।
4. `ExamForm`-এর Class select `Classes::pluck()` - inactive class-ও দেখায়; `ListExams` card শুধু active class দেখায়।
5. ~~Exam publish হওয়ার পর marks entry বন্ধ হয় না~~ - ঠিক করা হয়েছে (১.৮): published exam-এর Enter Marks পেজ ও Excel upload lock (`LocksPublishedExamMarks`)। Combined entry-তে source exam আলাদাভাবে unpublish করে মার্কস বদলালে target-এর weighted result আবার Calculate Rankings না করা পর্যন্ত পুরনো থাকে।
6. `GradeScale` lookup ইচ্ছাকৃতভাবে `max_mark` উপেক্ষা করে (১.৯) - "ঠিক" করবেন না।
7. ~~একই subject দুটো row-তে থাকলে (All Groups + কোনো group) Class → Subjects-এ Edit/Remove ভুল row-এ যেত বা unique constraint error দিত~~ - ঠিক করা হয়েছে (১.৫): table `allowDuplicates()`, row id দিয়ে চেনা হয়।
8. ~~Class 9-10-এর exam / schedule / merge / teacher dropdown-এ Physics 1st Paper ইত্যাদি কলেজের পত্র দেখাত (main subject row কলেজের সাথে এক)~~ - ঠিক করা হয়েছে (১.৪): `taughtInClass()` এখন শুধু College ক্লাসে main subject-এর paper আনে।
