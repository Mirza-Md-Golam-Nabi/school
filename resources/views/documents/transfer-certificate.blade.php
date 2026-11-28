@php
    use App\Models\SchoolSetting;
    use App\Support\BengaliNumber;
    use App\Support\PdfImage;

    /** @var \App\Models\TransferCertificate $certificate */
    $student = $certificate->student;
    $bn = fn (?string $value): string => BengaliNumber::convert((string) $value);
    $date = fn ($value): string => $value ? $bn($value->format('d/m/Y')) : '—';

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::get('school_address', '');
    $logoSrc = PdfImage::path(SchoolSetting::get('school_logo'));
    $sealSrc = PdfImage::path(SchoolSetting::get('school_seal'));
    $signatureSrc = PdfImage::path(SchoolSetting::get('principal_signature'));
    $shortVerifyLink = preg_replace('#^https?://#', '', route('verify'));

    $reasonText = $certificate->reason->getLabel().($certificate->reason_note ? " ({$certificate->reason_note})" : '');
    $duesCleared = (float) $certificate->dues_amount <= 0;

    $rows = collect([
        ['শিক্ষার্থীর নাম', $student?->name_bn ?: $student?->user?->name],
        ['পিতার নাম', $student?->father_name],
        ['মাতার নাম', $student?->mother_name],
        ['জন্ম তারিখ', $date($student?->date_of_birth)],
        ['স্টুডেন্ট আইডি', $bn($student?->idCardNumber())],
        ['ভর্তির তারিখ', $date($student?->admission_date)],
        ['সর্বশেষ শ্রেণি', $certificate->class?->display_name],
        ['শাখা', $certificate->section?->name],
        ['গ্রুপ', $certificate->group?->display_name],
        ['রোল নং', $certificate->roll_no ? $bn((string) $certificate->roll_no) : null],
        ['সেশন', $certificate->session_year ? $bn((string) $certificate->session_year) : null],
        ['সর্বশেষ পরীক্ষা ও ফল', $certificate->last_exam
            ? $certificate->last_exam.($certificate->last_gpa !== null ? ' — জিপিএ '.$bn(number_format((float) $certificate->last_gpa, 2)) : '')
            : null],
        ['প্রতিষ্ঠান ত্যাগের তারিখ', $date($certificate->leaving_date)],
        ['প্রতিষ্ঠান ত্যাগের কারণ', $reasonText],
        ['আচরণ ও চরিত্র', $certificate->conduct->getLabel()],
    ])->filter(fn (array $row): bool => filled($row[1]));
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px; }
        body { font-family: 'SolaimanLipi', sans-serif; font-size: 13px; color: #1a1a1a; }
        .frame { border: 3px double #1a1a1a; padding: 22px 26px; }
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
        .footer { width: 100%; margin-top: 34px; }
        .footer td { vertical-align: bottom; }
        .qr-caption, .qr-link, .qr-code { font-size: 9px; color: #444; }
        .signature img { height: 42px; }
        .signature-line { border-top: 1px solid #1a1a1a; padding-top: 3px; text-align: center; }
    </style>
</head>

<body>
    <div class="frame">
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

        <div class="title">ছাড়পত্র (Transfer Certificate)</div>

        <table class="meta">
            <tr>
                <td>নং: <strong>{{ $certificate->tc_no }}</strong></td>
                <td style="text-align: right;">তারিখ: <strong>{{ $date($certificate->issue_date) }}</strong></td>
            </tr>
        </table>

        @unless ($certificate->isIssued())
            <div class="cancelled">বাতিলকৃত — এই ছাড়পত্র বৈধ নয়</div>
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
            এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, উপরোক্ত শিক্ষার্থী এই প্রতিষ্ঠানে অধ্যয়নকালে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলাবিরোধী
            কার্যকলাপে জড়িত ছিল না। তার আচরণ ও চরিত্র <strong>{{ $certificate->conduct->getLabel() }}</strong>।
            @if ($duesCleared)
                প্রতিষ্ঠানের নিকট তার সকল পাওনা পরিশোধিত।
            @endif
            আমি তার উত্তরোত্তর সাফল্য কামনা করি।
        </div>

        <table class="footer">
            <tr>
                <td style="width: 30%;">
                    <barcode code="{{ $certificate->verificationUrl() }}" type="QR" error="M" size="0.7" disableborder="1" /><br>
                    <span class="qr-caption">স্ক্যান করে যাচাই করুন</span><br>
                    <span class="qr-link">{{ $shortVerifyLink }}</span><br>
                    <span class="qr-code">কোড: {{ $certificate->formattedVerificationCode() }}</span>
                </td>
                <td style="width: 35%; text-align: center;">
                    @if ($sealSrc)
                        <img src="{{ $sealSrc }}" style="height: 70px;">
                    @endif
                </td>
                <td style="width: 35%;" class="signature">
                    <div style="text-align: center;">
                        @if ($signatureSrc)
                            <img src="{{ $signatureSrc }}">
                        @endif
                    </div>
                    <div class="signature-line">প্রধান শিক্ষকের স্বাক্ষর</div>
                </td>
            </tr>
        </table>
    </div>
</body>

</html>
