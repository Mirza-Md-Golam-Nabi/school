# Planned Deletions (ভবিষ্যতে যা ডিলিট করা হবে)

এই ফাইলে সেই কোডগুলোর তালিকা আছে, যেগুলো এখনো চালু আছে কিন্তু পরে ডিলিট করার প্ল্যান করা হয়েছে।
প্রতিটা অংশে আছে: কেন ডিলিট করা হবে, কোন ফাইল পুরো ডিলিট হবে (কমান্ডসহ), আর কোন ফাইলে শুধু কিছু লাইন বদলাতে হবে।

কাজ শেষ হলে সেই অংশটা এই ফাইল থেকে মুছে দিন।

---

## 1. পুরনো "Simple" Admit Card ডিজাইন

- **যোগ করা হয়েছে:** 2026-12-02
- **কারণ:** নতুন **Compact** ডিজাইন (A4-এর সমান চওড়া, এক পেজে ৩টা, রুটিন ছাড়া) এখন default। পুরনো Simple ডিজাইন (এক পেজে ৮টা ছোট কার্ড) আর লাগবে না।
- **যেটা থাকবে:** `compact` আর `with_routine` ডিজাইন।

### ধাপ ১: ডাটাবেসের পুরনো কার্ডগুলো Compact-এ সরানো

ডিলিট করার আগে একটা migration বানান (`php artisan make:migration move_simple_admit_cards_to_compact --no-interaction`), যেটা:

- `admit_cards`-এ `design = 'simple'` থাকা সব row-কে `design = 'compact'` এবং `is_generated = false` করবে (যাতে PDF নতুন ডিজাইনে আবার তৈরি হয়)।
- `admit_cards.design` কলামের default `'simple'` থেকে বদলে `'compact'` করবে।

### ধাপ ২: পুরো ফাইল ডিলিট (কমান্ড)

```bash
git rm resources/views/documents/admit-card.blade.php \
       resources/views/documents/admit-card-sheet.blade.php
```

PowerShell থেকে একই কমান্ড এক লাইনে:

```powershell
git rm resources/views/documents/admit-card.blade.php resources/views/documents/admit-card-sheet.blade.php
```

### ধাপ ৩: যে ফাইলগুলোতে শুধু কিছু অংশ বদলাতে হবে

| ফাইল | কী করতে হবে |
|---|---|
| `app/Enums/AdmitCardDesign.php` | `case Simple`, আর `getLabel()` ও `view()`-এর `self::Simple` লাইন মুছুন। |
| `app/Actions/BuildCombinedClassAdmitCardsPdfAction.php` | `writeSimpleCards()` method, `ROW_FIT_TOLERANCE_MM` constant, `$simpleCards` এবং এর `startOnNewPage`-এর শর্ত মুছুন। `?? AdmitCardDesign::Simple` বদলে `?? AdmitCardDesign::Compact` করুন। class-এর docblock ঠিক করুন। |
| `app/Actions/RenderAdmitCardPdfAction.php` | `?? AdmitCardDesign::Simple` বদলে `?? AdmitCardDesign::Compact` করুন। |
| `app/Actions/GenerateAdmitCardsForExamAction.php` | parameter default `AdmitCardDesign::Simple` বদলে `AdmitCardDesign::Compact` করুন। |
| `app/Actions/GenerateAdmitCardsForExamTypeAction.php` | একইভাবে default `Compact` করুন। |
| `lang/bn.json` | `"Exam Period"` আর `":start to :end"` শুধু এই দুই ফাইলে ব্যবহার হয়, তাই মুছে দেওয়া যায়। (`"School Seal"` রাখুন, অন্য document-এ লাগে।) |

### ধাপ ৪: টেস্ট আপডেট

এই টেস্টগুলো Simple ডিজাইন বা তার ভিউ ব্যবহার করে। মুছবেন নাকি Compact-এ বদলাবেন, ঠিক করে নিন:

| ফাইল | টেস্ট / লাইন |
|---|---|
| `tests/Feature/BuildCombinedClassAdmitCardsPdfActionTest.php` | ৮টা কার্ড প্রতি পেজ আর top cut line-এর টেস্টগুলো (`documents.admit-card-sheet`)। এগুলো Simple ডিজাইনের জন্য, মুছে দেওয়া যাবে। |
| `tests/Feature/AdmitCardRoutineTest.php` | `prints the simple card and the class sheet student info in বাংলা`, `adds Powered by Next Fusion to the simple admit card too` মুছুন। অন্য টেস্টে `AdmitCardDesign::Simple` বদলে `Compact` করুন। |
| `tests/Feature/MarksheetHeaderAndPhotoTest.php` | `documents.admit-card` ব্যবহার করা টেস্টটা Compact ভিউতে (`documents.admit-card-compact`) সরান। |
| `tests/Feature/VerifyAdmitCardTest.php` | `AdmitCardDesign::Simple` বদলে `Compact` করুন। |
| `tests/Feature/AdmitCardBundleTest.php` | `'design' => 'simple'` বদলে `'compact'` করুন। |
| `tests/Feature/ManageClassAdmitCardsDownloadTest.php` | `'design' => 'simple'` বদলে `'compact'` করুন। |
| `tests/Feature/AdmitCardCompactTest.php` | `starts each design on its own page in the class sheet` টেস্টে Simple-এর বদলে `WithRoutine` কার্ড ব্যবহার করুন। |

### ধাপ ৫: কিছু বাদ পড়ল কিনা যাচাই

নিচের কমান্ড কিছুই না দেখালে কাজ শেষ:

```bash
git grep -n -e "AdmitCardDesign::Simple" -e "'simple'" -e "documents.admit-card'" -e "documents.admit-card-sheet" -e "writeSimpleCards" -- app resources tests
```

তারপর:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact
```
