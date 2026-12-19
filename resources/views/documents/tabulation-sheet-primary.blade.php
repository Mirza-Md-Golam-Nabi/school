@php
    use App\Models\SchoolSetting;
    use App\Support\PdfImage;

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::get('school_address', '');
    $schoolEstablishedYear = SchoolSetting::get('school_established_year', '');
    $schoolAddressLine = collect([
        $schoolAddress,
        $schoolEstablishedYear ? "Established: {$schoolEstablishedYear}" : null,
    ])->filter()->implode(' | ');

    $formatMark = fn (?float $mark): string => $mark === null ? '-' : rtrim(rtrim(number_format($mark, 2), '0'), '.');

    $imageSrc = fn (?string $path): ?string => PdfImage::path($path);

    $sealSrc = $imageSrc(SchoolSetting::get('school_seal'));
    $signatureSrc = $imageSrc(SchoolSetting::get('principal_signature'));
    $classTeacherSignatureSrc = $imageSrc($exam->class?->classTeacher?->signature);

    // The fixed-width columns (roll / name / total / gpa / grade / rank, + section /
    // sec-rank, + attendance) - what they leave is shared by the subject columns.
    $reservedColumnsPercent = 6 + ($hasSections ? 8 + 8 : 0) + 8 + 7 + 7 + 7 + 14 + (($attendanceFullMarks ?? null) !== null ? 8 : 0);
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        /* The signatures live in the page footer, pinned to the bottom of
           every page; margin-bottom leaves room for it below the table. */
        @page {
            margin-top: 14mm;
            margin-left: 12mm;
            margin-right: 12mm;
            margin-bottom: 36mm;
            margin-footer: 8mm;
            footer: html_tabulationFooter;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 11px;
            color: #1a1a1a;
        }

        .header {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }

        .school-name {
            font-size: 18px;
            font-weight: bold;
        }

        .school-address {
            font-size: 11px;
            color: #444;
        }

        .exam-info {
            text-align: center;
            margin-bottom: 10px;
        }

        .title {
            margin-top: 8px;
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .subtitle {
            margin-top: 2px;
            font-size: 11px;
            color: #444;
        }

        table.tabulation {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        table.tabulation th,
        table.tabulation td {
            border: 1px solid #999;
            padding: 5px 6px;
            text-align: center;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.tabulation th {
            background: #f2f2f2;
        }

        table.tabulation th.roll-col,
        table.tabulation td.roll-col {
            width: 6%;
        }

        table.tabulation th.section-col,
        table.tabulation td.section-col {
            width: 9%;
        }

        table.tabulation th.total-col,
        table.tabulation td.total-col {
            width: 8%;
        }

        table.tabulation th.gpa-col,
        table.tabulation td.gpa-col {
            width: 7%;
        }

        table.tabulation th.grade-col,
        table.tabulation td.grade-col {
            width: 7%;
        }

        table.tabulation th.rank-col,
        table.tabulation td.rank-col {
            width: 7%;
        }

        table.tabulation th.sec-rank-col,
        table.tabulation td.sec-rank-col {
            width: 8%;
        }

        table.tabulation th.name-col,
        table.tabulation td.name-col {
            width: 14%;
            text-align: left;
        }

        .signatures {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        .signatures td {
            text-align: center;
            font-size: 11px;
            width: 33.33%;
            vertical-align: bottom;
        }

        /* A result rule's other parts (T 12...) under a subject's C / M / P marks. */
        .mark-part {
            font-size: 7px;
            color: #555555;
        }

        .subject-total {
            font-weight: bold;
        }

        .part-legend {
            font-size: 8px;
            color: #555555;
        }
    </style>
</head>

<body>
    <htmlpagefooter name="tabulationFooter">
        <table class="signatures">
            <tr>
                <td>
                    @if ($classTeacherSignatureSrc)
                        <img src="{{ $classTeacherSignatureSrc }}" alt="Class Teacher Signature" width="80px"><br><br>
                    @else
                        <br><br><br>
                    @endif
                    Class Teacher
                </td>
                <td>
                    @if ($sealSrc)
                        <img src="{{ $sealSrc }}" alt="Seal" width="50px"><br><br>
                    @else
                        <br><br>
                    @endif
                    Institute Seal
                </td>
                <td>
                    @if ($signatureSrc)
                        <img src="{{ $signatureSrc }}" alt="Signature" width="80px"><br><br>
                    @else
                        <br><br>
                    @endif
                    {{ SchoolSetting::headSignatoryTitle() }}
                </td>
            </tr>
        </table>
    </htmlpagefooter>

    <div class="header">
        <div class="school-name">{{ $schoolName }}</div>
        @if ($schoolEiinLine)
            <div class="school-address">{{ $schoolEiinLine }}</div>
        @endif
        @if ($schoolAddressLine)
            <div class="school-address">{{ $schoolAddressLine }}</div>
        @endif
    </div>
    <div class="exam-info">
        <div class="title">Tabulation Sheet</div>
        <div class="subtitle">{{ $exam->examType?->name }} - {{ $exam->class?->display_name }} ({{ $exam->session_label }})</div>
        @if (! empty($partLegend))
            <div class="part-legend">{{ $partLegend }}</div>
        @endif
    </div>

    @include('documents.partials.tabulation-table')
</body>

</html>
