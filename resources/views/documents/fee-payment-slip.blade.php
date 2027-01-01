{{--
    The fee payment slip. One template for both the PDF and the slip page of
    the panels ($forBrowser), so what is printed from either is the same.

    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\FeePayment> $payments
    @var bool|null $forBrowser  the slip page: needs $pdfUrl, $fileName and $backUrl too
--}}
@php
    use App\Models\FeePayment;
    use App\Models\SchoolSetting;
    use App\Support\PdfImage;
    use Carbon\Carbon;

    $forBrowser ??= false;
    $imageSrc = $forBrowser ? PdfImage::dataUri(...) : PdfImage::path(...);

    $firstPayment = $payments->first();
    $student = $firstPayment->student;
    $baseReceiptNo = preg_replace('#/\d+$#', '', $firstPayment->receipt_no);
    $showsQrCode = FeePayment::showsQrCode() && filled($firstPayment->verification_code);

    // Total Due is the student's whole outstanding balance just before this
    // slip was paid; Current Due is what is left after it.
    ['total_due' => $totalDue, 'waiver' => $totalWaiver, 'paid' => $totalPaid, 'current_due' => $currentDue] = FeePayment::slipTotals($payments);

    // The discount is given on the whole bill, so only its total is printed.
    $hasDiscount = $totalWaiver > 0;
    $labelSpan = 3;

    // Printed in this order, two per row (left, right); a detail with no value is left out.
    $studentDetailRows = collect([
        'Student Name' => $student->user?->name,
        'Student ID' => $student->idCardNumber(),
        'Receipt No.' => $baseReceiptNo,
        'Date' => $firstPayment->payment_date?->format('d M Y'),
        'Class' => $student->class?->display_name,
        'Roll No' => $student->roll_no !== null ? sprintf('%02d', $student->roll_no) : null,
        'Group' => $student->group?->name,
        'Section' => $student->section?->name,
        'Guardian Mobile' => $student->guardian_phone,
        'Payment By' => $firstPayment->payment_method?->getLabel(),
    ])->filter(fn (?string $value): bool => filled($value))->chunk(2);

    $amountToWords = function (float $amount): string {
        $taka = (int) floor($amount);
        $poisha = (int) round(($amount - $taka) * 100);

        $spellout = new NumberFormatter('en', NumberFormatter::SPELLOUT);

        $words = ucwords($spellout->format($taka)).' Taka';

        if ($poisha > 0) {
            $words .= ' And '.ucwords($spellout->format($poisha)).' Poisha';
        }

        return $words.' Only';
    };

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::get('school_address', '');
    $schoolEstablishedYear = SchoolSetting::get('school_established_year', '');
    $schoolAddressLine = collect([
        $schoolAddress,
        $schoolEstablishedYear ? "Established: {$schoolEstablishedYear}" : null,
    ])->filter()->implode(' | ');

    $logoSrc = $imageSrc(SchoolSetting::get('school_logo'));
    $headSignatureSrc = $imageSrc(SchoolSetting::get('principal_signature'));
    $receiverSignatureSrc = $imageSrc($firstPayment->receivedBy?->documentSignaturePath());
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    @if ($forBrowser)
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ basename($fileName, '.pdf') }}</title>
    @endif
    <style>
        @unless ($forBrowser)
        /* The signatures live in the page footer, pinned to the bottom of the
           page; margin-bottom leaves room for it inside the page border. */
        @page {
            margin-top: 10mm;
            margin-left: 10mm;
            margin-right: 10mm;
            margin-bottom: 44mm;
            margin-footer: 8mm;
            footer: html_feeSlipFooter;
        }
        @endunless

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 12px;
            color: #1a1a1a;
        }

        @unless ($forBrowser)
        /* Absolute blocks are placed against the whole A5 page (148 x 210mm),
           so the border always reaches the bottom of the page. */
        .page-border {
            position: absolute;
            top: 5mm;
            left: 5mm;
            width: 138mm;
            height: 200mm;
            border: 2px solid #1a1a1a;
        }
        @endunless

        .header {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .header img.logo {
            height: 50px;
        }

        .school-name {
            font-size: 18px;
            font-weight: bold;
        }

        .school-address {
            font-size: 11px;
            color: #444;
        }

        .title {
            width: 150px;
            margin: 8px auto;
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            padding: 6px 12px;
            border: 1px solid #1a1a1a;
            border-radius: 8px;
        }

        table.info {
            width: 100%;
            border-collapse: collapse;
        }

        table.info td {
            padding: 3px 6px;
            vertical-align: top;
        }

        table.info td.label {
            font-weight: bold;
            width: 85px;
        }

        table.fees {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        table.fees th,
        table.fees td {
            border: 1px solid #999;
            padding: 4px 6px;
            font-size: 11px;
        }

        table.fees th {
            background: #f2f2f2;
        }

        table.fees td.amount,
        table.fees th.amount {
            text-align: right;
        }

        table.fees tr.summary td {
            font-weight: bold;
            background: #f2f2f2;
        }

        .words {
            margin-top: 8px;
            font-size: 11px;
            font-style: italic;
        }

        table.signatures {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        table.signatures td {
            width: 33%;
            text-align: center;
            vertical-align: bottom;
            font-size: 11px;
            line-height: 1.4;
        }

        /* The signature images sit on the line (bottom of the first row) and
           the names hang under it (top of the second row), so the extra height
           the taller QR code adds goes above and below them evenly. */
        table.signatures td.sign-cell {
            vertical-align: top;
        }

        table.signatures td.qr-cell {
            vertical-align: middle;
        }

        hr.sign-line {
            width: 75%;
            height: 1px;
            color: #1a1a1a;
            margin-top: 0;
            margin-bottom: 4px;
        }

        .signer-name {
            font-weight: bold;
            padding-bottom: 3px;
        }

        .sign-label {
            padding-bottom: 3px;
        }

        .signer-title {
            font-size: 9px;
            color: #444;
        }

        .powered-by {
            margin-top: 6px;
            text-align: center;
            font-size: 8px;
            color: #777;
        }

        .qr-caption {
            font-size: 9px;
            font-weight: bold;
        }

        .qr-link,
        .qr-code {
            font-size: 8px;
            color: #444;
        }
    </style>
    @includeWhen($forBrowser, 'documents.partials.fee-slip-page-styles')
</head>

<body>
    @if ($forBrowser)
        @include('documents.partials.fee-slip-toolbar')
        <div class="paper"><div class="slip">
        <div class="slip-footer">
    @else
        <div class="page-border"></div>
        <htmlpagefooter name="feeSlipFooter">
    @endif
        <table class="signatures">
            <tr>
                <td>
                    @if ($receiverSignatureSrc)
                        <img src="{{ $receiverSignatureSrc }}" alt="Receiver Signature" width="70px"><br>
                    @endif
                </td>
                {{-- Spanning both rows and centred, so the QR code sits level
                     with the signature lines instead of rising above them. --}}
                <td rowspan="2" class="qr-cell">
                    @if ($showsQrCode)
                        @include('documents.partials.fee-slip-qr')
                    @endif
                </td>
                <td>
                    @if ($headSignatureSrc)
                        <img src="{{ $headSignatureSrc }}" alt="Authorized Signature" width="70px"><br>
                    @endif
                </td>
            </tr>
            <tr>
                {{-- The line is its own <hr>, not a border on a block wrapping the
                     text: mPDF repeats a parent block's border where a nested
                     block starts, drawing a second line through the text. --}}
                <td class="sign-cell">
                    <hr class="sign-line">
                    @if ($firstPayment->receivedBy?->name)
                        <div class="signer-name">{{ $firstPayment->receivedBy->name }}</div>
                    @endif
                    <div class="sign-label">Received By</div>
                </td>
                <td class="sign-cell">
                    <hr class="sign-line">
                    <div class="sign-label">Authorized Signature</div>
                    <div class="signer-title">{{ SchoolSetting::headSignatoryTitle() }}</div>
                </td>
            </tr>
        </table>
        <div class="powered-by">Powered by: {{ config('central.platform_name') }}</div>
    {!! $forBrowser ? '</div>' : '</htmlpagefooter>' !!}

    <div class="header">
        @if ($logoSrc)
            <img class="logo" src="{{ $logoSrc }}" alt="Logo"><br>
        @endif
        <div class="school-name">{{ $schoolName }}</div>
        @if ($schoolEiinLine)
            <div class="school-address">{{ $schoolEiinLine }}</div>
        @endif
        @if ($schoolAddressLine)
            <div class="school-address">{{ $schoolAddressLine }}</div>
        @endif
    </div>

    <div class="title">Payment Slip</div>

    <table class="info">
        @foreach ($studentDetailRows as $detailRow)
            <tr>
                @foreach ($detailRow as $label => $value)
                    <td class="label">{{ $label }}</td>
                    <td{!! $detailRow->count() === 1 ? ' colspan="3"' : '' !!}>{{ $value }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <table class="fees">
        <tbody>
            @if ($totalDue !== null)
                <tr class="summary">
                    <td colspan="{{ $labelSpan }}" class="amount">Total Due</td>
                    <td class="amount">৳ {{ number_format($totalDue, 2) }}</td>
                </tr>
            @endif
            <tr>
                <th style="width: 30px;">SL</th>
                <th>Fee Type</th>
                <th>Period</th>
                <th class="amount">Paid Amount</th>
            </tr>
            @foreach ($payments as $index => $payment)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $payment->invoice?->feeType?->name }}</td>
                    <td style="text-align: center;">
                        {{ $payment->invoice?->month
                            ? Carbon::create()->month($payment->invoice->month)->format('F').' '.$payment->invoice->year
                            : (string) $payment->invoice?->year }}
                    </td>
                    <td class="amount">{{ number_format((float) $payment->amount_paid, 2) }}</td>
                </tr>
            @endforeach
            @if ($hasDiscount)
                <tr class="summary">
                    <td colspan="{{ $labelSpan }}" class="amount">Total Discount</td>
                    <td class="amount">৳ {{ number_format($totalWaiver, 2) }}</td>
                </tr>
            @endif
            <tr class="summary">
                <td colspan="{{ $labelSpan }}" class="amount">Total Paid</td>
                <td class="amount">৳ {{ number_format($totalPaid, 2) }}</td>
            </tr>
            @if ($currentDue !== null)
                <tr class="summary">
                    <td colspan="{{ $labelSpan }}" class="amount">Current Due</td>
                    <td class="amount">৳ {{ number_format($currentDue, 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="words">Paid Amount In Words: {{ $amountToWords($totalPaid) }}</div>

    @if ($forBrowser)
        </div></div>
    @endif
</body>

</html>
