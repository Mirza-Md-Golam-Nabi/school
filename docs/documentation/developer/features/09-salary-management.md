# ৯. Salary Management - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/09-salary-management.md](../../user-guide/features/09-salary-management.md)

## সূচিপত্র

- [৯.১ কোড ফাইল](#৯১-কোড-ফাইল)
- [৯.২ Database টেবিল](#৯২-database-টেবিল)
- [৯.৩ Permission](#৯৩-permission)
- [৯.৪ Salary structure](#৯৪-salary-structure)
- [৯.৫ Invoice generation](#৯৫-invoice-generation)
- [৯.৬ Deduction](#৯৬-deduction)
- [৯.৭ Payment](#৯৭-payment)
- [৯.৮ Account ledger sync](#৯৮-account-ledger-sync)
- [৯.৯ Notification](#৯৯-notification)
- [৯.১০ টেস্ট](#৯১০-টেস্ট)
- [৯.১১ জানা সমস্যা ও সতর্কতা](#৯১১-জানা-সমস্যা-ও-সতর্কতা)

---

## ৯.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Resources | `app/Filament/Resources/{SalaryComponents, SalaryStructures, SalaryInvoices, SalaryPayments, SalaryBulkPayments}/` |
| Shared field | `app/Filament/Resources/Concerns/HasProfileableFields.php` - Teacher / Staff type + person select |
| Actions | `GenerateMonthlySalaryInvoicesAction`, `CreateManualSalaryInvoiceAction`, `ProcessIndividualSalaryPaymentAction`, `ProcessPayrollBatchPaymentAction`, `SyncSalaryPaymentAccountTransactionAction` |
| Command | `GenerateMonthlySalaryInvoices` (মাসের শেষ দিন ২৩:০০) |
| Notifications | `SalaryInvoiceGeneratedNotification`, `SalaryPaymentReceivedNotification` |
| Teacher panel | `Teacher/Pages/MySalary`, `Teacher/Widgets/TeacherSalaryOverview` |
| Models | `SalaryComponent`, `SalaryStructure`, `SalaryStructureComponent`, `SalaryInvoice`, `SalaryInvoiceComponent`, `SalaryInvoiceDeduction`, `SalaryPayment`, `SalaryBulkPayment` |
| Enums | `SalaryComponentType` (allowance / deduction), `SalaryDeductionReason`, `InvoiceStatus`, `PaymentMethod` |

## ৯.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `salary_components` | `name`, `type`, `is_active` |
| `salary_structures` | polymorphic `profileable` (Teacher / StaffProfile), `effective_from`, `effective_to`, `use_components`, `flat_amount` / `amount` |
| `salary_structure_components` | `salary_structure_id`, `salary_component_id`, `amount` |
| `salary_invoices` | `invoice_no`, polymorphic `profileable`, `month`, `year`, `gross_amount`, `deduction_amount`, `net_amount`, `status`, `is_manual` |
| `salary_invoice_components` | invoice-এর component snapshot |
| `salary_invoice_deductions` | ad-hoc deduction (`amount`, `reason_type`, `reason` = মন্তব্য, `created_by`) - invoice total পুনর্হিসাব |
| `salary_payments` | `salary_invoice_id`, `amount_paid`, `school_account_id`, `payment_method`, `transaction_id`, `payment_date`, `salary_bulk_payment_id` |
| `salary_bulk_payments` | batch wrapper - `total_amount`, `school_account_id`, `payment_method`, `payment_date`, `paid_by`, `remarks` |

## ৯.৩ Permission

`SalaryPermission` - components, structures, invoices, payments, bulk payments প্রতিটার view / create / edit / delete; পাঁচটা resource `HasEntityPermissions` ব্যবহার করে।

## ৯.৪ Salary structure

- `use_components = false` → `flat_amount`; `true` → Repeater (active component + amount)
- নতুন structure save হলে একই ব্যক্তির ongoing (`effective_to = null`) structure নতুনটার `effective_from − 1 day`-এ বন্ধ হয় (`SalaryStructureAutoCloseTest`); ভবিষ্যৎ-তারিখের ongoing structure backdated নতুনটায় ছোঁয় না; অন্য ব্যক্তির structure-এ নয়
- বেতন বদলাতে পুরনোটা edit নয়, নতুন structure

## ৯.৫ Invoice generation

`GenerateMonthlySalaryInvoicesAction::handle(?$month, ?$year, ?$createdBy, $notify = true)` (ডিফল্ট = now - তাই মাসের শেষ দিন ২৩:০০-এ চললে সেই মাসেরই invoice):

- active teacher / staff
- ব্যক্তি প্রতি সর্বশেষ effective structure (এক query)
- skip: structure নেই, target মাসের পরে যোগদান, ওই মাসে invoice আছে
- `gross = Σ allowance` (বা flat), `deduction = Σ deduction component`, `net = max(0, gross − deduction)`; component snapshot `salary_invoice_components`-এ
- প্রতিটা নতুন invoice-এ `SalaryInvoiceGeneratedNotification`; `$notify = false` দিলে পাঠানো হয় না (যেমন পুরনো মাসের demo / back-dated invoice বানাতে)

`CreateManualSalaryInvoiceAction`: flat `net_amount`, `is_manual = true`, component breakdown নেই; একই মাসে থাকলে ব্যর্থ।

Invoice-এ payment থাকলে delete নিষেধ (`SalaryInvoiceStatusTest`)।

## ৯.৬ Deduction

`SalaryInvoiceDeduction` তৈরি / মোছায় invoice-এর `deduction_amount` ও `net_amount` পুনর্হিসাব - `deduction_amount` = structure-এর Deduction component (invoice-এ কপি করা) + সব ad-hoc deduction; payment থাকা invoice-এ deduction যোগ / মোছা নিষেধ (`SalaryInvoiceDeductionTest`)।

Ad-hoc (এক মাসের) কর্তন - Salary Invoices তালিকার **Add Deduction** / **Remove Deduction** (`SalaryInvoicesTable::canManageDeductions()`: `manage_salary_deductions` permission আর invoice-এ payment নেই):

- `AddSalaryDeductionAction` - কারণ `SalaryDeductionReason` (অগ্রিম বেতন ফেরত, বিনা বেতনে ছুটি, অননুমোদিত অনুপস্থিতি, জরিমানা, ক্ষতিপূরণ, অন্যান্য); পরিমাণ > 0 এবং বর্তমান `net_amount`-এর বেশি নয়; "অন্যান্য" হলে মন্তব্য বাধ্যতামূলক; activity log `salary_deduction`
- `RemoveSalaryDeductionAction` - payment-এর আগে; activity log
- `SummarizeSalaryMonthAbsenceAction` - modal-এ শুধু তথ্য: ওই মাসের Absent দিন, আর ওই মাসের approved ছুটির যে দিনগুলো বছরের সীমা পেরিয়েছে; নিজে থেকে কিছু কাটে না
- Teacher-এর **My Salary** প্রতিটা invoice-এর নিচে কর্তন, কারণ ও মন্তব্য দেখায় (`SalaryAdHocDeductionTest`)

## ৯.৭ Payment

| Action | নিয়ম |
|---|---|
| `ProcessIndividualSalaryPaymentAction` | এক ব্যক্তির বাছাই করা invoice-এ admin-এর দেওয়া amount **oldest-first**; শেষটায় partial allowed; একাধিক `SalaryPayment` হলে `SalaryBulkPayment` wrapper |
| `ProcessPayrollBatchPaymentAction` | একাধিক ব্যক্তির invoice **পুরো** due পরিশোধ, partial নয়, এক account; একাধিক হলে wrapper; form-এ running total |

Status: full → Paid, আংশিক → Partial; শেষ payment মুছলে Unpaid-এ ফেরে।

Default account: teacher / staff profile-এর `default_school_account_id`।

## ৯.৮ Account ledger sync

`SalaryPayment` model event → `SyncSalaryPaymentAccountTransactionAction::sync()` - account-এ expense এন্ট্রি; update-এ reverse + repost, delete-এ reverse। বিস্তারিত [Fund Management](10-fund-management.md)।

Balance hint: `SalaryPayments/Schemas/SalaryAccountBalanceHint::text($accountId, $amount, $returning = 0)` - account-এর balance, বা পরে negative হলে লাল সতর্কতা (আটকায় না)। `SalaryPaymentForm` (account live, `amount_paid` `live(onBlur)`), `SalaryPaymentEditForm` (একই account হলে record-এর amount `returning`), `ListSalaryPayments` batch modal (বাছাই করা invoice-এর মোট due)।

## ৯.৯ Notification

invoice তৈরি → `SalaryInvoiceGeneratedNotification`; payment → `SalaryPaymentReceivedNotification` (teacher / staff user)।

## ৯.১০ টেস্ট

`GenerateMonthlySalaryInvoicesActionTest`, `CreateManualSalaryInvoiceActionTest`, `ProcessIndividualSalaryPaymentActionTest`, `ProcessPayrollBatchPaymentActionTest`, `SalaryInvoiceDeductionTest`, `SalaryAdHocDeductionTest`, `SalaryInvoiceStatusTest`, `SalaryStructureAutoCloseTest`, `SalaryStructuresTableSortTest`, `SalaryPaymentAccountTransactionTest`, `SalaryPaymentNotificationTest`, `SalaryFilamentPagesSmokeTest`, `MySalaryPageTest`, `TeacherSalaryOverviewTest`, `ActivityLogSalaryTest`।

## ৯.১১ জানা সমস্যা ও সতর্কতা

1. ~~Ad-hoc deduction-এর UI নেই~~ - ঠিক করা হয়েছে (৯.৬)। সাথে বাগ ঠিক হয়েছে: ad-hoc কর্তন যোগ / মোছায় structure-এর Deduction component মোট কর্তন থেকে বাদ পড়ত।
2. `SalaryInvoiceResource`-এ শুধু List page; invoice edit করার পেজ নেই (view modal আছে)।
3. Salary SMS নেই - শুধু database / push notification।
