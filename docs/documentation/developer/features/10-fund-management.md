# ১০. Fund Management - Developer Reference

ব্যবহারকারী নির্দেশিকা: [../../user-guide/features/10-fund-management.md](../../user-guide/features/10-fund-management.md)

## সূচিপত্র

- [১০.১ কোড ফাইল](#১০১-কোড-ফাইল)
- [১০.২ Database টেবিল](#১০২-database-টেবিল)
- [১০.৩ Permission](#১০৩-permission)
- [১০.৪ Ledger মডেল](#১০৪-ledger-মডেল)
- [১০.৫ Sync action](#১০৫-sync-action)
- [১০.৫ক Ledger-এর নির্ভুলতা রক্ষা](#১০৫ক-ledger-এর-নির্ভুলতা-রক্ষা)
- [১০.৬ Attachment](#১০৬-attachment)
- [১০.৭ Widget](#১০৭-widget)
- [১০.৮ টেস্ট](#১০৮-টেস্ট)
- [১০.৯ জানা সমস্যা ও সতর্কতা](#১০৯-জানা-সমস্যা-ও-সতর্কতা)

---

## ১০.১ কোড ফাইল

| অংশ | ফাইল |
|---|---|
| Resources | `app/Filament/Resources/TransactionCategories/`, `FundTransactions/` (category select-এ inline create option), `AccountTransactions/` (read-only ledger + `Widgets/IncomeExpenseOverviewWidget`, `TransactionTypeBreakdownWidget`) |
| Actions | `SyncFundTransactionAccountTransactionAction`, `SyncFeePaymentAccountTransactionAction`, `SyncSalaryPaymentAccountTransactionAction`, `SyncFeeTypeAccountTransactionsAction`, `PostSchoolAccountOpeningBalanceAction`, `CheckAccountLedgerAction` |
| Command | `CheckAccountLedger` (`accounts:check-ledger`) |
| Controller | `FundTransactionAttachmentController` (`/fund-transactions/{fundTransaction}/attachment`) |
| Models | `TransactionCategory`, `FundTransaction`, `AccountTransaction`, `SchoolAccount` |
| Enums | `TransactionType` (income / expense), `TransactionSource` (fee_payment / salary / other / opening_balance) |

## ১০.২ Database টেবিল

| টেবিল | নোট |
|---|---|
| `transaction_categories` | `name`, `type`, `is_active` |
| `fund_transactions` | `transaction_category_id`, `type` (category থেকে), `school_account_id`, `title`, `amount`, `transaction_date`, `party_name`, `attachment_path` (private disk), `description`, `created_by` |
| `account_transactions` | `account_id` (`cascadeOnDelete`), `transaction_type`, `source_type` + source id (polymorphic-like), `amount`, `transaction_date`, `description`, `created_by` |
| `school_accounts` | `current_balance` |

`source_type` enum-এ `opening_balance` যোগ হয়েছে migration `2026_12_10_005741_add_opening_balance_to_account_transactions_source_type`-এ।

## ১০.৩ Permission

`FeePermission` এর ভেতরে: `view/create/edit/delete_transaction_categories`, `*_fund_transactions`, `*_account_transactions`, `*_school_accounts` - সব resource `HasEntityPermissions`।

## ১০.৪ Ledger মডেল

`account_transactions` = সব টাকার চলাচলের একমাত্র ledger:

| Source | Type | তৈরি করে |
|---|---|---|
| `fee_payment` | income | `FeePayment` events → `SyncFeePaymentAccountTransactionAction` (fee type-এর fund-এ) |
| `salary` | expense | `SalaryPayment` events → `SyncSalaryPaymentAccountTransactionAction` |
| `other` | category type | `FundTransaction` events → `SyncFundTransactionAccountTransactionAction` |
| `opening_balance` | income | `SchoolAccount::created` → `PostSchoolAccountOpeningBalanceAction` (balance > 0 হলে; `source_id` = account id; balance-এ আবার যোগ হয় না) |

প্রতিটা sync: পুরনো transaction reverse (balance ফেরত) → নতুন post (balance আপডেট)। Delete → reverse। `SchoolAccount::current_balance` কখনো হাতে edit নয়। Fee default-এ কোনো ledger এন্ট্রি নেই।

নিয়ম: `SchoolAccount::ledgerBalance()` (income - expense, opening সহ) = `current_balance`। Opening balance আয় নয় - `AccountTransaction::scopeExcludingOpeningBalance()` দিয়ে `IncomeExpenseOverviewWidget`, `FinanceOverviewWidget`, `IncomeExpenseChartWidget` আর `ListAccountTransactions`-এর `?type=` লিংক এটা বাদ দেয়। `TransactionTypeBreakdownWidget` source ধরে যোগ করে, তাই এমনিতেই বাদ পড়ে।

`AccountTransaction::party` / `partyRoleLabel()` - source অনুযায়ী student, teacher/staff বা vendor/donor (`AccountLedgerPartyLabelTest`)।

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

## ১০.৬ Attachment

- `FileUpload` private disk - helper text: শুধু admin/staff দেখবে
- Controller: `auth()->check()` নইলে 401; `isAdmin() || isSuperAdmin() || isStaff()` নইলে 403; file না থাকলে 404। Route-এ `auth` middleware নেই (named `login` route না থাকায়)
- `FundTransactionAttachmentAccessTest`

## ১০.৭ Widget

- `IncomeExpenseOverviewWidget` - URL state `type`, `from`, `until`; income / expense মোট; ক্লিক → filtered ledger
- `TransactionTypeBreakdownWidget` - `source_type` অনুযায়ী যোগফল
- `IncomeExpenseOverviewWidgetTest`

## ১০.৮ টেস্ট

`FundTransactionAccountBalanceTest`, `FundLedgerIntegrityTest`, `FundTransactionAttachmentAccessTest`, `FundTransactionFilamentPagesSmokeTest`, `AccountLedgerPartyLabelTest`, `IncomeExpenseOverviewWidgetTest`, `ActivityLogFinanceLedgerTest`, `SchoolAccountFeeSyncTest`, `SalaryPaymentAccountTransactionTest`।

## ১০.৯ জানা সমস্যা ও সতর্কতা

1. Attachment controller `isStaff()` দেখে, fund transaction permission নয় - যেকোনো staff যেকোনো বিল দেখতে পারে।
2. Account থেকে account-এ transfer-এর আলাদা ধরন নেই - দুটো fund transaction (expense + income) দিয়ে করতে হয়।
3. Account balance negative হতে বাধা নেই।
