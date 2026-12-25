# ক. অ্যাডমিন প্যানেল - নির্দেশিকা

**কার জন্য:** সুপার অ্যাডমিন, অ্যাডমিন, অফিস স্টাফ ও ভারপ্রাপ্ত অ্যাডমিন।

## সূচিপত্র

- [ক.১ লগইন](#ক১-লগইন)
- [ক.২ কে কী দেখতে পান](#ক২-কে-কী-দেখতে-পান)
- [ক.৩ ড্যাশবোর্ড](#ক৩-ড্যাশবোর্ড)
- [ক.৪ বাম পাশের মেনু - সম্পূর্ণ তালিকা](#ক৪-বাম-পাশের-মেনু---সম্পূর্ণ-তালিকা)
- [ক.৪ক মেনু ও ফিচার খোঁজা (Ctrl + K)](#ক৪ক-মেনু-ও-ফিচার-খোঁজা-ctrl--k)
- [ক.৫ নতুন স্কুল সেটআপের চেকলিস্ট](#ক৫-নতুন-স্কুল-সেটআপের-চেকলিস্ট)
- [ক.৬ দৈনন্দিন কাজ](#ক৬-দৈনন্দিন-কাজ)
- [ক.৭ মাসিক কাজ](#ক৭-মাসিক-কাজ)
- [ক.৮ পরীক্ষার মৌসুমের কাজ](#ক৮-পরীক্ষার-মৌসুমের-কাজ)
- [ক.৯ বছর শেষের কাজ](#ক৯-বছর-শেষের-কাজ)
- [ক.১০ সিস্টেম নিজে থেকে যা করে](#ক১০-সিস্টেম-নিজে-থেকে-যা-করে)

---

## ক.১ লগইন

- **ঠিকানা:** `আপনার-স্কুলের-ঠিকানা/admin`
- **লগইন:** ইমেইল ও পাসওয়ার্ড
- **পাসওয়ার্ড ভুলে গেলে:** লগইন পেজে **Forgot password?**
- **অ্যাপ ইনস্টল:** `আপনার-স্কুলের-ঠিকানা/admin/install`

বিস্তারিত: [শুরু করা](../00-getting-started.md)।

## ক.২ কে কী দেখতে পান

| ব্যবহারকারী | কী দেখেন |
|---|---|
| Super Admin | সব মেনু, সব কাজ |
| Admin | যে মেনুগুলোর অনুমতি "admin" রোলে দেওয়া আছে |
| Staff | যে মেনুগুলোর অনুমতি "staff" রোলে দেওয়া আছে |
| Acting Super Admin | Institute Settings সম্পাদনা ছাড়া প্রায় সব |
| Acting Admin | admin রোলের মতোই |

অনুমতি ঠিক করা হয় **User Management → Roles & Permissions** থেকে ([User Management](../features/11-user-management.md))।

## ক.৩ ড্যাশবোর্ড

লগইন করলে প্রথমে ড্যাশবোর্ড খোলে। এখানে এক নজরে স্কুলের অবস্থা দেখা যায়:

| অংশ | কী দেখায় |
|---|---|
| শিক্ষার্থীর আজকের উপস্থিতি | মোট শিক্ষার্থী, উপস্থিত, অনুপস্থিত |
| শিক্ষকের আজকের উপস্থিতি | শিক্ষকদের উপস্থিত ও অনুপস্থিত |
| স্টাফের আজকের উপস্থিতি | স্টাফদের উপস্থিত ও অনুপস্থিত |
| পরীক্ষার সারসংক্ষেপ | মোট পরীক্ষা, প্রকাশিত, অপ্রকাশিত |
| Top Attendance | সবচেয়ে বেশি উপস্থিত শিক্ষার্থী |
| Quick Actions | দ্রুত কাজের বাটন - **Create Exam**, **Result Publish**, **Marksheet**, **Admit Card**, **Manage Class** |
| সতর্কতা (Pending Alerts) | পরীক্ষা শেষ কিন্তু রেজাল্ট প্রকাশ হয়নি; ছুটির আবেদন অপেক্ষমাণ; বকেয়া ফি (কয়টি ইনভয়েস) |
| মার্কস এন্ট্রি বাকি | চলমান (শুরু হয়েছে, রেজাল্ট প্রকাশ হয়নি) যে পরীক্ষায় মার্কস বাকি - কয়টা বিষয় ও কতজন। চাপলে পরীক্ষার পেজ খোলে ([বিস্তারিত](../features/01-academic-structure.md#১১৪ক-মার্কস-কতটা-বাকি-ও-শিক্ষককে-রিমাইন্ড)) |
| Finance Overview | Net Balance (সব অ্যাকাউন্টের ব্যালেন্স), Total Due Fee (মোট বকেয়া), Defaulted Fee |
| আয়-ব্যয়ের চার্ট | সময় অনুযায়ী Income ও Expense |

`[স্ক্রিনশট: অ্যাডমিন ড্যাশবোর্ড]`

## ক.৪ বাম পাশের মেনু - সম্পূর্ণ তালিকা

| গ্রুপ | মেনু | বিস্তারিত |
|---|---|---|
| Academic Structure | Subjects, Groups, Classes, Exam Types, Exams, Result Publish Schedule, Result Rules, Subject Exemptions, Class Routines | [১. Academic Structure](../features/01-academic-structure.md), Class Routines - [১৪. Class Routine](../features/14-class-routine.md) |
| Attendance | Student Attendance, Teacher Attendance, Staff Attendance, Attendance Ranking, Attendance Totals, Late Arrivals, Attendance Devices, Settings | [২. Attendance](../features/02-attendance.md) |
| User Profile | Students, Teachers, Staff, Promote | [৩. User Profile](../features/03-user-profile.md) |
| Fee & Finance | Fee Types, Fee Discounts, Student Discounts, School Accounts, Fee Structures, Fee Packages, Fee Invoices, Fee Payments, Waiver Report | [৪. Fee & Finance](../features/04-fee-and-finance.md) |
| Communication | Notices, Notification Status, FAQ | [৫. Communication](../features/05-communication.md), FAQ: [৫.৯ক](../features/05-communication.md#৫৯ক-faq---সাধারণ-প্রশ্ন-উত্তর) |
| SMS | SMS Settings, SMS Vendors, Recharge Requests, Balance History, SMS Logs | [৬. SMS](../features/06-sms.md) |
| Document Management | Admit Cards, Marksheets, Seat Plan, Student ID Card, Teacher ID Card, Staff ID Card, Attendance Report, Transfer Certificates, Certificates | [৭. Document Management](../features/07-document-management.md) |
| HR & Staff Management | Leave Types, Leave Applications, Acting Admins, Public Holidays | [৮. HR & Staff](../features/08-hr-and-staff.md) |
| Salary Management | Salary Components, Salary Structures, Salary Invoices, Salary Payments, Bulk Payments | [৯. Salary](../features/09-salary-management.md) |
| Fund Management | Transaction Categories, Fund Transactions, Account Transfers, Account Ledger, Account Statement | [১০. Fund Management](../features/10-fund-management.md) |
| User Management | Roles & Permissions | [১১. User Management](../features/11-user-management.md) |
| Activity Log | Activity Log, Search Misses (শুধু Super Admin) | [১২. Activity Log](../features/12-activity-log.md) |
| Institute Settings | Institute Settings (ডানে নিচমুখী তীর ˅ - ক্লিক করলে তীর উপরমুখী হয় ও নিচে সাব মেনু: Institute Profile, Logo, Seal & Signature, Session & Working Days, Result Settings, Marksheet Settings, Print Documents), Grading Scale, Question Bank | [১৩. Institute Settings](../features/13-school-settings.md) |
| (গ্রুপ ছাড়া) | My ID Card - শুধু স্টাফ দেখেন, নিজের আইডি কার্ডের প্রিভিউ ও ছবির পজিশন | [৭.৮ Teacher ID Card ও Staff ID Card](../features/07-document-management.md#৭৮-teacher-id-card-ও-staff-id-card) |
| - | Question Bank (সংযুক্ত থাকলে, নতুন ট্যাবে খোলে) | [১৩.৪](../features/13-school-settings.md#১৩৪-question-bank---প্রশ্নব্যাংক-সংযোগ) |

## ক.৪ক মেনু ও ফিচার খোঁজা (Ctrl + K)

কোন কাজ কোন মেনুতে আছে মনে না থাকলে খুঁজে নিন। উপরের বারে **মেনু খুঁজুন** বক্সে চাপুন, অথবা কীবোর্ডে **Ctrl + K** (Mac-এ **⌘ + K**) বা **/** চাপুন। একটা খোঁজার জানালা খুলবে।

**ধাপ ১:** কী খুঁজছেন লিখুন - বাংলা, ইংরেজি বা বাংলিশ যেকোনোভাবে, এমনকি প্রশ্নের মতো করেও। যেমন: `আইডি কার্ড`, `id card`, `exam mark`, `মার্কস কিভাবে দিব`, `ফি কিভাবে নিব`, `hajira`। শিক্ষার্থীর নাম, Student ID বা রোল লিখলে শিক্ষার্থীও খুঁজে পাবেন।

লেখার সময় বক্সের বাঁ পাশের 🔍 চিহ্নের জায়গায় একটা ছোট ঘুরন্ত গোল চাকা দেখাবে - মানে আপনার লেখা খোঁজা হচ্ছে। ফলাফল এলে চাকা থেমে আবার 🔍 হয়ে যায়।

**ধাপ ২:** নিচে মিলে যাওয়া ফলাফল ভাগ ভাগ করে আসবে:

| ভাগ | কী দেখায় | চাপলে কী হয় |
|---|---|---|
| **মেনু** | বাম পাশের মেনুর পেজ, যেমন **Student ID Card** | পেজটা খোলে |
| **পেজের ভেতরে** | কোনো পেজের ভেতরের অংশ বা বাটন, যেমন Institute Settings-এর **Marksheet Columns & Page**, Marksheets-এর **Generate Marksheets** বাটন | পেজটা খুলে সেই অংশে নিজে থেকে নেমে যায়, ভাঁজ করা থাকলে খুলে দেয় এবং কয়েক সেকেন্ড রঙিন দাগ দিয়ে দেখিয়ে দেয় |
| **কীভাবে করবেন** | এই নির্দেশিকার কোনো অংশ, যেমন **মার্কস এন্ট্রি** | জানালার ভেতরেই খোলে: কোন মেনু দিয়ে যেতে হয় (**মেনু:**) আর ধাপগুলো। নিচে দুটো বাটন - **ওখানে যান →** (সেই মেনুর পেজ খোলে) আর **পুরো নির্দেশিকা পড়ুন ↗** (নতুন ট্যাবে নির্দেশিকার ঠিক সেই অংশ খোলে)। আবার Enter চাপলেও সেই পেজে যায় |
| **শিক্ষার্থী** | নাম, Student ID বা রোল মিললে শিক্ষার্থী - নিচে ক্লাস, সেকশন, রোল ও ID লেখা থাকে | শিক্ষার্থীর প্রোফাইল খোলে |

প্রতিটা ফলাফলের নিচে লেখা থাকে সেটা কোথায় (যেমন `Institute Settings › Institute Settings › Marksheet Settings › Marksheet Columns & Page`) আর এক লাইনে কী কাজের।

**ধাপ ৩:** যেটায় যেতে চান সেটায় চাপুন, অথবা **↑ ↓** দিয়ে বেছে **Enter** চাপুন। **Ctrl + Enter** চাপলে নতুন ট্যাবে খোলে। বন্ধ করতে **Esc**।

**মনে রাখুন:**

- যে মেনু দেখার অনুমতি আপনার নেই, সেটা খোঁজাতেও আসে না - সেই মেনুর ভেতরের অংশ বা তার নির্দেশিকাও না। শিক্ষার্থী আসে শুধু শিক্ষার্থীর তালিকা দেখার অনুমতি থাকলে।
- "কিভাবে", "কোথায়", "how"-এর মতো প্রশ্নের শব্দ খোঁজায় ধরা হয় না, আর অনেক শব্দের বাংলা-ইংরেজি দুটোই চেনে (যেমন exam = পরীক্ষা, mark = নম্বর)।
- নম্বর থাকা লেখায় (যেমন Student ID) শিক্ষার্থী আগে আসে।
- ছোটখাটো বানান ভুল (যেমন `atendance`) বা শব্দের শেষে বিভক্তি (যেমন `মার্কশিটের`) থাকলেও খুঁজে পায়।
- কয়েকটা শব্দ লিখলে যেটায় বেশি শব্দ মেলে সেটা আগে আসে। যেমন শুধু `মার্কশিট` লিখলে **Marksheets** মেনু আগে আসে, `মার্কশিট তৈরি` লিখলে **Generate Marksheets** বাটন।
- যে পেজে আছেন সেই পেজেরই কোনো অংশ বাছলে পেজ আবার লোড হয় না, সরাসরি সেই অংশে নেমে যায়।
- বক্স খালি রেখে খুললে সাম্প্রতিক খোলা মেনুগুলো দেখায় (এই ব্রাউজারে মনে রাখে)।
- কিছু না পেলে অন্য শব্দে চেষ্টা করুন - যেমন বাংলার বদলে ইংরেজি নাম। যে লেখায় কিছু পাওয়া যায়নি সেটা মনে রাখা হয়, Super Admin **Activity Log → Search Misses**-এ দেখতে পান ([১২.৮](../features/12-activity-log.md#১২৮-search-misses---খোঁজায়-যা-পাওয়া-যায়নি))।

**নির্দেশিকা প্যানেলের ভেতরেই:** **পুরো নির্দেশিকা পড়ুন** চাপলে এই ব্যবহার নির্দেশিকাই প্যানেলের ভেতরে খোলে - বাঁ পাশে সব অধ্যায়ের তালিকা, ডানে লেখা। এক অধ্যায়ের লিংক থেকে অন্য অধ্যায়েও যাওয়া যায়।

শিক্ষক প্যানেলেও একই খোঁজা আছে - [খ.৩ক](teacher-panel.md#খ৩ক-মেনু-ও-ফিচার-খোঁজা-ctrl--k)।

## ক.৫ নতুন স্কুল সেটআপের চেকলিস্ট

সুপার অ্যাডমিন হিসেবে এই ক্রমে কাজ করুন:

| ক্রম | কাজ | মেনু |
|---|---|---|
| ১ | নিজের পাসওয়ার্ড বদলান, স্বাক্ষরের ছবি দিন (ফি স্লিপের জন্য) | উপরে ডানে নিজের নাম → প্রোফাইল |
| ২ | প্রতিষ্ঠানের তথ্য, Institute Code, সাপ্তাহিক ছুটি, লোগো, স্বাক্ষর, সিল | Institute Settings → Institute Settings → Institute Profile, Logo, Seal & Signature ও Session & Working Days |
| ৩ | গ্রেডিং স্কেল দেখে নিন | Institute Settings → Grading Scale |
| ৪ | admin ও staff রোলে অনুমতি দিন | User Management → Roles & Permissions |
| ৫ | উপস্থিতির সময় ও দেরির সীমা | Attendance → Settings |
| ৬ | সরকারি ছুটির তালিকা | HR & Staff Management → Public Holidays |
| ৭ | বিষয়, গ্রুপ, ক্লাস, সেকশন, ক্লাসের বিষয় | Academic Structure |
| ৮ | শিক্ষক ও স্টাফ প্রোফাইল (শিক্ষক Excel দিয়েও) | User Profile → Teachers / Staff |
| ৯ | ক্লাসে শ্রেণি শিক্ষক ও বিষয় শিক্ষক | Academic Structure → Classes → Edit |
| ১০ | শিক্ষার্থী ভর্তি (Excel দিয়েও) | User Profile → Students |
| ১১ | স্কুল অ্যাকাউন্ট, ফি-এর ধরন, ফি কাঠামো, ছাড়, ভর্তি প্যাকেজ (Fee Packages) | Fee & Finance |
| ১২ | বেতনের অংশ ও প্রত্যেকের বেতন কাঠামো | Salary Management |
| ১৩ | ছুটির ধরন ও বরাদ্দ | HR & Staff Management → Leave Types |
| ১৪ | SMS চালু ও ঘটনা বেছে নেওয়া, রিচার্জ | SMS → SMS Settings |
| ১৫ | ফিঙ্গারপ্রিন্ট মেশিন (থাকলে) | Attendance → Attendance Devices |
| ১৬ | আইডি কার্ডের ডিজাইন | Document Management → ID Card |

## ক.৬ দৈনন্দিন কাজ

| কাজ | কোথায় |
|---|---|
| ড্যাশবোর্ডের সতর্কতা দেখা | Dashboard |
| শিক্ষার্থীর উপস্থিতি (মেশিন না থাকলে) | Attendance → Student Attendance |
| শিক্ষক ও স্টাফের উপস্থিতি | Attendance → Teacher / Staff Attendance |
| দেরিতে আসা দেখা | Attendance → Late Arrivals |
| ফি আদায় | Fee & Finance → Fee Payments |
| অন্যান্য খরচ এন্ট্রি | Fund Management → Fund Transactions |
| ছুটির আবেদন অনুমোদন | HR & Staff Management → Leave Applications |
| নোটিশ পাঠানো | Communication → Notices |
| শিক্ষার্থী বা স্টাফের পাসওয়ার্ড রিসেট | User Profile → Students / Staff → Edit → Reset Password |
| অনেক শিক্ষার্থীর তথ্য একসাথে ঠিক করা | User Profile → Students → Update (Excel) |

## ক.৭ মাসিক কাজ

| কাজ | কোথায় | নোট |
|---|---|---|
| মাসিক ফি ইনভয়েস | Fee & Finance → Fee Invoices | মাসের ১ তারিখে নিজে থেকে তৈরি হয় - ঠিকমতো হয়েছে কিনা দেখুন |
| বকেয়া দেখা ও SMS | Fee Invoices → ক্লাস | |
| বেতন ইনভয়েস | Salary Management → Salary Invoices | মাসের শেষ দিনে নিজে থেকে তৈরি হয় |
| বেতন প্রদান | Salary Management → Salary Payments → Payroll Batch Payment | |
| মাসিক উপস্থিতি রিপোর্ট | Document Management → Attendance Report | |
| SMS ব্যালেন্স দেখা | SMS → SMS Settings | |
| আয়-ব্যয় মেলানো | Fund Management → Account Ledger | শুরুতে এই মাস দেখায় |
| মাসিক অ্যাকাউন্ট বিবরণী | Fund Management → Account Statement | PDF / Excel নামিয়ে রাখুন |
| মওকুফের হিসাব | Fee & Finance → Waiver Report | কে, কাকে, কত মওকুফ দিয়েছেন |

## ক.৮ পরীক্ষার মৌসুমের কাজ

| ক্রম | কাজ | কোথায় |
|---|---|---|
| ১ | পরীক্ষা তৈরি | Academic Structure → Exams |
| ২ | বিষয় ও নম্বর যাচাই (ক্লাসের Default Subject Configs থেকে নিজে বসে; না বসলে Apply Class Default, অথবা অন্য পরীক্ষা থেকে Copy From Exam) | Exam → Subject Configs |
| ৩ | রুটিন | Exam → Exam Schedule |
| ৪ | এককালীন পরীক্ষা ফি | Fee Structures → Generate Invoices → One-Time |
| ৫ | অ্যাডমিট কার্ড ও সিট প্ল্যান | Document Management |
| ৬ | মার্কস এন্ট্রি (শিক্ষক বা অ্যাডমিন) | Exam → Subject Configs → Enter Marks |
| ৭ | উপস্থিতির মোট (দরকার হলে) | Attendance → Attendance Totals |
| ৮ | মেধাক্রম | Exam → Calculate Rankings |
| ৯ | ট্যাবুলেশন শিট ও রিপোর্ট দেখে যাচাই | Exam → Tabulation Sheet / Exam Report |
| ১০ | রেজাল্ট প্রকাশ | Exam → Published |
| ১১ | মার্কশিট | Document Management → Marksheets |
| ১২ | রেজাল্ট SMS / Push | Exam → Send Result |

## ক.৯ বছর শেষের কাজ

| ক্রম | কাজ | কোথায় |
|---|---|---|
| ১ | বার্ষিক পরীক্ষার রেজাল্ট ও মেধাক্রম | Exams |
| ২ | নতুন বছরের ফি কাঠামো | Fee Structures → Copy to New Session |
| ৩ | শিক্ষার্থীদের পরের ক্লাসে তোলা | User Profile → Promote |
| ৪ | নতুন বছরের শিক্ষক বরাদ্দ | Classes → Edit → Teachers |
| ৫ | নতুন বছরের ছাড় | Fee & Finance → Student Discounts |
| ৬ | নতুন বছরের সরকারি ছুটি | HR & Staff Management → Public Holidays |
| ৭ | বাৎসরিক আইডি কার্ড (প্রয়োজনে) | Document Management → Student ID Card |

## ক.১০ সিস্টেম নিজে থেকে যা করে

| কখন | কী |
|---|---|
| প্রতি মাসের ১ তারিখ সকাল ৭টা | মাসিক ফি ইনভয়েস তৈরি |
| প্রতি মাসের শেষ দিন রাত ১১টা | সেই মাসের বেতন ইনভয়েস তৈরি |
| প্রতি ঘণ্টা | স্কুল ছুটির পর মেশিনে যুক্ত কিন্তু না আসা ব্যক্তিদের Absent |
| প্রতিদিন সকাল ৮টা | ছুটি শেষে কাজে না ফেরা কর্মীদের হিসাব |
| প্রতিদিন রাত ১২:১০ | মেয়াদ শেষ হওয়া ভারপ্রাপ্ত অ্যাডমিন বন্ধ |
| প্রতি কয়েক মিনিট | পৌঁছায়নি এমন Push নোটিফিকেশন আবার পাঠানো |
| প্রতি রবিবার | ২ বছরের পুরনো Activity Log মুছে ফেলা |
| নির্ধারিত সময়ে | নির্ধারিত নোটিশ প্রকাশ |
