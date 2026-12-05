@php
    use App\Models\SchoolSetting;
    use App\Support\BengaliNumber;
    use App\Support\DocumentLocale;
    use App\Support\PdfImage;

    /**
     * One row (up to two cards) of the class admit card sheet. Rows are written
     * one after another, so only the first row on a page draws the top cut
     * line; the rows below share the line drawn by the row above them.
     *
     * @var \Illuminate\Support\Collection<int, \App\Models\AdmitCard> $admitCards
     * @var bool $isFirstRowOnPage
     */
    $isFirstRowOnPage ??= true;

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::get('school_address', '');
    $schoolEstablishedYear = SchoolSetting::get('school_established_year', '');
    $schoolAddressLine = collect([
        $schoolAddress,
        $schoolEstablishedYear ? "Established: {$schoolEstablishedYear}" : null,
    ])->filter()->implode(' | ');

    $imageSrc = fn (?string $path): ?string => PdfImage::path($path);

    // School seal/signature are the same for every card on the page, so
    // they're resolved once here instead of once per card.
    $sealSrc = $imageSrc(SchoolSetting::get('school_seal'));
    $signatureSrc = $imageSrc(SchoolSetting::get('principal_signature'));
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 8mm;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 12px;
            color: #1a1a1a;
        }

        table.sheet {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            page-break-inside: avoid;
        }

        table.sheet td.cell {
            width: 50%;
            padding: 2mm;
            vertical-align: top;
            border-left: 1px dashed #aaaaaa;
            border-right: 1px dashed #aaaaaa;
            border-bottom: 1px dashed #aaaaaa;
        }

        table.sheet td.cell.first-row {
            border-top: 1px dashed #aaaaaa;
        }

        table.card {
            width: 100%;
            border-collapse: collapse;
        }

        table.card td.card-inner {
            border: 1.5px solid #1a1a1a;
            padding: 4px 6px 2px 6px;
        }

        table.header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }

        table.header-table td.header-cell {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: 2px;
        }

        table.header-table td.title-cell {
            text-align: center;
            padding-top: 3px;
            padding-bottom: 0;
        }

        .school-name {
            font-size: 14px;
            font-weight: bold;
        }

        .school-address {
            font-size: 9px;
            color: #444;
        }

        table.title {
            border-collapse: collapse;
        }

        table.title td.title-inner {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 2px 12px;
            border: 1px solid #1a1a1a;
            white-space: nowrap;
        }

        table.body {
            width: 100%;
            border-collapse: collapse;
        }

        table.body td.info {
            vertical-align: top;
        }

        table.body td.photo-cell {
            width: 46px;
            vertical-align: top;
            text-align: right;
        }

        .photo {
            border: 1px solid #1a1a1a;
        }

        table.photo-placeholder {
            border-collapse: collapse;
        }

        table.photo-placeholder td {
            border: 1px dashed #777777;
            color: #777777;
            font-size: 8px;
            text-align: center;
            vertical-align: middle;
        }

        table.info-table {
            width: 100%;
            border-collapse: collapse;
        }

        table.info-table td {
            padding: 1px 3px;
            vertical-align: top;
            font-size: 10px;
        }

        table.info-table td.label {
            font-weight: bold;
            width: 55px;
        }

        table.signatures {
            width: 100%;
            margin-top: 2px;
        }

        table.signatures td {
            width: 33%;
            text-align: center;
            vertical-align: bottom;
            font-size: 10px;
        }

        .powered-by {
            text-align: left;
            font-size: 7px;
            color: #777777;
        }
    </style>
</head>

