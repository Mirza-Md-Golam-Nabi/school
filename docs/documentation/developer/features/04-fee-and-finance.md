# ৪. Fee & Finance - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/04-fee-and-finance.md](../../user-guide/features/04-fee-and-finance.md)

## সূচিপত্র

- [৪.১ কোড ফাইল](#৪১-কোড-ফাইল)
- [৪.২ Database টেবিল](#৪২-database-টেবিল)
- [৪.৩ Permission](#৪৩-permission)
- [৪.৪ Fee type ↔ school account](#৪৪-fee-type--school-account)
- [৪.৫ Invoice generation](#৪৫-invoice-generation)
- [৪.৬ Discount](#৪৬-discount)
- [৪.৭ Payment processing](#৪৭-payment-processing)
- [৪.৭ক Fee package ও পুরনো বকেয়া মওকুফ](#৪৭ক-fee-package-ও-পুরনো-বকেয়া-মওকুফ)
- [৪.৮ Payment update / delete](#৪৮-payment-update--delete)
- [৪.৯ Default ও recover](#৪৯-default-ও-recover)
- [৪.১০ Reconciliation ও dues](#৪১০-reconciliation-ও-dues)
- [৪.১০ক Waiver ইতিহাস ও Waiver Report](#৪১০ক-waiver-ইতিহাস-ও-waiver-report)
- [৪.১১ Receipt slip ও verification](#৪১১-receipt-slip-ও-verification)
- [৪.১২ Notification ও SMS](#৪১২-notification-ও-sms)
- [৪.১৩ Teacher panel fee](#৪১৩-teacher-panel-fee)
- [৪.১৪ টেস্ট](#৪১৪-টেস্ট)
- [৪.১৫ জানা সমস্যা ও সতর্কতা](#৪১৫-জানা-সমস্যা-ও-সতর্কতা)

---

## ৪.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Resources | `app/Filament/Resources/{FeeTypes, FeeDiscounts, StudentFeeDiscounts, SchoolAccounts, FeeStructures, FeePackages, StudentFeeInvoices, FeePayments, LateFeeRules}/` |
| Class-card pages | `ManageClassFeeStructures`, `ManageClassStudentFeeDiscounts`, `ManageClassStudentFeeInvoices`, `ManageClassFeePayments` (class cards-এর stat: `AttachClassFee*StatsAction`) |
| Invoice extras | `StudentFeeInvoices/Actions/FeeDefaultActions.php`, `Tables/ClassInvoicesByStudentTable.php`, `Widgets/ClassInvoiceDuesSummaryWidget.php`, `Widgets/FeeReconciliationWidget.php` (+ view `filament.resources.student-fee-invoices.widgets.fee-reconciliation-header`) |
| Waiver report | `app/Filament/Pages/FeeWaiverReport.php` (view `filament.pages.fee-waiver-report`), PDF view `documents.fee-waiver-report` |
| School account form | `SchoolAccounts/Schemas/SchoolAccountForm.php`, `FeeTypeResyncPolicyFields.php`, table-এর `addFeeType` action, view `filament.resources.school-accounts.fee-type-assignment-summary` |
| Payment form | `FeePayments/Schemas/FeePaymentForm.php` (+ `ScansStudentIdCard`, `CollectsFeePaymentWaivers`, `CollectsFeePackages`), view `filament.resources.fee-payments.invoice-summary` |
| Actions | `GenerateMonthlyFeeInvoicesAction`, `GenerateOneTimeFeeInvoicesAction`, `GenerateOneTimeFeeInvoicesForAllClassesAction`, `CopyFeeStructuresToSessionYearAction`, `ProcessFeePaymentAction`, `SyncFeePaymentAccountTransactionAction`, `SyncFeeTypeAccountTransactionsAction`, `MarkFeeInvoicesAsDefaultAction`, `RecoverDefaultedFeeInvoicesAction`, `CalculateFeeDuesAction`, `CalculateFeeReconciliationAction`, `BuildStudentFeeSummaryAction`, `BuildFeePaymentSlipPdfAction`, `CollectPromotionFeesAction`, `CollectFeeCounterPackageAction`, `FindStudentByScannedCardAction`, `RecordFeeWaiverAction`, `BackfillFeeWaiversAction`, `BuildFeeWaiverReportAction`, `ExportFeeWaiverReportAction`, `Concerns/ResolvesFeeDiscount` |
| SMS | `app/Actions/Sms/SendFeeInvoiceSmsAction`, `SendFeePaymentSmsAction` |
| Notifications | `StudentFeeInvoiceGeneratedNotification`, `StudentFeeInvoiceUpdatedNotification`, `FeePaymentReceivedNotification`, `Concerns/NotifiesStudentFeeInvoice` |
| Controllers | `FeePaymentSlipPdfController` (PDF `/fee-payments/{batchId}/slip`, `page()` - প্রতি প্যানেলের `/{panel}/fee-payments/{batchId}/slip`), `VerifyFeeReceiptController` (`/verify/receipt/{code}`, `/r/{code}`) |
| Command | `GenerateMonthlyFeeInvoices` (মাসের ১ তারিখ ০৭:০০), `BackfillFeeWaivers` (`fees:backfill-waivers`) |
| Models | `FeeType`, `FeeStructure`, `FeePackage`, `FeePackageItem`, `FeeDiscount`, `StudentFeeDiscount`, `StudentFeeInvoice`, `FeePayment`, `LateFeeRule`, `SchoolAccount`, `AccountTransaction`, `FeeWaiver` |
| Enums | `InvoiceStatus`, `PaymentMethod`, `FeeDiscountType`, `FineType`, `TransactionType`, `TransactionSource`, `FeeWaiverSource` |

## ৪.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `fee_types` | `name`, `is_monthly`, `is_active`, `school_account_id` (এক fee type এক fund) |
| `fee_structures` | `class_id`, `fee_type_id`, `amount`, `due_day` (nullable ১–৩১), `session_year`, `is_active` |
| `fee_packages` | `name`, `is_active` - একসাথে নেওয়া কয়েকটা ফি (যেমন ভর্তি প্যাকেজ); টাকার অঙ্ক নেই |
| `fee_package_items` | `fee_package_id` (cascade), `fee_type_id` (cascade), `sort_order` (আংশিক টাকা বসার ক্রম); unique (`fee_package_id`, `fee_type_id`) |
| `fee_discounts` | `name`, `discount_type` (percent/fixed), `discount_value` |
| `student_fee_discounts` | `student_id`, `fee_type_id`, `discount_id`, `session_year`, `approved_by`, `remarks` |
| `student_fee_invoices` | `student_id`, `fee_type_id`, `month` (one-time-এ null), `year`, `original_amount`, `discount_amount`, `fine_amount`, `waiver_amount`, `net_amount`, `status`, `waiver_by`, `waiver_reason`, `default_amount`, `defaulted_at`, `default_reason` |
| `fee_payments` | `invoice_id`, `student_id`, `receipt_no` (প্রতি row-এ unique - একই submission-এর row-গুলো একই base receipt, শেষে `/n` suffix), `payment_batch_id` (একই submission), `amount_paid` (শুধু-ছাড়ের row-এ 0), `waiver_amount` (এই row-এ counter-এ দেওয়া ছাড় - invoice-এর `waiver_amount`-এ যোগ হয়), `total_due_before` (এই batch নেওয়ার ঠিক আগে student-এর মোট বকেয়া - slip-এর Total Due; পুরনো payment-এ null), `payment_method`, `transaction_id`, `payment_date`, `received_by`, `remarks` |
| `fee_waivers` | waiver-এর ঘটনা-লগ: `invoice_id` (cascade), `fee_payment_id` (nullable, cascade - counter waiver), `amount` (বাড়লে +, কমলে/মুছলে −), `source` (`counter` / `invoice` / `old_discount`), `reason`, `given_by`, `given_at` (date), `is_estimated` (backfill-এর আনুমানিক row); index (`given_at`, `given_by`)। প্রতি invoice-এর Σ`amount` = `waiver_amount` |
| `late_fee_rules` | `class_id`, `fee_type_id`, `grace_days`, `fine_type`, `fine_value`, `is_active` |
| `school_accounts` | `name`, `current_balance` (opening balance create-এ, পরে auto) |
| `account_transactions` | ledger - fee payment-এর income এন্ট্রি; বিস্তারিত [Fund Management](10-fund-management.md) |

## ৪.৩ Permission

সব fee resource `HasEntityPermissions` (`{action}_{table}`) - `view/create/edit/delete` × `fee_types`, `fee_structures`, `fee_packages`, `fee_discounts`, `student_fee_invoices`, `fee_payments`, `late_fee_rules`, `school_accounts`। অতিরিক্ত: `mark_fee_default`, `recover_fee_default` (`FeeDefaultActions`), `waive_previous_fee_dues` (প্যাকেজ দিয়ে টাকা নেওয়ার সময় পুরনো বকেয়া মওকুফ - চেকবক্স দেখায় ও server-এ `CollectFeeCounterPackageAction::paymentOptions()` মানে)। Migration `grant_fee_package_permissions_to_admin_role` `admin` role-কে `view/create/edit/delete_fee_packages` ও `waive_previous_fee_dues` একবার দেয় (acting_admin sync সহ)।

নতুন (`FeePermission`): `generate_fee_invoices` ও `waive_fee_invoices` - teacher প্যানেলের ইনভয়েস তৈরি ও মওকুফ; migration `2026_12_24_213001_create_class_teacher_fee_and_promotion_permissions` তৈরি করে, কোনো role-কে দেয় না।

**ঠিক করা হয়েছে:** `StudentFeeDiscountResource` এখন `HasEntityPermissions` ব্যবহার করে, নতুন permission `view/create/edit/delete_student_fee_discounts` (`FeePermission`)। Production-এ `PermissionSeeder` ও `permission:cache-reset` চালাতে হবে।

## ৪.৪ Fee type ↔ school account

- `fee_types.school_account_id` - একটা fee type সর্বোচ্চ একটা fund-এ
- Account form-এ শুধু unassigned (বা এই account-এর) fee type দেখায়; অন্য fund থেকে সরাতে table-এর "+" (`addFeeType`) action
- `FeeTypeResyncPolicyFields`: `resync_mode` = `all` / `years` (+ `resync_years`) / `none` - `SyncFeeTypeAccountTransactionsAction` পুরনো payment-এর account transaction নতুন fund-এ সরায়
- `current_balance` create-এ opening balance (ledger-এ `opening_balance` এন্ট্রিও হয়); edit-এ disabled - payment/transaction থেকে auto
- লেনদেন থাকা account delete করা যায় না (`SchoolAccount::hasLedgerHistory()`), তালিকায় **Ledger** মেলানোর কলাম - বিস্তারিত [Fund Management ১০.৫ক](10-fund-management.md#১০৫ক-ledger-এর-নির্ভুলতা-রক্ষা)

## ৪.৫ Invoice generation

`GenerateMonthlyFeeInvoicesAction::handle($month, $year, ?$classId)`:

- active student, class-এর active monthly fee structure; শুধু যাদের `session_year` = structure-এর session (আগাম ভর্তি বা এখনো promote না হওয়া student বাদ)
- calendar month → প্রতিটা class-এর session (`AcademicSession::yearForDate`) - যেমন মার্চ ২০২৭ college-এর session ২০২৬
- একই student + fee type + month + year থাকলে skip
- `original_amount = structure.amount`, `discount_amount = resolveDiscount()`, `fine = 0`, `waiver = 0`, `net = max(0, original − discount)`, status `Unpaid`
- guardian SMS batch + student notification

`GenerateOneTimeFeeInvoicesAction` - structure-এর class-এর সব active student যাদের `session_year` = structure-এর `session_year`, `month = null`; duplicate key student + fee type + year। `...ForAllClassesAction` সব class-এর SMS একটা batch-এ পাঠাতে inner method SMS ছাড়া চালায়; ঐচ্ছিক `?array $classIds` দিলে শুধু ঐ class (teacher-এর নিজের class)।

Scheduler: `GenerateMonthlyFeeInvoices` - `monthlyOn(1, '07:00')`।

Manual invoice form: `has_duplicate` hidden + Callout - duplicate হলে তৈরি আটকায়; `net_amount = max(0, original − discount + fine − waiver)`; `discount_amount` **readOnly** - student / fee type / year / original বদলালে `refreshAssignedDiscount()` → `StudentFeeDiscount::assignedAmountFor()` (generator-এর নিয়ম: ঐ student + fee type + `session_year = year`-এর প্রথম assignment; আগে `latest()` ও session ছাড়া ছিল)। Server-side `EnforcesAssignedFeeDiscount` concern (admin ও teacher Create/Edit page-এর `mutateFormDataBeforeCreate/Save`) - create-এ সবসময়, edit-এ student/fee type/year/original বদলালে discount আবার হিসাব, নইলে record-এর discount রাখে; `net_amount`-ও server-এ আবার হিসাব। একবারের ছাড় শুধু waiver দিয়ে; Defaulted status হলে status select disabled (`InvoiceStatus::selectableOptions()`)।

## ৪.৬ Discount

সূত্র এক জায়গায় - `FeeDiscount::amountFor($originalAmount)`; `ResolvesFeeDiscount::resolveDiscount($student, $feeTypeId, $amount, $sessionYear)` (generator), `StudentFeeDiscount::assignedAmountFor()` (invoice form) ও `MoveExtraFeeDiscountToWaiverAction` সবাই এটা ব্যবহার করে:

```
percent → round(amount × value / 100, 2)
fixed   → min(value, amount)
```

Student-এর সেই fee type + session-এর discount না থাকলে ০। ইতিমধ্যে তৈরি invoice-এ পরে দেওয়া discount retroactively বসে না।

### পুরনো invoice-এর বাড়তি discount → waiver

কিছু স্কুল একবারের ছাড় invoice-এর discount বাড়িয়ে দিয়েছিল - তাতে reconciliation-এ সেটা billed থেকেই বাদ পড়ে, waived-এ আসে না। `php artisan fees:move-extra-discount-to-waiver [--year=YYYY] [--apply]` (`MoveExtraFeeDiscountToWaiver` → `MoveExtraFeeDiscountToWaiverAction`):

- `findExtraDiscounts()` - `discount_amount > 0` এমন প্রতিটা invoice-এ assigned discount = ঐ student + fee type + `session_year = invoice.year`-এর **সব** assignment-এর `amountFor(original)`-এর সর্বোচ্চটা (সবচেয়ে রক্ষণশীল - আসল discount কখনো সরে না); `extra = discount − assigned` ≥ ০.০১ হলে তালিকায়। Assignment না থাকলে পুরো discount extra, তালিকায় "No assigned discount - check"
- `--apply` ছাড়া শুধু টেবিল (Invoice, Student, Class, Fee Type, Period, Original, Discount, Assigned, To Waiver, Note) ও মোট - কিছু সেভ হয় না
- `moveToWaiver()` - এক transaction-এ: `discount_amount = assigned`, `waiver_amount += extra`, `waiver_reason`-এ "পুরনো Discount থেকে Waiver-এ সরানো হয়েছে (৳x)" নিচে যোগ; `net_amount`, payment, status, account বদলায় না; প্রতি invoice-এর update activity log-এ থাকে। সাথে একটা `fee_waivers` row (`OldDiscount`, `is_estimated = true`) - তারিখ ও giver `whenGiven()` থেকে: invoice-এর প্রথম payment-এর `payment_date` ও `received_by` (`waiver_by` থাকলে সেটা), payment না থাকলে invoice-এর `created_at` - চালানোর দিন নয়। এই row action নিজে লেখে, invoice hook নয় (`$waiverRecordedByPayment = true` দিয়ে hook বন্ধ)
- প্রতিটা সাইটে আলাদা চালাতে হয় (প্রতি স্কুলের আলাদা DB); আগে তালিকা স্কুলকে দেখিয়ে নিশ্চিত হয়ে তারপর `--apply`

## ৪.৭ Payment processing

`ProcessFeePaymentAction`:

- **Counter waiver (Discount):** form-এর `total_waiver` - মোট বিলের উপর একটা অঙ্ক। `spreadWaiverNewestFirst()` সেটা invoice-গুলোতে ভাগ করে **newest-first** (year, `COALESCE(month, 13)`, id-এর উল্টো ক্রমে; প্রতি invoice-এ `outstanding_amount` পর্যন্ত)। প্রতি invoice-এ আগে নিজের ভাগের ছাড় কাটা হয় (`StudentFeeInvoice::applyWaiverFromPayment()` - `waiver_amount += x`, `net_amount -= x`, `waiver_by` = `received_by`, `waiver_reason`-এ ঐচ্ছিক `waiver_reason` নিচে যোগ), তারপর নগদ বণ্টন। প্রতি ভাগে একটা `fee_waivers` row (`source` = counter)। `total_waiver` > বাছাই করা invoice-গুলোর মোট বকেয়া → `ValidationException` (`data.total_waiver`, কিছু লেখার আগেই); নগদ ০ ও ছাড় ০ → `ValidationException` (`data.amount_paid`)
- বাছাই করা invoice-গুলো **oldest-first** বণ্টন; `keep_invoice_order` = true দিলে `invoice_ids`-এর ক্রমেই (প্যাকেজ)
- `invoice_waivers` (`[invoice_id => ['amount', 'reason']]`) দিলে `total_waiver` ভাগ না করে প্রতি invoice-এ সেই ছাড় ও কারণ (`givenWaivers()` - invoice-এর বকেয়ার বেশি → `ValidationException`)
- প্রতি invoice (নগদ বা ছাড় পেলে) একটা `FeePayment` - একই `payment_batch_id`, receipt base একই (row-এ `/n` suffix দিয়ে unique); slip ও verification batch ধরে কাজ করে
- invoice status: `StudentFeeInvoice::statusForPaidAmount(net, paid)` - paid > 0 ও paid ≥ net → Paid; net ≤ 0 (নগদ ছাড়া পুরো ছাড়) → Waived; paid ০ → Unpaid; অন্যথায় Partial
- Defaulted invoice-এ টাকা নেওয়া যায় না (আগে recover)
- কোনো invoice-এ বাকি না থাকলে `ValidationException`
- প্রতি paid invoice-এর জন্য student notification (body-তে `৳x paid + ৳y discount`, data-তে `waiver_amount`); guardian SMS (রসিদের মোট নগদ ০ হলে SMS যায় না; `{discount}` placeholder)
- `receipt_no` ডিফল্ট `'RCP-'.strtoupper(uniqid())`, form-এ `unique(ignoreRecord)`

Form: `CollectsFeePaymentWaivers` concern (admin ও teacher দুই `FeePaymentForm`-এ) - `selectedInvoicesTotalComponents()` (hidden `invoices_due`, dehydrated false + **Total Bill** `TextEntry`, শুধু create-এ), `invoiceTotalWaiverInput()` → `totalWaiverInput($totalDue)` (`total_waiver`, `maxValue` = মোট বিল, `live(onBlur)`, `amount_paid` = বিল − ছাড়), `waiverReasonInput()` (`total_waiver` > 0 হলে দেখায়), `syncSelectedInvoicesTotal()` (`invoice_ids` বদলালে মোট বকেয়া আবার হিসাব, লেখা ছাড় রাখে), `resetFeePaymentTotals()` (student বদলালে)। `amount_paid` create-এ `minValue(0)`। আলাদা permission নেই - `create_fee_payments` থাকলেই ছাড় দেওয়া যায় (teacher-এর ক্ষেত্রে নিজের ক্লাস)।

Student বাছাই: `ScansStudentIdCard` - USB 2D scanner QR লিংক টাইপ করে Enter চাপে → form submit না করে student বাছাই; হাতে Student ID; ক্যামেরা দিয়ে QR (`FindStudentByScannedCardAction`)। `student_type` (`current` / `former`, dehydrated false) - former student-এর বকেয়া নিতে।

## ৪.৭ক Fee package ও পুরনো বকেয়া মওকুফ

**Resource:** `FeePackageResource` (Fee & Finance, sort 5) - form-এ `items` Repeater (`relationship()`, `orderColumn('sort_order')`, `simple(Select fee_type_id)`, distinct)। `FeePackage::structuresFor($availableStructures)` → `structure_ids` (প্যাকেজ ক্রমে) + `missing_fee_types` (ক্লাসের active fee structure-এ নেই)। Factory: `FeePackage::factory()->withFeeTypes([...])`।

**Form concern `CollectsFeePackages`** (Promote modal, admin ও teacher `FeePaymentForm`): `$context` closure → `['student', 'class_id', 'session_year']`; `feePackageSelect()` (`fee_package_id`, বদলালে `fee_structure_ids` প্যাকেজ ক্রমে, মাস খালি হলে চলতি মাস), `feePackageMissingWarning()`, `feeStructureSelect()`, `feeMonthsSelect()`, `previousDuesSection()` (প্যাকেজ বাছাই থাকলে ও পুরনো বকেয়া থাকলে - তালিকা, `waive_previous_dues` Checkbox শুধু `waive_previous_fee_dues` থাকলে, `previous_dues_paid`, `previous_dues_waiver_reason` ঐচ্ছিক), `feePackageBill()` (`new_fees_due`, `previous_due`, `previous_taken`, `discount`, `payable`)। Fee counter: `feeCounterPackageComponents()` (create only; প্যাকেজ বাছাই থাকলে `invoice_ids` লুকানো ও not required), `feeCounterWaiverInput()` (প্যাকেজে ছাড়ের max = নতুন ফি), `feeCounterContext()` (student-এর `current_class_id` ও `session_year`), `syncFeeCounterPackageAmount()`। `resetFeePaymentTotals()` student বদলালে প্যাকেজের ঘরও খালি করে।

**Counter submit:** `CreateFeePayment` (admin ও teacher) - `fee_package_id` থাকলে `CollectFeeCounterPackageAction::handle($data)` (DB transaction; কিছু না নেওয়া/ছাড়/মওকুফ না হলে `ValidationException`, invoice-ও rollback), নইলে আগের মতো `ProcessFeePaymentAction`।

**`CollectPromotionFeesAction::handle()` নতুন option:** `keep_order` (লাইন `$feeStructureIds`-এর ক্রমে; `resolveLines()` এখন দেওয়া id-এর ক্রমে সাজায়), `with_previous_dues` (`previousDues()` - student-এর payable invoice, লাইনগুলোর নিজের invoice বাদে, oldest-first), `waive_previous_dues` + `previous_dues_paid` (`waivePreviousDuesBeyond()` - টাকা পুরনোটা আগে, প্রতি invoice-এর না-ঢাকা অংশ waiver, কারণ `previous_dues_waiver_reason`)। এগুলোর যেকোনোটা থাকলে `ProcessFeePaymentAction`-কে `invoice_ids` = পুরনো বকেয়া + নতুন invoice, `keep_invoice_order`, `invoice_waivers` (পুরনো বকেয়ার মওকুফ + নতুন ফি-র ছাড় `spreadDiscountFromLast()` - প্যাকেজের শেষ ফি থেকে উল্টো) দিয়ে ডাকে। মোট টাকা < পুরনো বকেয়া থেকে নেওয়া টাকা → `ValidationException`। মওকুফ `fee_waivers`-এ `source` = counter।

## ৪.৮ Payment update / delete

`FeePayment` model events:

- `updated` (`amount_paid`, `invoice_id`, `payment_date`, `received_by`, `receipt_no` বদলালে) → `SyncFeePaymentAccountTransactionAction::sync()` - পুরনো transaction reverse, fee type-এর বর্তমান fund-এ repost (`amount_paid` ≤ 0 হলে কোনো transaction নয় - ছাড় টাকা নয়)
- Edit form-এ ছাড়ের টেবিল দেখায় না - ছাড় বদলাতে payment মুছে আবার নিতে হয়
- `deleted` → `reverse()` (balance ফেরত), ওই receipt-এর `FeePaymentReceivedNotification` database notification মুছে; row-এ `waiver_amount` > 0 হলে `StudentFeeInvoice::restoreWaiverFromPayment()` (invoice-এর waiver কমায়, net বাড়ায়, waiver ০ হলে `waiver_by` / `waiver_reason` null); তারপর invoice status পুনর্হিসাব: (ছাড়হীন row-এ) Waived হলে কিছু নয়; Defaulted হলে শুধু `default_amount = max(0, net − totalPaid)`; অন্যথায় Unpaid / Partial / Paid

## ৪.৯ Default ও recover

`MarkFeeInvoicesAsDefaultAction` - Unpaid/Partial invoice → `Defaulted`, `default_amount` = বাকি, `defaulted_at`, `default_reason`। **কোনো account transaction নয়** (টাকা আসেনি)। আগের payment যেমন ছিল থাকে। একজন student-এর সব বকেয়া একসাথেও।

`RecoverDefaultedFeeInvoicesAction` - status payment অনুযায়ী Unpaid/Partial-এ ফেরে, default তথ্য মোছে (activity log-এ থাকে)।

UI (`FeeDefaultActions`): `markAsDefault` (row + bulk), `recoverDefault` (row), `markStudentDuesAsDefault`, `recoverStudentDues` (student edit header; শুধু `defaultedDueAmount() > 0` হলে visible), `defaultedDuesWarning()` (restore ও promotion confirmation-এ)। Permission `mark_fee_default` / `recover_fee_default`।

## ৪.১০ Reconciliation ও dues

`CalculateFeeReconciliationAction` (দুই query):

```
billed = collected + waived + defaulted + receivable
```

`FeeReconciliationWidget` - `ListStudentFeeInvoices` header-এ, সব সময়ের। `ClassInvoiceDuesSummaryWidget` - class পাতায় Unpaid / Partial / Defaulted / Total Outstanding (partial-এর বাকি = net − paid)। `CalculateFeeDuesAction` - dashboard-এর আদায়যোগ্য ও default বকেয়া।

`FeeReconciliationWidget`-এ public `?int $year` (null = সব সময়ের) - `getSectionContentComponent()`-এর `afterHeader`-এ native select (`wire:model.live="year"`) ও Waiver Report-এর লিংক; `updatedYear()` cached stats মুছে দেয়, `CalculateFeeReconciliationAction::handle($this->year)`।

## ৪.১০ক Waiver ইতিহাস ও Waiver Report

**রেকর্ড করা (`RecordFeeWaiverAction`):** invoice-এর `waiver_amount` যতবার বদলায়, ততবার একটা `fee_waivers` row (পার্থক্যটুকু)।
- Invoice-এর `created` (waiver > 0) ও `updated` (`waiver_amount` বদলালে) hook → `recordInvoiceChange($invoice, $previousWaiver)`; source = `$invoice->waiverSource ?? Invoice`, `given_by` = বাড়লে `waiver_by` (না থাকলে auth user), কমলে auth user; `given_at` = আজ
- Counter waiver: `applyWaiverFromPayment()` / `restoreWaiverFromPayment()` transient `$waiverRecordedByPayment = true` দিয়ে hook বন্ধ রাখে; `ProcessFeePaymentAction` payment তৈরির পরে `Counter` row লেখে (`payment_date`, `received_by`, `waiver_reason`, `fee_payment_id`)। Payment delete → `FeePayment` `deleted` hook তার waiver row মুছে দেয়
- `MoveExtraFeeDiscountToWaiverAction` hook বন্ধ রেখে নিজে `OldDiscount` row লেখে (তারিখ = `whenGiven()`, উপরের "পুরনো invoice-এর বাড়তি discount → waiver" অংশ দেখো)

**পুরনো ডেটা (`fees:backfill-waivers [--apply]`, `BackfillFeeWaiversAction`):** `findMissing()` - যে invoice-এ Σ`fee_waivers.amount` ≠ `waiver_amount`। `--apply` ছাড়া শুধু তালিকা। `backfill()` - waiver থাকা payment-গুলো সঠিক `Counter` row (payment-এর তারিখ ও receiver); বাকিটা একটা `is_estimated = true` row, `given_at` = invoice-এর `updated_at`, giver = `waiver_by`। reason-এ পুরনো-discount marker থাকলে source `OldDiscount`, আর তারিখ ও giver `MoveExtraFeeDiscountToWaiverAction::whenGiven()` থেকে (প্রথম payment-এর দিন ও receiver) - কারণ `fee_waivers` টেবিলের আগে move চালানো হলে `updated_at` হয় move-এর দিন, আসল ছাড়ের দিন নয়। Idempotent - বারবার চালানো যায়।

**Report (`BuildFeeWaiverReportAction`):** filter `year`, `class_id`, `section_id`, `fee_type_id`, `given_by`, `from`, `until`।
- Class = `COALESCE(student_class_history.class_id, students.current_class_id)` (history join: `student_id` + `session_year = invoices.year`) - `CLASS_COLUMN` / `SECTION_COLUMN`
- `summary()` → `discount` (invoice-এর `discount_amount`, তারিখ filter খাটে না), `waiver` (`fee_waivers`, `given_at` দিয়ে), `default` (`status = Defaulted`, `defaulted_at` দিয়ে), `total`
- `byClass()`, `byFeeType()` (তিনটা আলাদা কলাম), `byGiver()` (count + waiver); `waiverQuery()` table-এর জন্য
- `FeeWaiverReport` page - Fee & Finance, sort 9, `canAccess` = `view_student_fee_invoices`। Filter-গুলো no-op query (শুধু state) - page-এর উপরে `getTableFiltersForm()` render হয়, `reportFilters()` state পড়ে action-এ দেয়; Date Given = `AccountTransactionsTable::periodFilter('fee_waivers.given_at', AllTime, 'given_at')`। `waiver_amount > 0` অথচ কোনো `fee_waivers` row নেই এমন invoice থাকলে (`hasMissingWaivers`) হলুদ সতর্কবার্তা
- `ExportFeeWaiverReportAction` - `pdf()` (A4 landscape), `spreadsheet()` (Summary / Waivers / Discounts / Defaults শিট), `fileName()`

## ৪.১১ Receipt slip ও verification

- `BuildFeePaymentSlipPdfAction` - batch অনুযায়ী slip (`documents.fee-payment-slip`); `setAutoBottomMargin = 'stretch'` যাতে fee-র লাইন footer-এর নিচে না যায়
- **Slip page** (Print / Share / Download): `FeePaymentSlipPlugin` তিন প্যানেলেই `authenticatedRoutes` দিয়ে `filament.{panel}.fee-payments.slip` যোগ করে - প্যানেলের path-এর ভিতরে, যাতে ইনস্টল করা PWA-র scope-এ থাকে। `FeePaymentSlipPlugin::url($payment)` বর্তমান প্যানেলের লিংক দেয়। একই `documents.fee-payment-slip` template, `$forBrowser = true` দিয়ে: ছবি `PdfImage::dataUri()`, QR `QrCodeImage::svgDataUri()`, CSS `partials.fee-slip-page-styles` (`@page` A5), বাটন ও JS `partials.fee-slip-toolbar` (`window.print()`, `navigator.share` - PDF আগেই fetch করা থাকে, `canShare` না থাকলে বাটন লুকানো)। PDF route-এ `?download=1` দিলে `attachment`, নাহলে `inline`
- বাটন: `FeePayments\Actions\FeePaymentSlipActions` - `row()` (`printSlip`, দুই প্যানেলের তালিকা), `notification($payment)` (`paymentSlip` - fee collection, admission, promotion); student প্যানেলে `filament.student.infolists.payment-history`
- অনুমতি: gate `view-fee-payment-slip` (`$batchId`) দুই route-এই - `view_fee_payments`, অথবা `FeePayment::isOwnSlipOf()` (নিজের slip এবং setting `fee_slip_student_view` / `FeePayment::STUDENT_VIEW_SETTING` চালু, ডিফল্ট `1`)
- Slip layout: স্কুল লোগো; শিক্ষার্থীর তথ্য `$studentDetailRows` - label => value array এই ক্রমে: Student Name, Student ID, Receipt No., Date, Class, Roll No, Group, Section, Guardian Mobile (`student_profiles.guardian_phone`; public যাচাই পেজে দেখায় না), Payment By, Received By; খালি value বাদ দিয়ে `chunk(2)` করে প্রতি সারিতে বাম-ডান দুটো, শেষ সারিতে একটা থাকলে `colspan="3"`; paid লাইনগুলো; **Total Due → (Total Discount) → Total Paid → Current Due** (`FeePayment::slipTotals()` - `total_due_before` থেকে, `waiver` = Σ`waiver_amount`, `current_due = max(0, total_due − waiver − paid)`; `waiver` > 0 হলে শুধু Total Discount সারি - লাইনে আলাদা Discount কলাম নেই, `$labelSpan` 3; যাচাই পেজেও (`verify-fee-receipt`) শুধু মোট ছাড়); page footer-এ Received By স্বাক্ষর (`User::documentSignaturePath()` - teacher হলে teacher profile-এর, না হলে admin/staff-এর নিজের profile-এ আপলোড করা `users.signature`), QR, Authorized Signature (`principal_signature` + head signatory title) ও "Powered by: {platform name}" (`config('central.platform_name')`, `PLATFORM_NAME`; marksheet ও admit card-এও আছে)
- `ProcessFeePaymentAction` payment-এর আগে student-এর সব payable invoice-এর outstanding যোগ করে প্রতিটা row-এ `total_due_before` সেভ করে
- QR + verification code
- Public: `/verify/receipt/{code}` (`throttle:30,1`), SMS-এর ছোট লিংক `/r/{code}` → redirect; যাচাই পেজেও Total Due / মোট ছাড় (থাকলে) / Total Paid / Current Due; পেজের নিচে `route('home')`-এ "হোম পেজে যান" ও ডানে student প্যানেলের "লগইন করুন" বাটন (সব যাচাই পেজের মতো `verify-layout` থেকে আসে, ৭.৯ দেখুন)
- `FeePayment`-এ code lookup - সব payment মুছে গেলে unknown

## ৪.১২ Notification ও SMS

| Event | Notification | SMS event |
|---|---|---|
| Invoice তৈরি (auto / manual / one-time / promotion) | `StudentFeeInvoiceGeneratedNotification` | `fee_invoice_generated` |
| Invoice update | `StudentFeeInvoiceUpdatedNotification` | - |
| Payment | `FeePaymentReceivedNotification` | `fee_payment_received` (receipt short link) |

SMS অভিভাবকের নম্বরে, `SmsSetting`-এ event চালু থাকলে।

## ৪.১৩ Teacher panel fee

`app/Filament/Teacher/Resources/StudentFeeInvoices/` ও `FeePayments/` - admin form-এর কপি, `HasEntityPermissions` দিয়ে গেট করা এবং শিক্ষকের নিজের class-এর শিক্ষার্থীতে সীমিত। Fee Package বাছাই করা যায় (প্যাকেজ তৈরি/বদল নয়); পুরনো বকেয়া মওকুফ শুধু `waive_previous_fee_dues` থাকলে। বিস্তারিত: [panels.md](../panels.md)।

- **Shared action builder** - `App\Filament\Resources\FeeStructures\Actions\FeeStructureActions`: `generateInvoices(?Closure $classIdsUsing)` (monthly → `GenerateMonthlyFeeInvoicesAction` সব class একবারে বা প্রতিটা দেওয়া class, one-time → `GenerateOneTimeFeeInvoicesForAllClassesAction` `$classIds` সহ), `copyToNewSession(?Closure $classIdsUsing, ?Closure $scopeNameUsing, ?string $whoseStructures)`, `monthSelect()`, `yearSelect()`, `sessionYears(?array $classIds)`। Admin `ListFeeStructures` (সব class), admin `ManageClassFeeStructures` (এক class) ও teacher `ListFeeStructures` (নিজের class) - তিন জায়গাতেই এটা।
- **Fee Structures** - `App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource` (`HasEntityPermissions` `*_fee_structures` + trait `App\Filament\Teacher\Concerns\LimitsToOwnClasses`: `canViewAny()` (`insteadof HasEntityPermissions`), `ownClassIds()`, `isOwnClass()`, `isOwnStudent()`, `haltUnlessOwn()`; `getEloquentQuery()` whereIn)। Page-গুলো admin page extend করে: `ListFeeStructures` (own class card, header `generateInvoicesAction()` - public static, Fee Invoices page-এও = `FeeStructureActions::generateInvoices(ownClassIds)` + `generate_fee_invoices`; Copy to New Session শুধু own class), `ManageClassFeeStructures` (অন্য class 403), `CreateFeeStructure` / `EditFeeStructure` (`haltUnlessOwn()`)। Admin `FeeStructureForm::configure($schema, ?$classOptionsUsing)`, `FeeStructuresTable::configure($table, $canGenerateInvoices)`, admin `ManageClassFeeStructures::canGenerateInvoices()` hook।
- **Student Discounts** - `App\Filament\Teacher\Resources\StudentFeeDiscounts\` (`*_student_fee_discounts` + `LimitsToOwnClasses`); admin `StudentFeeDiscountForm::configure($schema, ?$allowedClassIdsUsing)`; Create/Edit-এ অন্য class-এর student হলে `Halt`, ManageClass 403।
- **Waiver** - `WaiveFeeInvoiceAction::handle($invoice, $amount, $waivedBy, $reason)`: 0 < amount ≤ বকেয়া (নইলে `ValidationException`), `waiver_amount` বাড়ে, `net_amount` কমে, কারণ যোগ, status `StudentFeeInvoice::statusForPaidAmount`; invoice-এর updated hook `FeeWaiver` row লেখে। UI: Teacher `StudentFeeInvoiceResource::studentWaiverAction()` (`waiveInvoice`, `ClassInvoicesByStudentTable`-এর student row action, শুধু teacher panel + `waive_fee_invoices` + নিজের student)।

## ৪.১৪ টেস্ট

`GenerateMonthlyFeeInvoicesActionTest`, `GenerateOneTimeFeeInvoicesActionTest`, `GenerateOneTimeFeeInvoicesForAllClassesActionTest`, `FeeStructuresSessionYearCopyTest`, `FeeStructureDueDayNullableTest`, `FeeStructureStatusLabelTest`, `FeeInvoiceDefaultTest`, `FeePaymentDeletionRollbackTest`, `FeePaymentNotificationTest`, `FeePaymentReceivedByFieldTest`, `FeePaymentSlipPdfTest`, `FeePaymentWaiverTest`, `FeeDiscountToWaiverTest`, `FeePaymentClassFilterTest`, `FeeCounterIdCardScanTest`, `SchoolAccountFeeSyncTest`, `SchoolAccountFormBilingualHelperTextTest`, `FeeTypeFundLinkActivityLogTest`, `StudentFeeDiscountApproverFilterTest`, `StudentFeeInvoiceMonthSelectTest`, `StudentFeeInvoiceNotificationTest`, `StudentFeeInvoiceWaiverByFilterTest`, `EditStudentFeeInvoiceClassPrefillTest`, `ClassInvoicesByStudentTable*Test`, `TeacherFeeCollectionTest`, `TeacherFeeInvoiceCrudTest`, `ClassTeacherFeeManagementTest`, `FeePackageCollectionTest`, `VerifyFeeReceiptTest`, `ActivityLogFee*Test`, `FeeWaiverReportTest`।

## ৪.১৫ জানা সমস্যা ও সতর্কতা

1. ~~`StudentFeeDiscountResource`-এ authorization নেই~~ - ঠিক করা হয়েছে (৪.৩)।
2. **Late fee কার্যকর নয়:** `LateFeeRuleResource` navigation থেকে লুকানো (`LateFeeRuleNavigationHiddenTest`), আর কোনো action বা command `late_fee_rules` পড়ে invoice-এ `fine_amount` বসায় না - সব generator `fine_amount = 0` দেয়। জরিমানা শুধু হাতে।
3. Payment gateway (bKash ইত্যাদি) নেই - ইচ্ছাকৃতভাবে স্থগিত। `PaymentMethod::Bkash` / `Nagad` শুধু হাতে এন্ট্রির লেবেল।
4. `FeePaymentForm`-এর class filter `Classes::pluck()` - inactive class-ও দেখায় (former student-এর জন্য সম্ভবত ইচ্ছাকৃত)।
