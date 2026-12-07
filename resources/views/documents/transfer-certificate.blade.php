@php
    use App\Models\SchoolSetting;
    use App\Support\BengaliNumber;
    use App\Support\PdfImage;

    /**
     * Printed in the current app locale: 'en' gives the English TC, anything
     * else the বাংলা one (BuildTransferCertificatePdfAction sets it).
     *
     * @var \App\Models\TransferCertificate $certificate
     */
    $student = $certificate->student;
    $lang = app()->getLocale() === 'en' ? 'en' : 'bn';
    $isEnglish = $lang === 'en';
    $t = fn (string $bengali, string $english): string => $isEnglish ? $english : $bengali;
    $num = fn (?string $value): string => $isEnglish ? (string) $value : BengaliNumber::convert((string) $value);
    $date = fn ($value): string => $value ? ($isEnglish ? $value->format('d F Y') : $num($value->format('d/m/Y'))) : '-';

    $schoolName = SchoolSetting::schoolName();
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::schoolAddress();
    $logoSrc = PdfImage::path(SchoolSetting::get('school_logo'));
    $sealSrc = PdfImage::path(SchoolSetting::get('school_seal'));
    $signatureSrc = PdfImage::path(SchoolSetting::get('principal_signature'));
    $shortVerifyLink = preg_replace('#^https?://#', '', route('verify'));

    $studentName = $isEnglish
        ? ($student?->user?->name ?: $student?->name_bn)
        : ($student?->name_bn ?: $student?->user?->name);
    $reasonText = $certificate->reason->labelFor($lang).($certificate->reason_note ? " ({$certificate->reason_note})" : '');
    $conductText = $certificate->conduct->labelFor($lang);
    $duesCleared = (float) $certificate->dues_amount <= 0;

    $rows = collect([
        [$t('শিক্ষার্থীর নাম', 'Name of Student'), $studentName],
        [$t('পিতার নাম', "Father's Name"), $student?->father_name],
        [$t('মাতার নাম', "Mother's Name"), $student?->mother_name],
        [$t('জন্ম তারিখ', 'Date of Birth'), $date($student?->date_of_birth)],
        [$t('স্টুডেন্ট আইডি', 'Student ID'), $num($student?->idCardNumber())],
        [$t('ভর্তির তারিখ', 'Date of Admission'), $date($student?->admission_date)],
        [$t('সর্বশেষ শ্রেণি', 'Last Class Attended'), $certificate->class?->display_name],
        [$t('শাখা', 'Section'), $certificate->section?->name],
        [$t('গ্রুপ', 'Group'), $certificate->group?->display_name],
        [$t('রোল নং', 'Roll No.'), $certificate->roll_no ? $num((string) $certificate->roll_no) : null],
        [$t('সেশন', 'Session'), $certificate->session_year ? $num((string) $certificate->session_year) : null],
        [$t('সর্বশেষ পরীক্ষা ও ফল', 'Last Examination & Result'), $certificate->last_exam
            ? $certificate->last_exam.($certificate->last_gpa !== null ? ' - '.$t('জিপিএ', 'GPA').' '.$num(number_format((float) $certificate->last_gpa, 2)) : '')
            : null],
        [$t('প্রতিষ্ঠান ত্যাগের তারিখ', 'Date of Leaving'), $date($certificate->leaving_date)],
        [$t('প্রতিষ্ঠান ত্যাগের কারণ', 'Reason for Leaving'), $reasonText],
        [$t('আচরণ ও চরিত্র', 'Conduct & Character'), $conductText],
    ])->filter(fn (array $row): bool => filled($row[1]));
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">

