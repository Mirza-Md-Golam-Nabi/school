# ১০. Fund Management - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/10-fund-management.md](../../user-guide/features/10-fund-management.md)

## সূচিপত্র

- [১০.১ কোড ফাইল](#১০১-কোড-ফাইল)
- [১০.২ Database টেবিল](#১০২-database-টেবিল)
- [১০.৩ Permission](#১০৩-permission)
- [১০.৪ Ledger মডেল](#১০৪-ledger-মডেল)
- [১০.৫ Sync action](#১০৫-sync-action)
- [১০.৫ক Ledger-এর নির্ভুলতা রক্ষা](#১০৫ক-ledger-এর-নির্ভুলতা-রক্ষা)
- [১০.৫খ Account transfer](#১০৫খ-account-transfer)
- [১০.৫গ Negative balance guard](#১০৫গ-negative-balance-guard)
- [১০.৬ Attachment](#১০৬-attachment)
- [১০.৭ Widget ও period filter](#১০৭-widget-ও-period-filter)
- [১০.৭ক Account Statement](#১০৭ক-account-statement)
- [১০.৮ টেস্ট](#১০৮-টেস্ট)
- [১০.৯ জানা সমস্যা ও সতর্কতা](#১০৯-জানা-সমস্যা-ও-সতর্কতা)

---

## ১০.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Resources | `app/Filament/Resources/TransactionCategories/`, `FundTransactions/` (category select-এ inline create option), `AccountTransactions/` (read-only ledger + `Widgets/IncomeExpenseOverviewWidget`, `TransactionTypeBreakdownWidget`), `AccountTransfers/` |
| Pages | `app/Filament/Pages/AccountStatement.php` (view `filament.pages.account-statement`), PDF view `documents.account-statement` |
| Actions | `SyncFundTransactionAccountTransactionAction`, `SyncFeePaymentAccountTransactionAction`, `SyncSalaryPaymentAccountTransactionAction`, `SyncFeeTypeAccountTransactionsAction`, `PostSchoolAccountOpeningBalanceAction`, `CheckAccountLedgerAction`, `SyncAccountTransferAccountTransactionAction`, `EnsureAccountsStayInCreditAction`, `BuildAccountStatementAction`, `ExportAccountStatementAction` |
| Command | `CheckAccountLedger` (`accounts:check-ledger`) |
| Controller | `FundTransactionAttachmentController` (`/fund-transactions/{fundTransaction}/attachment`) |
| Models | `TransactionCategory`, `FundTransaction`, `AccountTransaction`, `SchoolAccount`, `AccountTransfer` |
| Enums | `TransactionType` (income / expense), `TransactionSource` (fee_payment / salary / other / opening_balance / transfer; `isInternalMovement()`), `LedgerPeriod` (today / this_month / last_month / this_year / all / custom) |

## ১০.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `transaction_categories` | `name`, `type`, `is_active` |
| `fund_transactions` | `transaction_category_id`, `type` (category থেকে), `school_account_id`, `title`, `amount`, `transaction_date`, `party_name`, `attachment_path` (private disk), `description`, `created_by` |
| `account_transactions` | `account_id` (`cascadeOnDelete`), `transaction_type`, `source_type` + source id (polymorphic-like), `amount`, `transaction_date`, `description`, `created_by` |
| `school_accounts` | `current_balance` |
| `account_transfers` | `from_account_id`, `to_account_id`, `amount`, `transfer_date`, `note`, `created_by` |

`source_type` enum-এ `opening_balance` যোগ হয়েছে migration `2026_12_10_005741_add_opening_balance_to_account_transactions_source_type`-এ, `transfer` যোগ হয়েছে `2026_12_10_021049_create_account_transfers_table`-এ।

## ১০.৩ Permission

`FeePermission` এর ভেতরে: `view/create/edit/delete_transaction_categories`, `*_fund_transactions`, `*_account_transactions`, `*_school_accounts`, `*_account_transfers` - সব resource `HasEntityPermissions`। `AccountStatement` page-এর `canAccess` = `view_account_transactions`। Default grant: migration `2026_12_10_074830_grant_account_transfer_permissions_to_fund_roles` permission-গুলো তৈরি করে, যে role-এর `{action}_fund_transactions` আছে তাকে একই `{action}_account_transfers` দেয়, `acting_admin` থাকলে `SyncActingAdminRolePermissionsAction` চালায় ও permission cache মোছে - তাই deploy-এ শুধু `migrate` যথেষ্ট (`AccountTransferTest`)।

## ১০.৪ Ledger মডেল

`account_transactions` = সব টাকার চলাচলের একমাত্র ledger:

| Source | Type | তৈরি করে |
|---|---|---|
| `fee_payment` | income | `FeePayment` events → `SyncFeePaymentAccountTransactionAction` (fee type-এর fund-এ) |
| `salary` | expense | `SalaryPayment` events → `SyncSalaryPaymentAccountTransactionAction` |
| `other` | category type | `FundTransaction` events → `SyncFundTransactionAccountTransactionAction` |
| `opening_balance` | income | `SchoolAccount::created` → `PostSchoolAccountOpeningBalanceAction` (balance > 0 হলে; `source_id` = account id; balance-এ আবার যোগ হয় না) |
| `transfer` | from-এ expense, to-তে income | `AccountTransfer` events → `SyncAccountTransferAccountTransactionAction` (`source_id` = transfer id) |

প্রতিটা sync: পুরনো transaction reverse (balance ফেরত) → নতুন post (balance আপডেট)। Delete → reverse। `SchoolAccount::current_balance` কখনো হাতে edit নয়। Fee default-এ কোনো ledger এন্ট্রি নেই।

নিয়ম: `SchoolAccount::ledgerBalance()` (income - expense, opening সহ) = `current_balance`। Opening balance ও transfer আয়-ব্যয় নয় (`TransactionSource::isInternalMovement()`) - `AccountTransaction::scopeIncomeOrExpenseOnly()` (আগে `excludingOpeningBalance`) দিয়ে `IncomeExpenseOverviewWidget`, `TransactionTypeBreakdownWidget`, `FinanceOverviewWidget`, `IncomeExpenseChartWidget` আর ledger table-এর `transaction_type` filter এগুলো বাদ দেয়। Ledger তালিকায় (type filter ছাড়া) ও Account Statement-এ এগুলো থাকে।

`AccountTransaction::party` / `partyRoleLabel()` - source অনুযায়ী student, teacher/staff বা vendor/donor; transfer-এ `transferPartyLabel()` = অন্য account-এর নাম (`resolvePartyLabels` batch-এ `AccountTransfer` load করে) (`AccountLedgerPartyLabelTest`)।

## ১০.৫ Sync action

`FundTransaction::booted()`:

- `created` → `sync()`
- `updated` (`amount`, `type`, `school_account_id`, `transaction_date` বদলালে) → `sync()`
- `updated` শুধু `title` বদলালে → `updateDescription()` (ledger এন্ট্রির description; reverse/repost নয়, balance অপরিবর্তিত)
- `deleted` → `reverse()`

## ১০.৫ক Ledger-এর নির্ভুলতা রক্ষা

| ঝুঁকি | সুরক্ষা |
|---|---|
| Category-র type বদলালে পুরনো লেনদেন edit-এ উল্টে যাওয়া | `TransactionCategoryForm`-এ লেনদেন থাকা category-র `type` disabled। `EditFundTransaction::mutateFormDataBeforeSave()` শুধু category বদলালে (`getOriginal('transaction_category_id')`-এর সাথে তুলনা) type আবার নেয় |
| লেনদেন থাকা category delete | `TransactionCategoryResource::getDeleteAuthorizationResponse()` deny (কারণসহ); bulk-এ `DeleteBulkAction::authorizeIndividualRecords()`। তালিকায় `fund_transactions_count` কলাম |
| Account delete করলে ledger cascade-এ মুছে যাওয়া | `SchoolAccount::hasLedgerHistory()` (opening ছাড়া ledger, fund transaction, salary payment, salary bulk payment) থাকলে `SchoolAccountResource::getDeleteAuthorizationResponse()` deny + bulk-এ `authorizeIndividualRecords()` + model `deleting` hook `false` ফেরত দেয়। শুধু opening balance থাকলে delete চলে |
| Balance ও ledger না মেলা | School Accounts তালিকায় **Ledger** icon কলাম (`withSum` দিয়ে income/expense); না মিললে লাল, tooltip-এ ledger-এর অঙ্ক |

### `accounts:check-ledger`

`php artisan accounts:check-ledger [--apply]` (`CheckAccountLedger` → `CheckAccountLedgerAction`) - `--apply` ছাড়া শুধু তালিকা:

1. **Balance ≠ ledger** account - পার্থক্য ধনাত্মক আর opening এন্ট্রি নেই হলে (`fixable`) `--apply` পার্থক্যটা Opening Balance এন্ট্রি হিসেবে বসায় (তারিখ = account-এর `created_at`); বাকিগুলো "Check by hand"। পুরনো account-গুলোর জন্য - যাদের opening balance ledger-এ ছিল না - deploy-এর পর প্রতিটা site-এ একবার চালাতে হবে।
2. **পুরনো title** দেখানো fund transaction ledger এন্ট্রি - `--apply` description ঠিক করে।
3. **Category-র type-এর সাথে না মেলা** fund transaction - শুধু তালিকা, বদলায় না।

Account balance কখনো বদলায় না; সব fix এক DB transaction-এ।

## ১০.৫খ Account transfer

`AccountTransfer` model (`LogsActivity`) - `created` → `sync()`; `updated` (account / amount / date / note বদলালে) → `sync()`; `deleted` → `reverse()`। `SyncAccountTransferAccountTransactionAction::sync()` পুরনো দুই এন্ট্রি reverse করে from-এ expense ("Transfer to X" + note) আর to-তে income ("Transfer from Y" + note) post করে, দুই balance আপডেট। Form-এ account option "Name (৳balance)", `to_account_id` `different('from_account_id')`। Table filter From / To / `periodFilter('transfer_date', AllTime)`। Navigation sort 3 (Account Ledger 4, Account Statement 5)। `SchoolAccount::hasLedgerHistory()` transfer এন্ট্রিও ধরে, তাই transfer থাকা account delete হয় না।

## ১০.৫গ Negative balance guard

`EnsureAccountsStayInCreditAction::handle(array $balanceChanges, string $errorKey = 'data.amount')` - `[account_id => signed change]` নিয়ে কোনো account `current_balance + change < 0` হলে `ValidationException` (বাংলা বার্তা, account-এর নাম ও পরের balance)। `addChange()` helper।

| কোথায় | নিয়ম |
|---|---|
| `CreateFundTransaction` | expense হলে `-amount` |
| `EditFundTransaction::ensureAccountsStayInCredit()` | পুরনো signed amount পুরনো account-এ ফেরত + নতুনটা নতুন account-এ |
| `CreateAccountTransfer` / `EditAccountTransfer` | from-এ `-amount`, to-তে `+amount`; edit-এ পুরনো transfer আগে উল্টে |
| Salary | আটকায় না - `SalaryAccountBalanceHint::text()` helper text-এ balance বা লাল সতর্কতা (`SalaryPaymentForm`, `SalaryPaymentEditForm`, `ListSalaryPayments`-এর batch modal) |

Fee payment income, তাই guard লাগে না।

## ১০.৬ Attachment

- `FileUpload` private disk - helper text: শুধু Fund Transactions দেখার অনুমতি থাকলে দেখা যাবে
- Controller: `auth()->check()` নইলে 401; `can(FeePermission::VIEW_FUND_TRANSACTIONS)` নইলে 403 (super-admin `Gate::before`-এ পার); file না থাকলে 404। Route-এ `auth` middleware নেই (named `login` route না থাকায়)
- `FundTransactionAttachmentAccessTest`

## ১০.৭ Widget ও period filter

**`AccountTransactionsTable::periodFilter(string $column = 'transaction_date', LedgerPeriod $default = ThisMonth, string $name = 'transaction_date')`** - একই period filter ledger, Fund Transactions (default AllTime), Account Transfers, Account Statement ও Waiver Report-এ। Schema: `period` select (live) + Custom হলে `from` / `until`; query `LedgerPeriod::rangeFromState()`; indicator "Period: ..."। Ledger ও Fund Transactions table-এ `FiltersLayout::AboveContentCollapsible` + `deferFilters(false)`; filter state URL-এ (`filters[transaction_date][period]=this_month`)।

- `ListAccountTransactions` - `ExposesTableToWidgets`; `#[On('ledger-period-selected')] selectLedgerPeriod()` ও `#[On('ledger-type-selected')] selectLedgerType()` → `setLedgerFilter()` (`tableFilters` + `tableDeferredFilters`, তারপর `handleTableFilterUpdates()`)। পুরনো `?type=&from=&until=` URL property বাদ
- `IncomeExpenseOverviewWidget` - `InteractsWithPageTable`; preset বাটন ও card (`wire:click` → event dispatch); অঙ্ক = page table query (`filteredIds()` = `reorder()->select('account_transactions.id')` subquery) + `incomeOrExpenseOnly()`, তাই account / source filter-ও মানে। `transaction_type` filter থাকলে লুকায়
- `TransactionTypeBreakdownWidget` - type filter থাকলে দেখায়: fixed source (income-এ Fee Payment, expense-এ Salary) + প্রতিটা category (`fund_transactions` ↔ `account_transactions` ↔ `transaction_categories` join) + বাকিটা "Others"। Category-র URL → `FundTransactionResource` (`transaction_date`, `transaction_category_id`, `school_account_id` filter)
- `FinanceOverviewWidget` (dashboard) লিংক → `filters[transaction_date][period]=this_month`
- `FundTransactionsTable` - search `title`, `party_name`, `description`; amount কলামে `Sum` summarizer দুটো (`income_total`, `expense_total`, `type` দিয়ে)
- `IncomeExpenseOverviewWidgetTest`

## ১০.৭ক Account Statement

`AccountStatement` page (Fund Management, sort 5) - account `SelectFilter` (default প্রথম account) + `periodFilter` (ThisMonth)। `BuildAccountStatementAction`:
- `openingBalance()` = range শুরুর আগের সব ledger এন্ট্রির (opening / transfer সহ) income − expense; `summary()` → `opening`, `received`, `paid`, `closing`
- `entriesQuery()` - তারিখ ও id ক্রমে; `rows()` export-এর জন্য running balance; `pageBalances()` table-এর বর্তমান page-এর running balance (page-এর আগের এন্ট্রি যোগ করে), page-এ `WeakMap` cache
- `ExportAccountStatementAction` - `pdf()` (`documents.account-statement`, mPDF), `spreadsheet()` (PhpSpreadsheet temp xlsx), `fileName()` যেমন `account-statement-cash-2026-05-01-to-2026-05-31.xlsx`

## ১০.৮ টেস্ট

`FundTransactionAccountBalanceTest`, `FundLedgerIntegrityTest`, `FundTransactionAttachmentAccessTest`, `FundTransactionFilamentPagesSmokeTest`, `AccountLedgerPartyLabelTest`, `IncomeExpenseOverviewWidgetTest`, `ActivityLogFinanceLedgerTest`, `SchoolAccountFeeSyncTest`, `SalaryPaymentAccountTransactionTest`, `AccountTransferTest`, `AccountStatementTest`।

## ১০.৯ জানা সমস্যা ও সতর্কতা

1. ~~Attachment controller `isStaff()` দেখে~~ - ঠিক করা হয়েছে, এখন `view_fund_transactions` permission (১০.৬)।
2. ~~Transfer-এর আলাদা ধরন নেই~~ - `account_transfers` যোগ হয়েছে (১০.৫খ)। আগের দুই-fund-transaction দিয়ে করা transfer আয়-ব্যয়ে গোনা হয়ে থাকে; সেগুলো নিজে থেকে বদলানো হয় না।
3. ~~Balance negative হতে বাধা নেই~~ - fund transaction expense ও transfer-এ আটকায় (১০.৫গ); salary-তে শুধু সতর্কতা, ইচ্ছাকৃত। পুরনো ডেটায় আগে থেকে negative account থাকতে পারে।
4. Guard form-level (Filament page) - কোড বা tinker থেকে সরাসরি model তৈরি করলে চেক হয় না।
