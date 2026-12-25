@php
    use App\Support\BengaliNumber;

    /**
     * A studentship certificate in the current app locale: 'en' or বাংলা.
     * The heading and text were filled in and escaped when it was issued.
     *
     * @var \App\Models\StudentCertificate $certificate
     */
    $lang = app()->getLocale() === 'en' ? 'en' : 'bn';
    $t = fn (string $bengali, string $english): string => $lang === 'en' ? $english : $bengali;
    $content = $certificate->content[$lang];
    $issueDate = $lang === 'en'
        ? $certificate->issue_date->format('d F Y')
        : BengaliNumber::convert($certificate->issue_date->format('d/m/Y'));
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin-top: 14mm;
            margin-left: 18mm;
            margin-right: 18mm;
            margin-bottom: 48mm;
            margin-footer: 11mm;
            footer: html_certificateFooter;
        }
        body { font-family: 'SolaimanLipi', sans-serif; font-size: 16px; color: #1a1a1a; }
        .page-border { position: absolute; top: 7mm; left: 7mm; width: 196mm; height: 283mm; border: 3px double #1a1a1a; }
        @include('documents.partials.certificate-styles')
        .meta { width: 100%; margin: 14px 0 0; font-size: 13px; }
        .meta td { padding: 0; }
        .title { text-align: center; margin: 34px 0 30px; font-size: 24px; font-weight: bold; text-decoration: underline; }
        .statement { line-height: 2; text-align: justify; }
    </style>
</head>

<body>
    <div class="page-border"></div>

    @include('documents.partials.certificate-footer')

    @include('documents.partials.certificate-header')

    <table class="meta">
        <tr>
            <td>{{ $t('নং', 'No.') }}: <strong>{{ $certificate->certificate_no }}</strong></td>
            <td style="text-align: right;">{{ $t('তারিখ', 'Date') }}: <strong>{{ $issueDate }}</strong></td>
        </tr>
    </table>

    <div class="title">{{ $content['title'] }}</div>

    @unless ($certificate->isIssued())
        <div class="cancelled">{{ $t('বাতিলকৃত - এই কাগজ বৈধ নয়', 'CANCELLED - this certificate is not valid') }}</div>
    @endunless

    <div class="statement">{!! $content['body'] !!}</div>
</body>

</html>