<head>
    <meta charset="utf-8">
    <style>
        /* The QR, seal and signature live in the page footer, pinned to the
           bottom of the page; margin-bottom leaves room for it inside the
           page border (same layout as the marksheet). */
        @page {
            margin-top: 14mm;
            margin-left: 15mm;
            margin-right: 15mm;
            margin-bottom: 48mm;
            margin-footer: 11mm;
            footer: html_tcFooter;
        }
        body { font-family: 'SolaimanLipi', sans-serif; font-size: 13px; color: #1a1a1a; }
        /* Absolute blocks are placed against the whole A4 page (210 x 297mm),
           so the border always frames the full page. */
        .page-border { position: absolute; top: 7mm; left: 7mm; width: 196mm; height: 283mm; border: 3px double #1a1a1a; }
        .header { text-align: center; border-bottom: 1px solid #1a1a1a; padding-bottom: 8px; }
        .logo { height: 64px; }
        .school-name { font-size: 22px; font-weight: bold; }
        .school-meta { font-size: 11px; color: #444; }
        .title { text-align: center; margin: 14px 0 4px; font-size: 18px; font-weight: bold; text-decoration: underline; }
        .meta { width: 100%; margin: 6px 0 12px; font-size: 12px; }
        .meta td { padding: 0; }
        .details { width: 100%; border-collapse: collapse; }
        .details td { border: 1px solid #999; padding: 6px 8px; vertical-align: top; }
        .details td.label { width: 34%; background: #f3f3f3; font-weight: bold; }
        .statement { margin: 14px 0; line-height: 1.7; text-align: justify; }
        .cancelled { color: #b91c1c; font-size: 20px; font-weight: bold; text-align: center; border: 2px solid #b91c1c; padding: 6px; margin-bottom: 10px; }
        .footer { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .footer td { width: 33%; vertical-align: bottom; font-size: 11px; }
        .qr-caption, .qr-link, .qr-code { font-size: 9px; color: #444; }
        .footer img { width: 40px; }
    </style>
</head>

<body>
    <div class="page-border"></div>

    <htmlpagefooter name="tcFooter">
        <table class="footer">
            <tr>
                <td>
                    <barcode code="{{ $certificate->verificationUrl() }}" type="QR" error="M" size="0.6" disableborder="1" /><br>
                    <span class="qr-caption">{{ $t('স্ক্যান করে যাচাই করুন', 'Scan to verify') }}</span><br>
                    <span class="qr-link">{{ $shortVerifyLink }}</span><br>
                    <span class="qr-code">{{ $t('কোড', 'Code') }}: {{ $certificate->formattedVerificationCode() }}</span>
                </td>
                <td style="text-align: center;">
                    @if ($sealSrc)
                        <img src="{{ $sealSrc }}" alt="Seal" width="50px"><br><br>
                    @else
                        <br><br>
                    @endif
                    {{ $t('প্রতিষ্ঠানের সীল', 'Institute Seal') }}
                </td>
                <td style="text-align: center;">
                    @if ($signatureSrc)
                        <img src="{{ $signatureSrc }}" alt="Signature" width="80px"><br><br>
                    @else
                        <br><br>
                    @endif
                    {{ $t(SchoolSetting::headSignatoryTitle().'-এর স্বাক্ষর', 'Signature of the '.SchoolSetting::headSignatoryTitle()) }}
                </td>
            </tr>
        </table>
    </htmlpagefooter>

    <div class="sheet">
        <div class="header">
            @if ($logoSrc)
                <img class="logo" src="{{ $logoSrc }}"><br>
            @endif
            <div class="school-name">{{ $schoolName }}</div>
            @if ($schoolEiinLine)
                <div class="school-meta">{{ $schoolEiinLine }}</div>
            @endif
            @if ($schoolAddress)
                <div class="school-meta">{{ $schoolAddress }}</div>
            @endif
        </div>

        <div class="title">{{ $t('ছাড়পত্র (Transfer Certificate)', 'TRANSFER CERTIFICATE') }}</div>

        <table class="meta">
            <tr>
                <td>{{ $t('নং', 'No.') }}: <strong>{{ $certificate->tc_no }}</strong></td>
                <td style="text-align: right;">{{ $t('তারিখ', 'Date') }}: <strong>{{ $date($certificate->issue_date) }}</strong></td>
            </tr>
        </table>

        @unless ($certificate->isIssued())
            <div class="cancelled">{{ $t('বাতিলকৃত - এই ছাড়পত্র বৈধ নয়', 'CANCELLED - this certificate is not valid') }}</div>
        @endunless

        <table class="details">
            @foreach ($rows as [$label, $value])
                <tr>
                    <td class="label">{{ $label }}</td>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        </table>

        <div class="statement">
            @if ($isEnglish)
                This is to certify that the above-mentioned student was not involved in any anti-state or
                undisciplined activity while studying at this institution. The student's conduct and character
                were <strong>{{ $conductText }}</strong>.
                @if ($duesCleared)
                    All dues to the institution have been cleared.
                @endif
                I wish the student every success in life.
            @else
                এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, উপরোক্ত শিক্ষার্থী এই প্রতিষ্ঠানে অধ্যয়নকালে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলাবিরোধী
                কার্যকলাপে জড়িত ছিল না। তার আচরণ ও চরিত্র <strong>{{ $conductText }}</strong>।
                @if ($duesCleared)
                    প্রতিষ্ঠানের নিকট তার সকল পাওনা পরিশোধিত।
                @endif
                আমি তার উত্তরোত্তর সাফল্য কামনা করি।
            @endif
        </div>

    </div>
</body>

</html>
