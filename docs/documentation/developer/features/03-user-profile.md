# ৩. User Profile ও Promotion - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/03-user-profile.md](../../user-guide/features/03-user-profile.md)

## সূচিপত্র

- [৩.১ কোড ফাইল](#৩১-কোড-ফাইল)
- [৩.২ Database টেবিল](#৩২-database-টেবিল)
- [৩.৩ Permission](#৩৩-permission)
- [৩.৪ Student তৈরি ও user account](#৩৪-student-তৈরি-ও-user-account)
- [৩.৫ Teacher / Staff তৈরি](#৩৫-teacher--staff-তৈরি)
- [৩.৬ Spreadsheet import](#৩৬-spreadsheet-import)
- [৩.৭ Optional subject](#৩৭-optional-subject)
- [৩.৮ Status ও তার প্রভাব](#৩৮-status-ও-তার-প্রভাব)
- [৩.৯ Promotion](#৩৯-promotion)
- [৩.১০ PDF](#৩১০-pdf)
- [৩.১১ টেস্ট](#৩১১-টেস্ট)
- [৩.১২ জানা সমস্যা ও সতর্কতা](#৩১২-জানা-সমস্যা-ও-সতর্কতা)

---

## ৩.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Student resource | `app/Filament/Resources/StudentProfiles/` - `StudentProfileResource`, `Schemas/StudentProfileForm`, `Schemas/StudentProfileInfolist`, `Tables/StudentProfilesTable`, `Pages/{ListStudentProfiles (class cards), StudentsByClass (?classId=), CreateStudentProfile, EditStudentProfile, ViewStudentProfile}`, `Widgets/GroupStudentCountsWidget`। `$recordTitleAttribute = 'registration_no'` (global search), কিন্তু `getRecordTitle()` override করে page heading / breadcrumb-এ `user->name` -> `name_bn` -> `registration_no` ক্রমে দেখায়। `StudentProfilesTable` filter: `status`, `current_class_id` (class নেই এমন তালিকায়), `current_section_id` (`has_section` class-এ, option শুধু ওই class-এর `sections`), `current_group_id` (`has_group` class-এ), `gender` (`Gender` enum), trashed |
| Student concerns | `Concerns/HasStudentImportActions`, `HasStudentCredentialsModal`, `HasResetPasswordAction` |
| Student actions (দুই প্যানেলে shared) | `Actions/DownloadStudentListAction` (`forClass()` fixed class, নইলে `classOptions()` থেকে class picker), `Actions/DownloadStudentProfileAction` (route `student-profile.download`) - দুটোই `Filament\Actions\Action` subclass |
| Teacher প্যানেল student | `app/Filament/Teacher/Pages/MyClassStudents`, `app/Filament/Teacher/Resources/StudentProfiles/` (`Pages/{CreateStudentProfile, EditStudentProfile, ViewStudentProfile}` - admin page extend করে) |
| Teacher resource | `app/Filament/Resources/TeacherProfiles/` - `TeacherProfileForm`, `TeacherProfileInfolist`, `TeacherProfilesTable`, `ListTeacherProfiles` (import, PDF list), Create/View/Edit |
| Staff resource | `app/Filament/Resources/StaffProfiles/` - একই কাঠামো; `EditStaffProfile`-এ Reset Password header action |
| নিজের প্রোফাইল (Admin প্যানেল) | `app/Filament/Admin/Pages/Auth/EditProfile` - admin: avatar, নাম, ইমেইল, signature, password; staff: পুরো self-service form (৩.৫) |
| Shared | `app/Filament/Resources/Concerns/CardNumberField` (তিন form-এর Card Number ঘর), `app/Filament/Resources/Concerns/ResponsiveText` (address field প্রতিটা form-এ inline; `same_address` toggle) |
| Promotion pages | `app/Filament/Pages/PromoteStudents` (landing, `?year=`), `PromoteStudentsForClass` (`?classId=&year=`, row action + fee collection), `BulkPromoteStudentsForClass` |
| Actions | `CreateStudentProfileAction`, `UpdateStudentProfileAction`, `CreateTeacherProfileAction`, `CreateStaffProfileAction`, `UpdateOwnStaffProfileAction`, `ResetStudentPasswordAction`, `ResetStaffPasswordAction`, `ImportStudentsFromSpreadsheetAction`, `ExportStudentsForUpdateAction`, `UpdateStudentsFromSpreadsheetAction`, `SaveStudentOptionalSubjectsAction`, `ImportTeachersFromSpreadsheetAction`, `BuildStudentImportTemplateAction`, `BuildTeacherImportTemplateAction`, `BuildTeacherClassSubjectsAction`, `PromoteStudentsAction`, `UndoStudentPromotionAction`, `CollectPromotionFeesAction`, `ResolveDefaultPromotionOptionalSubjects`, `FindDuplicateRollsAction`, `BuildStudentSubjectListAction`, `BuildStudentFeeSummaryAction`, `BuildClassStudentListPdfAction`, `BuildStudentProfilePdfAction`, `BuildTeacherListPdfAction` |
| Controllers | `ClassStudentListPdfController`, `StudentProfilePdfController`, `TeacherListPdfController` |
| Models | `StudentProfile`, `TeacherProfile`, `StaffProfile`, `Address`, `StudentOptionalSubject`, `StudentClassHistory` |
| Enums | `StudentStatus`, `EmploymentStatus`, `PromotionStatus`, `Gender`, `BloodGroup`, `Religion`, `AddressType`, `StudentListColumn`, `StudentListNameLanguage`, `TeacherListColumn` |
| Traits | `HasUserType`, `HasIdCardToken`, `HasRfidCard` (হাজিরার কার্ড নম্বর - [Attendance ২.৯ক](02-attendance.md)), `OrdersByUserName`, `OrdersByStudentRoll` |

## ৩.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `users` | `user_type`, `is_active`, `must_change_password` (এখন আর কিছু আটকায় না - ০.৬ দেখুন), `pin` (hashed), `signature` (admin/staff-এর স্বাক্ষর, `public` disk) |
| `student_profiles` | `user_id`, `student_id_no` (৮ ডিজিট), `name_bn`, `photo`, `roll_no`, `registration_no` (unsigned bigint - বোর্ডের ১০ ডিজিটের নম্বরও চলে; form ও import-এ `max_digits:15`), `session_year` (শিক্ষাবর্ষ), `batch_session_year` (Class 9-12-এর ব্যাচ সেশন, promotion-এ বদলায় না - [Academic ১.৬](01-academic-structure.md)), `current_class_id`, `current_section_id`, `current_group_id`, `admission_date`, `status`, ব্যক্তিগত তথ্য, `birth_certificate_no` (unique), `father_name_bn` / `mother_name_bn` (বাংলা) ও `father_name` / `mother_name` (ইংরেজি) - সব nullable, বাবা/মা/অভিভাবকের বাকি তথ্য ও ছবি, `guardian_phone`, `id_card_token`, soft delete |
| `teacher_profiles` | `user_id`, `phone`, `designation`, `department`, `qualification`, `joining_date`, `status`, `default_school_account_id`, `signature`, `id_card_photo_position`, `id_card_token`, ব্যক্তিগত তথ্য, soft delete |
| `staff_profiles` | `user_id`, `designation`, `joining_date`, `status`, `default_school_account_id`, `id_card_photo_position`, `id_card_token`, ব্যক্তিগত তথ্য, soft delete |
| `addresses` | polymorphic `addressable` (`AddressType` present / permanent) |
| `student_optional_subjects` | `student_id`, `class_id`, `subject_id`, `role` - class অনুযায়ী, promotion-এ পুরনো row মোছে না। Unique `(student_id, class_id, subject_id)` - একাধিক `main_optional` row চলে; `extra_optional` একটাই, সেটা `SaveStudentOptionalSubjectsAction` রক্ষা করে |
| `student_class_history` | promotion-এর আগের অবস্থা: `class_id`, `section`, `group`, `roll_no`, `session_year`, `batch_session_year` (nullable - Undo-তে ফেরত বসানোর জন্য; পুরনো row-এ null হলে `batchSessionForAcademicYear` দিয়ে হিসাব), `status` (`PromotionStatus`), remarks |

## ৩.৩ Permission

`ProfilePermission` - student / teacher / staff প্রতিটার `view`, `create`, `edit`, `delete`, `restore`, `force_delete`। তিনটা resource `HasEntityPermissions` ব্যবহার করে (permission নাম = `{action}_{table}`, যেমন `edit_student_profiles`)। `RolePermissionEnforcementTest` restore / force delete যাচাই করে।

**ঠিক করা হয়েছে:** `PromoteStudents`, `PromoteStudentsForClass`, `BulkPromoteStudentsForClass` এখন `RequiresPermission` trait দিয়ে নতুন `promote_students` permission চায় (`ProfilePermission::PROMOTE_STUDENTS`)। Production-এ `php artisan db:seed --class=PermissionSeeder` ও `permission:cache-reset` চালিয়ে role-এ permission দিতে হবে।

`class_teacher_promote_students` (`ProfilePermission::CLASS_TEACHER_PROMOTE_STUDENTS`) - teacher প্যানেলের Promote ([৩.৯খ](#৩৯খ-class-teacher-promotion))। Migration `2026_12_24_213001_create_class_teacher_fee_and_promotion_permissions` permission তৈরি করে, কোনো role-কে দেয় না (ডিফল্ট বন্ধ)।

## ৩.৪ Student তৈরি ও user account

`CreateStudentProfileAction::handle($data)` (transaction):

1. `birth_certificate_no` থাকলে এবং মিললে → `replaceExistingProfile()` - নতুন user তৈরি হয় না; profile আপডেট, password `password`, `must_change_password = true`
2. না হলে `User::create` - placeholder email `pending-{uuid}@placeholder.internal`, password `password`, `user_type = student`, `is_active`, `email_verified_at = now()`, `must_change_password = true`; role `student`; `Registered` event
3. `studentProfile()->create()` → `StudentProfile::created` event `student_id_no` বসায়
4. email → `std%05d@school.com` (profile id)
5. address ও optional subject save
6. `generated_student_id` / `generated_password` attribute সেট - Create page credentials modal দেখায় (Create → class list-এ session flash; Create & create another → একই পাতায় `mountAction`)

Form-এ `birth_certificate_no` live: create-এ মিললে disabled `student_id_no` field-এ পুরনো ID দেখায়। Edit-এ অন্য profile-এর সাথে duplicate হলে `Rule::unique` error; create-এ unique rule নেই (ইচ্ছাকৃত)।

বাবা-মায়ের নাম: কাগজে ছাপতে সরাসরি কলাম নয়, `StudentProfile::fatherNameIn('en'|'bn')` / `motherNameIn()` - সেই ভাষার নাম, না থাকলে অন্যটা। Certificate locale অনুযায়ী, ID card ও verify পেজ `'en'`। Form-এর ঘর `StudentProfileForm::parentFields()`; Guardian Info tab `StudentProfileInfolist::guardianInfoSchema()` - student-এর `MyProfile`-ও এটাই ব্যবহার করে। Create, edit ও Excel update তিনটাই `CreateStudentProfileAction::profileData()` দিয়ে কলাম বানায়; `$data`-তে বাবা-মায়ের নামের key না থাকলে আগের নাম থাকে। Migration `move_bangla_parent_names_on_student_profiles` আগের বাংলা অক্ষরের নাম `_bn` কলামে সরায়।

Photo: `public` disk, `student-profiles/photos`, `visibility('public')`, ৬০০×৬০০ contain resize। Photo না থাকলে PDF-এ gender অনুযায়ী placeholder।

Password reset - `ResetStudentPasswordAction` (`DEFAULT_PASSWORD = 'password'`): password `password`, PIN null। দুই জায়গা থেকে ডাকা হয়:

- Admin: `HasResetPasswordAction` (student profile পাতা)
- Class teacher: Teacher প্যানেলের `MyClassStudents` পাতা - শুধু যে class-এর class teacher (`Classes.class_teacher_id`), সেই class-এর student (Status filter, default Active); action-এর ভেতরে আবার class যাচাই করে 403 ([panels](../panels.md))

Class teacher student তৈরি / এডিট - `App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource` (navigation নেই, index নেই - `getIndexUrl()` `MyClassStudents`-এ ফেরায়):

- Per-class অনুমতি: `classes.class_teacher_can_create_students` / `class_teacher_can_edit_students` (default true, admin Class ফর্মে checkbox)। Class ID তালিকা: `MyClassStudents::classIdsWhereStudentsCanBeCreated()` / `classIdsWhereStudentsCanBeEdited()`।
- Authorization: `get{Create,Edit}AuthorizationResponse()` ওই তালিকা দিয়ে; delete সবসময় deny; `getEloquentQuery()` শুধু class teacher-এর class (অন্য class-এর record 404)।
- Form: admin-এর `StudentProfileForm::configure($schema, $allowedClassIdsUsing)` - Class select শুধু অনুমোদিত class (create-এ create-allowed, edit-এ edit-allowed)। Student ID `disabled` + `dehydrated(false)`।
- Pages admin page extend করে: `CreateStudentProfile` - class ও birth certificate যাচাই (অন্য class-এর student-এর birth certificate হলে `Halt`, নইলে `CreateStudentProfileAction` সেই student-কে টেনে এনে password রিসেট করত), credentials flash করে `MyClassStudents`-এ modal (`HasStudentCredentialsModal`); `EditStudentProfile` - header action নেই, নতুন class অনুমোদিত না হলে `Halt`।

**Admission fee wizard:** admin `CreateStudentProfile` এখন `CreateRecord\Concerns\HasWizard` + concern `App\Filament\Resources\StudentProfiles\Concerns\HasAdmissionFeeStep` (`CollectsFeePackages`, `CollectsFeePaymentWaivers` ব্যবহার করে)। `getSteps()`: "Student Info" (resource form-এর সব component, `afterValidation` → `prefillAdmissionFee()`) ও "Admission Fee" (শুধু `canCollectAdmissionFee()` = `create_fee_payments`)। Prefill: `fee_months` = পরের session-এ ভর্তি হলে `AcademicSession::startMonthFor()`, নইলে চলতি মাস; class-এর `default_fee_package_id` থাকলে package ও `FeePackage::structuresFor()`-এর structure; `amount_paid` = payable। Fee ঘর Promote modal-এর সাথে শেয়ার করা `CollectsFeePackages`-এর `feeCollectionDefaults()`, `amountReceivedInput()`, `paymentDetailInputs()` থেকে। Context = unsaved `StudentProfile` (`Classes::sessionColumnsFromEntered()`-এর session)। `handleRecordCreation()` - `splitAdmissionFeeData()` তারপর `DB::transaction` (student তৈরি + `collectAdmissionFee()` → `CollectPromotionFeesAction::handle()`, `with_previous_dues`/`waive_previous_dues` false)। কোনো structure না বাছলে শুধু student; amount ০ → শুধু invoice। `afterCreate()` → "Admission fee recorded" notification + slip link। Teacher `CreateStudentProfile` এটাকেই extend করে, তাই wizard পায়। Excel import-এ fee নেই। `CollectPromotionFeesAction::resolveLines()` এখন `feeDiscounts.discount` eager load করে (unsaved student-এ খালি relation)।

প্রথম লগইনে পাসওয়ার্ড বা PIN বদল আর বাধ্যতামূলক নয় ([architecture ০.৬](../00-architecture.md#০৬-অথেন্টিকেশন))।

## ৩.৫ Teacher / Staff তৈরি

`CreateTeacherProfileAction` / `CreateStaffProfileAction`:

- email দিয়ে বিদ্যমান user খোঁজে - থাকলে নতুন user নয়, শুধু profile (password দেওয়া থাকলেই বদলায়), role assign
- না থাকলে user তৈরি (`password` form থেকে, ডিফল্ট `password`), role `teacher` / `staff`
- ইমেইলের ঘর `TeacherProfileForm::accountEmailField($relation, $resource, $kind)` - দুই form-ই ব্যবহার করে। Create-এ সেই ইমেইলে একই ধরনের profile (soft delete সহ) থাকলে validation error, helper text-এ Edit পেজের লিংক (`canEdit()` হলে); action-ও `LogicException` দেয়। Hidden `user_found` (saved false) - password-এর required ও helper text-এর জন্য। টেস্ট: `ExistingProfileEmailTest`
- Teacher signature: `public` disk, `teacher-profiles/signatures`, ≤১ MB
- Staff user তৈরির সময় `email_verified_at = now()`, `Registered` event নেই - staff কখনো ইমেইল verify করে না (`User::hasVerifiedEmail()` staff-এর জন্য সবসময় true)

**Teacher / Staff list ও View পেজ:** দুই resource একই অংশ ব্যবহার করে (`app/Filament/Resources/Concerns/`):

- `EmployeeProfilesTable::configure($table, $extraColumns)` - `user.name` (default sort), `user.phone`, `user.email` (searchable), status; teacher-এ বাড়তি `qualification` (লুকানো)। Row URL = `ViewTeacherProfile` / `ViewStaffProfile` (`view_{table}`)।
- `CopyButton::suffix()` - TextColumn / TextEntry-র `->suffix()`-এ বসে; শুধু বাটনটাই কপি করে, তাই ঘরের বাকি অংশে ক্লিক row URL-এ যায়। `CopyButton::script()` `HasCopyToClipboardAction`-ও ব্যবহার করে।
- `ViewEmployeeProfile` (abstract page) - header-এ Back ও Edit (`edit_{table}`)।
- `EmployeeProfileInfolist` - `header()`, `tabs()`, `professionalEntries()`, `officeEntries($signatureAttribute)` (card number, salary account, signature: teacher-এ `signature`, staff-এ `user.signature`)। `TeacherProfileInfolist::tabs()` teacher প্যানেলের `MyProfile`-ও ব্যবহার করে; admin-এ বাড়তি office entry ও Classes & Subjects ট্যাব।
- `TitlesRecordByUserName` - View / Edit পেজের শিরোনামে নাম।
- `BuildTeacherClassSubjectsAction` (session না দিলে প্রতি class-এর চলতি session) `MySubjects`-ও ব্যবহার করে। শেয়ার করা view: `filament/shared/profile-header` (student View-ও), `filament/shared/teacher-class-subject-cards`, `filament/shared/copy-button`।

Teacher বনাম Staff form পার্থক্য: staff-এ `department`, `qualification` নেই।

Staff form-এর `phone`, `avatar`, `signature` সেভ হয় `users`-এ (`UpdateStaffProfileAction::ACCOUNT_FIELDS`): edit-এ খালি দিলে মুছে যায়, data-তে key না থাকলে আগেরটা থাকে; create-এ profile ছাড়া বিদ্যমান account-এর ক্ষেত্রে খালি ঘর আগের মান মোছে না। ছবি বদলালে `id_card_photo_position` = `null`। Teacher form-এর `phone`, `avatar` (`UpdateTeacherProfileAction::ACCOUNT_FIELDS`, `users`-এ) ও `signature` (`teacher_profiles`-এ) একই নিয়ম মানে। ছবির ঘর `TeacherProfileForm::avatarField($directory)` - teacher ও staff form আর দুই প্যানেলের `EditProfile` সবাই এটাই ব্যবহার করে; admin / staff-এর signature-এর ঘর `StaffProfileForm::signatureField()`। টেস্ট: `StaffAccountSelfServiceTest`, `TeacherIdCardTest`।

### Staff self-service ও password reset

- `Admin\Pages\Auth\EditProfile` - লগইন করা user-এর staff profile থাকলে পুরো form: Account (avatar → ID কার্ডের ছবি, নাম, ইমেইল **locked** (`disabled` + `dehydrated(false)`), phone, signature, password), Professional (`designation`, `joining_date`), Personal ও Address section (`TeacherProfileForm`-এর section reuse)। Staff profile না থাকলে (admin) ছোট form: avatar, নাম, ইমেইল, signature, password।
- Save: user-এর field parent-এ, বাকিগুলো `UpdateOwnStaffProfileAction` (`EDITABLE_FIELDS`: gender, date_of_birth, blood_group, religion, nationality, designation, joining_date + address)। Status ও salary account শুধু admin বদলায়।
- `EditStaffProfile` header-এ **Reset Password** (`ResetStaffPasswordAction`, password `password`) - শুধু `isAdmin()` / `isSuperAdmin()` / `super-admin` role-এ দেখায়।
- `Admin\Pages\Auth\RequestPasswordReset` - staff-এর ইমেইল দিলে reset লিংক পাঠায় না, "admin-এর সাথে যোগাযোগ করুন" warning দেখায়।
- Admin/staff-এর `signature` (`users.signature`, `public` disk `signatures/`, ≤১ MB) - `User::documentSignaturePath()` teacher হলে teacher profile-এর signature, না হলে user-এর; fee payment slip-এর Received By-তে ছাপা হয়।

## ৩.৬ Spreadsheet import

| Import | Action | `MAX_ROWS` | নোট |
|---|---|---|---|
| Students | `ImportStudentsFromSpreadsheetAction` | ১০০০ | ক্লাস পাতা থেকে হলে `class` কলাম ঐচ্ছিক; `birth_certificate_no` মিললে update; duplicate roll → warning (`FindDuplicateRollsAction`), block নয়; password `password` |
| Teachers | `ImportTeachersFromSpreadsheetAction` | ৫০০ | email unique (বিদ্যমান email চলবে না); `DEFAULT_PASSWORD = 'password'` |
| Subjects | `ImportSubjectsFromSpreadsheetAction` | ৩০০ | [Academic](01-academic-structure.md) দেখুন |

সব import all-or-nothing: যেকোনো row-এ error হলে কিছুই save হয় না, প্রথম ১৫টা error notification-এ। Template-এ `Instructions` শিট, boolean কলামে yes/no dropdown validation, text কলাম (phone, birth cert) Text ফরম্যাটে। Staff import নেই।

**Student-এর main optional কলাম:** `main_optional_subject_1` … `_N` (`MAIN_OPTIONAL_COLUMN_PREFIX`), N = সব class + group-এর সবচেয়ে বড় `main_optional_count` (update ফাইলে কোনো student-এর বর্তমান main subject সংখ্যার চেয়ে কম নয়)। প্রতিটা ঘর row-এর class + group অনুযায়ী dependent dropdown (OFFSET/MATCH - Excel ও LibreOffice-এ চলে, Google Sheets-এ নয়)। এক ঘরে কমা দিয়ে একাধিক subject → error। পুরনো এক-কলামের `main_optional_subject` header থাকলে পুরো ফাইল বাতিল (`LEGACY_MAIN_OPTIONAL_COLUMN`)। সংখ্যা না মিললে শুধু সতর্কতা।

**বাবা-মায়ের নাম:** `father_name_bn` / `mother_name_bn` কলাম ফাইলে না থাকলে (পুরনো ফাইল) `ImportStudentsFromSpreadsheetAction::parentNames()` `father_name` / `mother_name`-এর বাংলা অক্ষরের নামকে বাংলা নাম ধরে; অন্য ভাষার নাম data-তে থাকে না, তাই update-এ সেটা মোছে না। কলাম থাকলে খালি ঘর মানে মুছে ফেলা।

### Student bulk update (Excel)

Student তালিকা ও class পাতায় **Update (Excel)** action group (`HasStudentImportActions::studentUpdateActionGroup()`):

1. **Download Students File** - `ExportStudentsForUpdateAction`: class (class পাতা থেকে হলে লুকানো) ও ঐচ্ছিক section বেছে চলতি সেশনের active student-দের বর্তমান তথ্যসহ import template (`BuildStudentImportTemplateAction::build($class, forUpdate: true)`)। `roll_no`, `session_year`, `registration_no` number, বাকি সব Text। Class 9-12-এ `session_year` কলামে ব্যাচ সেশন (`Classes::enteredSessionFor()`)।
2. **Upload Updated File** - `UpdateStudentsFromSpreadsheetAction`: প্রতিটা row-এর student চেনা হয় class + section + session + `roll_no` দিয়ে (ঠিক একজন active student মিলতে হবে)। Session মেলানো হয় `StudentProfile::scopeWithEnteredSession()` দিয়ে - Class 9-12-এ ব্যাচ সেশন। খালি ঘর = সেই তথ্য মুছে ফেলা। একই student দুই row-এ, বা `birth_certificate_no` অন্য student-এর / ফাইলের অন্য row-এর হলে error। All-or-nothing, `MAX_ROWS` (১০০০) সীমা; নতুন student কখনো তৈরি হয় না।
3. Save হয় `CreateStudentProfileAction::updateFromSpreadsheet()` দিয়ে - photo, status, roll, class, section, session বদলায় না; নাম, ব্যক্তিগত/অভিভাবকের তথ্য, address ও optional subject বদলায়।

বড় import-এর আগে device auto-enroll বন্ধ রাখার কথা বিবেচনা করুন (`ATTENDANCE_AUTO_ENROLL`)।

## ৩.৭ Optional subject

- Form-এ `main_optional_subject_ids` (multiple select) ও `extra_optional_subject_id`
- Main subject সংখ্যা: `class_groups.main_optional_count` (ডিফল্ট ১; Class → Subjects → **Main Subject Count**)। ০ হলে main field লুকানো; `maxItems` = এই সংখ্যা। সংখ্যা না মিললে শুধু warning (`ClassGroup::mainOptionalCountWarning()` helper text, সেভের পর `notifyMainOptionalCountMismatch()` persistent notification) - সেভ আটকায় না
- Main তালিকা: `ClassGroupSubject::mainOptionalSubjectOptions()` - শুধু group-এর নিজস্ব `Optional` ("Main or 4th") ও `MainOnly` row; "All Groups" subject কখনো main-এ আসে না
- 4th তালিকা: `extraOptionalSubjectOptions()` - group-এর `Optional` ও `ExtraOnly` + "All Groups"-এর optional; একই subject-এর group row থাকলে সেটাই অগ্রাধিকার পায়; `Rule::notIn(main)`
- সেভ: `SaveStudentOptionalSubjectsAction` - ওই class-এর বাদ পড়া choice মোছে, একই subject main-এ থাকলে extra হিসেবে বাদ
- `student_optional_subjects`-এ class অনুযায়ী সংরক্ষিত - promotion নতুন class-এর জন্য নতুন row, পুরনো ইতিহাস থাকে
- Paper-এর ক্ষেত্রে student শুধু parent বেছে নেয়; paper role inherit করে
- View পেজের **Subjects** ট্যাব (`BuildStudentSubjectListAction`): college class-এ (`Classes::isCollege()`) যে subject-এর paper আছে তার জায়গায় paper-গুলোর নাম (Biology 1st Paper, Biology 2nd Paper); paper না থাকলে subject-এর নিজের নাম। School class (Class 9-10) একই মূল subject ব্যবহার করে কিন্তু তার paper নয় (`Subject::scopeTaughtInClass()`-এর নিয়ম), তাই সেখানে সবসময় মূল নাম (Physics)। নিয়মটা এক জায়গায় - `Subject::displayNamesWithPapers()` (paper-এর ক্রম `papers()` relation-এর `ordered()` scope থেকে); ছাত্রের বিষয় যেখানেই দেখাতে হবে এটাই ব্যবহার করো, বেশি subject হলে `papers` eager load করো

## ৩.৮ Status ও তার প্রভাব

| Status | Device enrollment (`ApplyProfileStatusToEnrollmentsAction`) | অন্যান্য |
|---|---|---|
| `active` | removal বাতিল / restore | সব তালিকা |
| `graduated`, `transferred` | auto queue, ২৪ ঘণ্টা grace | marks, attendance, invoice তালিকা থেকে বাদ |
| `dropped`, `inactive` | admin approval | একই |
| Employee `resigned`, `terminated`, `retired` | admin approval | attendance ও salary তালিকা থেকে বাদ |

`StudentProfile::scopeActive()`, `scopeFormer()`, `inCurrentSession()`।

## ৩.৯ Promotion

`PromoteStudentsAction::handle()` (transaction), প্রতি student:

1. `StudentClassHistory::create` - আগের class, section, group, roll, session, `PromotionStatus`, remarks। তার আগে `removeStaleLeavingHistory()` - student Active অথচ একই session-এ Graduated / Transferred / Dropped (`PromotionStatus::LEAVING_VALUES`) row থেকে গেলে (profile থেকে হাতে Active করা) সেটা মোছে, কারণ `student_id + session_year` unique
2. Promoted / Repeated → `current_class_id`, section, group, `roll_no` = নতুন, `session_year + 1`, `batch_session_year` (`batchSessionAfterPromotion()` - নতুন স্তরে নতুন ব্যাচ, নইলে আগেরটা), status active; নতুন class-এর optional subject save (`SaveStudentOptionalSubjectsAction`, একাধিক main)
3. Graduated / Transferred / Dropped → `StudentStatus` সেই অনুযায়ী (status observer → device enrollment)

Default মান (`PromoteStudentsForClass`, `BulkPromoteStudentsForClass`):

- Target class: Promoted → পরের active class (`order` অনুযায়ী); কোনো পরের class না থাকলে (terminal class) null - graduating, নিজের class-এ fallback করে না
- Group: target class-এ একই group থাকলে সেটিই
- Optional: `ResolveDefaultPromotionOptionalSubjects` - group একই থাকলে আগের class-এর সব main + 4th choice (target class-এর pool-এ থাকলে); single ও bulk দুই পাতাতেই একাধিক main subject বাছাই, সংখ্যা না মিললে শুধু warning
- Roll: `Classes.promotion_roll_policy` - `merit` → এই class-এর Main exam-এ সেই session-এর class rank (না থাকলে খালি; পুরনো roll fallback নয়); `keep_current` → বর্তমান roll; `merit_then_serial` → নিচের "Roll booking"
- Roll booking (`merit_then_serial`, `ResolvePromotionRollAction`, একটা instance প্রতি request - ফলাফল memoize): পাস/ফেল ও rank আসে সংরক্ষিত `student_merit_rankings` থেকে (`class_rank` আছে ও `gpa` > 0 = পাস; promote-এর পরেও একই থাকে), ফেল বিষয়ের সংখ্যা শুধু দেখানোর জন্য `CalculateExamRankings::summarizeStudents()`। `scopeFor()` - class-এর `promotion_roll_scope` (`PromotionRollScope`: `class` / `section` / `group`), target class-এ section/group না থাকলে `class`। `meritRoll()` - Promoted ও পাস → class rank (section scope-এ section rank)। `reservedCount()` - target class-এর ঠিক নিচের active class (feeder)-এর আগের session-এ পাস করা ছাত্রের সংখ্যা (section scope-এ feeder-এর একই নামের section-এর)। `bookedUpTo()` = max(reserved, target class + নতুন session [+ section]-এর active ছাত্রদের সর্বোচ্চ roll); `suggestedRoll()` = merit roll, নইলে bookedUpTo + 1 (Repeated-এ `promotion_repeat_next_roll` false হলে null)। `isLocked()` - পাস করা Promoted ছাত্র ও `promotion_passed_roll_editable` false → modal-এ `readOnly`, submit-এ merit roll জোর করে বসে। `conflict()` - নিজের merit roll ছাড়া ≤ reserved বা bucket-এ অন্য কারও roll (bulk-এ `$takenInBatch`); `promotion_booked_roll_action` (`BookedRollAction`) `block` → modal-এ field rule error / bulk-এ danger notification ও promote হয় না, `warn` → promote হয়ে warning notification। Section scope-এ default `section_id` = target class-এর একই নামের section; modal-এ status/class/section বদলালে roll আবার বসে (`refillBookedRoll()`)। Bulk: `fillBookedRolls()` - পাস merit roll (`lockedRolls`), বাকিরা class rank ক্রমে bucket-এর পরের ফাঁকা roll। Group scope: header action `renumberRollsByGroup` → `renumberByGroup()` - পরের class + session-এর প্রতি group-এ আগে source class-এ পাস করা ছাত্র (class rank ক্রমে), তারপর বাকিরা বর্তমান roll ক্রমে, roll 1 থেকে। Modal-এ `previous_result` (Pass/Fail, ফেল বিষয়, GPA, class/section rank) ও `roll_booking` ("X পর্যন্ত বুক হয়েছে → পরের রোল: Y"); table-এ toggleable `main_exam_result` ও `main_exam_merit_rank` কলাম
- Validation: Promoted/Repeated-এ target class ও roll বাধ্যতামূলক; main ≠ extra optional
- Duplicate roll (একই class + section + session) → warning notification, block নয়
- Fee default বকেয়া → confirmation-এ সতর্কবার্তা (`FeeDefaultActions::defaultedDuesWarning`), block নয়

Row action-এ ঐচ্ছিক fee collection (`CollectPromotionFeesAction`, form-এর অংশ `CollectsFeePackages` concern থেকে): ঐচ্ছিক `fee_package_id` (প্যাকেজের ফি প্যাকেজ ক্রমে, পুরনো বকেয়া একই রসিদে - [Fee & Finance ৪.৭ক](04-fee-and-finance.md#৪৭ক-fee-package-ও-পুরনো-বকেয়া-মওকুফ)), target class ও **পরের session year**-এর fee structure থেকে বাছাই, monthly-র জন্য মাস, total payable (discount ও আগের পেমেন্ট বাদ), কম পেমেন্টে বাকিটা due, ০ হলে শুধু invoice; **counter discount (waiver):** একটাই `total_waiver` ঘর (`CollectsFeePaymentWaivers::totalWaiverInput()`, `maxValue` = নতুন ফি-র মোট `feeBill()['new_fees_due']`), `syncFeeAmount()` ও ছাড় বদলালে `amount_paid` = `feeBill()['payable']` (পুরনো বকেয়ার নেওয়া অংশ + নতুন ফি − ছাড়), `amount_paid`-এর `maxValue` = সেটাই; `handle()`-এর `$payment['total_waiver']` (মোট বকেয়া পর্যন্ত clamp) invoice তৈরির পর `ProcessFeePaymentAction`-এর `total_waiver`-এ যায় - সেখানে newest-first ভাগ (one-time fee, `month` null, বছরের সবশেষে), সাথে `waiver_reason`; নগদ ০ কিন্তু ছাড় থাকলেও payment হয় (শুধু-ছাড়ের রসিদ) - তখনও receipt/method/date লাগে (`isReceivingPayment()`); সফল হলে slip ডাউনলোড বাটন। Target class বদলালে নির্ভরশীল সব field (fee সহ) reset।

Landing page year options: চলতি ও আগের বছর; ডিফল্ট আগের বছর। `getNavigationItemActiveRoutePattern()` sub-page-এও "Promote" মেনু highlight রাখে।

**History-তে batch session:** `PromoteStudentsAction` history row-এ `batch_session_year` রাখে।

**Fee structure warning:** `PromoteStudentsForClass::missingFeeStructureWarning()` - পরের class + `year + 1`-এ active structure না থাকলে blade-এ সতর্কবার্তা ও `feeStructuresUrl()` (admin-এ `view_fee_structures` থাকলে, teacher-এ teacher resource)। Bulk page-এও একই সতর্কবার্তা।

**Bulk Promote invoice (শুধু invoice, টাকা নয়):** `BulkPromoteStudentsForClass` - public `$invoicePackageId`, `$invoiceStructureIds`, `$invoiceMonths` (default `[1]`); `getInvoiceStructures()` (পরের class, `year + 1`), `updatedInvoicePackageId()`, mount-এ পরের class-এর default package আগে থেকে। `promote()` - `DB::transaction` (PromoteStudentsAction + `createInvoicesFor()`: শুধু পরের class-এ Promoted row, `CollectPromotionFeesAction::handle()` `amount_paid` ০); monthly বাছলে মাস বাধ্যতামূলক; notification-এ invoice-এর সংখ্যা। Hook: `canCreateInvoices()`, `statusOptions()`, `rowsToPromote()` (`SKIP_STATUS = 'skip'` বাদ), `promotionRowsProblem()`, `afterRowsFilled()`।

### ৩.৯ক Promotion undo

`UndoStudentPromotionAction`:

- `undoablePromotion($student)` - সবশেষ `StudentClassHistory` row, শুধু student এখনো promotion-পরের অবস্থায় থাকলে (Promoted/Repeated: active ও `session_year` = history + 1; Graduated/Transferred/Dropped: সেই status ও একই session)।
- `blockingReason($student)` - history-র `created_at`-এর পর তৈরি কোনো invoice-এ payment থাকলে বার্তা (block)।
- `handle($student, $undoneBy)` (transaction) - ঐ unpaid invoice মোছে, target class-এর `StudentOptionalSubject` মোছে, class/section/group/roll/session ও `batch_session_year` ফেরত, status Active, history row মোছে, activity log `student_promotion` / `promotion_undone`। Block হলে `ValidationException`।

`PromoteStudentsForClass`-এ `#[Url(as: 'list')] $listing` (`pending` / `promoted`), header action `toggleListing`; `promotedStudentsQuery()` - যাদের সবশেষ history (MAX id) এই class + year; promoted mode-এ "এখন যে ক্লাসে" কলাম; row action `undoPromotion` (`canUndoPromotionOf()`; admin-এ সবসময়)।

### ৩.৯খ Class teacher promotion

`App\Support\ClassTeacherPromotion`:

- `targetsFor($user)` - permission + teacher profile লাগে; class teacher হলে `section_ids` null, section teacher (`sections.class_teacher_id`) হলে নিজের section id। প্রতিটা `{target, source, section_ids}`।
- `sourceClassFor($target)` - order অনুযায়ী আগের active class; সবচেয়ে নিচের class বা college target + school source হলে null।
- `targetForSource($user, $sourceClassId)`, `allows($target, $status, $classId, $sectionId)` - শুধু Promoted, target class-এ, section অনুমোদিত; `canUndo($user, $student, $history)` এটাই ডাকে।

Teacher pages (`app/Filament/Teacher/Pages/`): `PromoteIntoMyClass` (landing, Academics / 4, card-এ pending count), `TeacherPromoteStudentsForClass` (slug `promote-into-my-class/students`) ও `TeacherBulkPromoteStudentsForClass` (`promote-into-my-class/bulk`) - admin page extend করে, শেয়ার করা অংশ trait `App\Filament\Teacher\Concerns\PromotesIntoOwnClass`-এ (`target()`, `canAccess()`, `abortUnlessOwnTarget()`, `ownTargetTitle()`, `ownTargetClassOptions()`, `onlyAllowedSections()`, `allowedSectionOr()`, `allowsOwnPromotion()`, `notOwnPromotionMessage()`, `canTakeFees()`), hook override: status শুধু Promoted (bulk-এ + `skip` "এখন নয়"), target শুধু নিজের class, section teacher-এর section filter ও বাধ্যতামূলক, `guardPromotion()` / `promotionRowsProblem()` server-side যাচাই, `canCollectFees()` / `canCreateInvoices()` = `create_fee_payments`, `renumberRollsByGroup` বাদ; target নেই এমন source-এ 403। Section teacher-এর bulk-এ সবাই শুরুতে `skip`।

## ৩.১০ PDF

| PDF | Route | Option |
|---|---|---|
| Student list | `student-list.class.download` | `StudentListColumn` কলাম, `StudentListNameLanguage` (en / bn / both; বাবা-মায়ের নাম `inOneCell()`), orientation। Gate `download-class-students` |
| Student profile | `student-profile.download` | নেই - `BuildStudentProfilePdfAction` (`viewData()` + view `documents.student-profile`): ছবি, নাম (en + bn), Academic, Personal, Father/Mother/Guardian, Address, Subjects (`BuildStudentSubjectListAction`); fee নয়। Gate `download-student-profile` |

Student list ও profile PDF-এর school header shared partial: `documents/partials/school-header` + `school-header-styles`।

**Class teacher (Teacher প্যানেল):** `MyClassStudents` header-এ `studentUpdateActionGroup()` (`HasStudentImportActions`) ও `DownloadStudentListAction`; row-এ `ActionGroup` (⋮)-এর ভেতরে **View** (Teacher `ViewStudentProfile`, `StudentProfileInfolist` reuse, read-only) ও `DownloadStudentProfileAction`। Trait hook: `studentClassOptions()` (admin: সব class; teacher: নিজের class) ও `studentUpdatableClassIds()` (admin: `null` = সব; teacher: `classIdsWhereStudentsCanBeEdited()`, খালি হলে **Upload Updated File** লুকানো)। Export action class-টা `studentClassOptions()`-এ না থাকলে 403; `UpdateStudentsFromSpreadsheetAction::handle($path, $defaultClassId, ?array $allowedClassIds)` অন্য class-এর row-কে error ধরে (all-or-nothing)। ডাউনলোডের জন্য নতুন permission নেই।
| Teacher list | `teacher-list.download` | `TeacherListColumn` কলাম, orientation |

## ৩.১১ টেস্ট

`StudentIdLoginTest`, `StudentPasswordRecoveryTest`, `StudentEditProfileTest`, `StudentMyProfileTest`, `StudentBanglaNameTest`, `StudentParentNamesTest`, `StudentOfficialPhotoTest`, `StudentOptionalSubjectSelectionTest`, `StudentProfileCreateClassPrefillTest`, `StudentProfilePromoteRowActionTest`, `StudentProfilesTableClassGroupFilterTest`, `StudentSpreadsheetImportTest`, `StudentSpreadsheetUpdateTest`, `MultipleMainOptionalSubjectsTest`, `ClassTeacherResetStudentPasswordTest`, `ClassTeacherManageStudentsTest`, `StaffAccountSelfServiceTest`, `StudentStatusInactiveTest`, `StudentsByClassCurrentSessionOnlyTest`, `ListStudentProfilesCurrentSessionCountTest`, `ViewStudentProfileTest`, `StudentProfileRecordTitleTest`, `ViewStudentProfileSubjectsTabTest`, `GroupStudentCountsWidgetTest`, `TeacherSpreadsheetImportTest`, `TeacherProfilePhoneAndSelfEditTest`, `TeacherProfilesTableSortTest`, `TeacherSignatureUploadTest`, `TeacherMyProfileTest`, `ViewTeacherProfileTest`, `ViewStaffProfileTest`, `PromoteStudentsActionTest`, `PromoteStudentsForClassTest`, `BulkPromoteStudentsForClassTest`, `PromoteStudentsLandingPageTest`, `PromoteStudentsFeeCollectionTest`, `PromotionRollPolicyTest`, `PromotionRollBookingTest`, `PromotionUndoTest`, `ClassTeacherPromotionTest`, `StudentAdmissionFeeTest`, `ActivityLogProfilesTest`, `BuildClassStudentListPdfActionTest`, `BuildTeacherListPdfActionTest`, `ClassTeacherStudentDataDownloadTest`।

## ৩.১২ জানা সমস্যা ও সতর্কতা

1. ~~Promotion page-গুলোতে authorization নেই~~ - ঠিক করা হয়েছে (৩.৩)।
2. নতুন student, import ও password reset - সবগুলোতে একই পরিচিত পাসওয়ার্ড `password`, এবং প্রথম লগইনে বদল আর বাধ্যতামূলক নয় (ইচ্ছাকৃত - লগইন সহজ রাখতে)। Student ID অনুমানযোগ্য (school code + ক্রমিক) হওয়ায় যে শিক্ষার্থী পাসওয়ার্ড বদলায়নি তার account-এ অন্য কেউ ঢুকতে পারে।
3. Teacher ও staff-এর ডিফল্ট পাসওয়ার্ডও `password`, প্রথম লগইনে বদল বাধ্যতামূলক নয়।
4. Staff-এর spreadsheet import নেই।