<body>
    <table class="sheet">
        <tr>
            @foreach ($admitCards as $admitCard)
                @php
                    $student = $admitCard->student;
                    $exam = $admitCard->exam;
                    $studentPhotoSrc = $imageSrc($student->photo);

                    // The card's title and student details, in its student_info_language.
                    $info = DocumentLocale::using($admitCard->student_info_language, fn (): array => [
                        'title' => __('Admit Card'),
                        'labels' => collect(['Student ID', 'Name', 'Class', 'Roll No', 'Group', 'Section', 'Exam', 'Period', 'Photo', 'School Seal'])
                            ->mapWithKeys(fn (string $label): array => [$label => __($label)]),
                        'studentId' => BengaliNumber::localize((string) $student->idCardNumber()),
                        'className' => $student->class?->display_name,
                        'rollNo' => BengaliNumber::localize(sprintf('%02d', $student->roll_no)),
                        'groupName' => $student->group?->display_name,
                        'exam' => $exam->examType?->name.' - '.BengaliNumber::localize($exam->session_label),
                        'period' => __(':start to :end', [
                            'start' => BengaliNumber::localize((string) $exam->start_date?->translatedFormat('d M')),
                            'end' => BengaliNumber::localize((string) $exam->end_date?->translatedFormat('d M Y')),
                        ]),
                        'headSignatoryTitle' => SchoolSetting::headSignatoryTitle(),
                    ]);
                    $label = $info['labels'];
                @endphp
                <td class="cell{{ $isFirstRowOnPage ? ' first-row' : '' }}">
                    <table class="card">
                        <tr>
                            <td class="card-inner">
                                <table class="header-table">
                                    <tr>
                                        <td class="header-cell">
                                            <div class="school-name">{{ $schoolName }}</div>
                                            @if ($schoolEiinLine)
                                                <div class="school-address">{{ $schoolEiinLine }}</div>
                                            @endif
                                            @if ($schoolAddressLine)
                                                <div class="school-address">{{ $schoolAddressLine }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="title-cell">
                                            <table class="title">
                                                <tr>
                                                    <td class="title-inner">{{ $info['title'] }}</td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                </table>

                                <table class="body">
                                    <tr>
                                        <td class="info">
                                            <table class="info-table">
                                                <tr>
                                                    <td class="label">{{ $label['Student ID'] }}</td>
                                                    <td colspan="3">{{ $info['studentId'] }}</td>
                                                </tr>
                                                <tr>
                                                    <td class="label">{{ $label['Name'] }}</td>
                                                    <td colspan="3">{{ $student->user?->name }}</td>
                                                </tr>
                                                <tr>
                                                    <td class="label">{{ $label['Class'] }}</td>
                                                    <td>{{ $info['className'] }}</td>
                                                    <td class="label">{{ $label['Roll No'] }}</td>
                                                    <td>{{ $info['rollNo'] }}</td>
                                                </tr>
                                                @if ($student->group || $student->section)
                                                    <tr>
                                                        @if ($student->group)
                                                            <td class="label">{{ $label['Group'] }}</td>
                                                            <td @if (! $student->section) colspan="3" @endif>{{ $info['groupName'] }}</td>
                                                        @endif
                                                        @if ($student->section)
                                                            <td class="label">{{ $label['Section'] }}</td>
                                                            <td @if (! $student->group) colspan="3" @endif>{{ $student->section->name }}</td>
                                                        @endif
                                                    </tr>
                                                @endif
                                                <tr>
                                                    <td class="label">{{ $label['Exam'] }}</td>
                                                    <td colspan="3">{{ $info['exam'] }}</td>
                                                </tr>
                                                <tr>
                                                    <td class="label">{{ $label['Period'] }}</td>
                                                    <td colspan="3">{{ $info['period'] }}</td>
                                                </tr>
                                            </table>
                                        </td>
                                        <td class="photo-cell">
                                            @if ($studentPhotoSrc)
                                                <img class="photo" src="{{ $studentPhotoSrc }}" alt="Photo"
                                                    width="42" height="52" style="width: 42px; height: 52px;">
                                            @else
                                                {{-- A table cell, not a div: mPDF ignores a div's size inside a table. --}}
                                                <table class="photo-placeholder" align="right">
                                                    <tr>
                                                        <td style="width: 42px; height: 52px;">{{ $label['Photo'] }}</td>
                                                    </tr>
                                                </table>
                                            @endif
                                        </td>
                                    </tr>
                                </table>

                                <table class="signatures">
                                    <tr>
                                        <td>
                                            @if ($sealSrc)
                                                <img src="{{ $sealSrc }}" alt="Seal" width="24" height="24"
                                                    style="width: 24px; height: 24px;"><br>
                                            @endif
                                            {{ $label['School Seal'] }}
                                        </td>
                                        <td>
                                            @include('documents.partials.admit-card-qr', ['admitCard' => $admitCard, 'size' => 0.5, 'captionSize' => '6px'])
                                        </td>
                                        <td>
                                            @if ($signatureSrc)
                                                <img src="{{ $signatureSrc }}" alt="Signature" width="50"
                                                    height="20" style="width: 50px; height: 20px;"><br>
                                            @endif
                                            {{ $info['headSignatoryTitle'] }}
                                        </td>
                                    </tr>
                                </table>
                                <div class="powered-by">Powered by: Next Fusion</div>
                            </td>
                        </tr>
                    </table>
                </td>
            @endforeach
            @if ($admitCards->count() === 1)
                <td class="cell{{ $isFirstRowOnPage ? ' first-row' : '' }}"></td>
            @endif
        </tr>
    </table>
</body>

</html>
