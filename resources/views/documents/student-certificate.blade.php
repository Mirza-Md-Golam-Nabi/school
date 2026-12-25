@php
    use App\Support\BengaliNumber;

    /**
     * A studentship certificate or testimonial in the current app locale: 'en' or বাংলা.
     * The heading and text were filled in and escaped when it was issued.
     *
     * @var \App\Models\StudentCertificate $certificate
     * @var bool $isLandscape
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
        .page-border { position: absolute; top: 7mm; left: 7mm; width: {{ $isLandscape ? 283 : 196 }}mm; height: {{ $isLandscape ? 196 : 283 }}mm; border: 3px double #1a1a1a; }
        .page-border-inner { position: absolute; top: 9.5mm; left: 9.5mm; width: 278mm; height: 191mm; border: 1px solid #b08d3c; }
        @include('documents.partials.certificate-styles')
        .meta { width: 100%; margin: 14px 0 0; font-size: 13px; }
        .meta td { padding: 0; }
        .title { text-align: center; margin: {{ $isLandscape ? '14px 0 14px' : '34px 0 30px' }}; font-size: {{ $isLandscape ? 28 : 24 }}px; font-weight: bold; text-decoration: underline; }
        .statement { font-size: {{ $isLandscape ? 19 : 16 }}px; line-height: 2; text-align: justify; }
    </style>
</head>

<body>
    <div class="page-border"></div>
    @if ($isLandscape)
        <div class="page-border-inner"></div>
    @endif

    @include('documents.partials.certificate-footer')
    {{-- In a PDF of many certificates each page needs its own QR code. --}}
    <sethtmlpagefooter name="certificateFooter" value="on" show-this-page="1" />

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
