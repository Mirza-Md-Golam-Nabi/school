@php
    use App\Enums\MarksheetColumn;
    use App\Enums\MarksheetLogoPosition;
    use App\Enums\MarksheetOrientation;
    use App\Models\GradeScale;
    use App\Models\Marksheet;
    use App\Models\SchoolSetting;
    use App\Support\BengaliNumber;
    use App\Support\ClassTeacherSignatures;
    use App\Support\MarksheetLayout;
    use App\Support\PdfImage;

    $student = $marksheet->student;
    $exam = $marksheet->exam;
    $hasSections ??= $exam->class?->sections()->exists() ?? false;

    $gradeScales = GradeScale::cached();
    $formatMark = fn (float $mark): string => rtrim(rtrim(number_format($mark, 2, '.', ''), '0'), '.');

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::get('school_address', '');
    $schoolEstablishedYear = SchoolSetting::get('school_established_year', '');
    $schoolAddressLine = collect([
        $schoolAddress,
        $schoolEstablishedYear ? "Established: {$schoolEstablishedYear}" : null,
    ])->filter()->implode(' | ');
    $useLogo = (bool) SchoolSetting::get('marksheet_use_logo', '1');
    $useWatermark = (bool) SchoolSetting::get('marksheet_use_watermark', '0');
    $watermarkText = SchoolSetting::get('marksheet_watermark_text', '');
    $footerText = SchoolSetting::get('marksheet_footer_text', '');

    $imageSrc = fn (?string $path): ?string => PdfImage::path($path);

    // The logo sits above the school name or in the left cell (Institute
    // Settings' Logo Position), the verification QR in the right cell; the side
    // cells are equally wide, so the name stays centred either way.
    $verificationUrl = Marksheet::showsQrCode() ? $marksheet->verificationUrl() : null;
    $showsRank = Marksheet::showsRankFor($summary);
    $rankText = fn (mixed $rank): string => $showsRank ? BengaliNumber::localize((string) ($rank ?? '-')) : '';
    // "Result Published: ..." prints above the signatures, bottom left.
    $resultPublishedLabel = $exam->resultPublishedLabel();

    $logoSrc = $useLogo ? $imageSrc(SchoolSetting::get('school_logo')) : null;
    $isLogoOnLeft = MarksheetLayout::logoPosition() === MarksheetLogoPosition::Left;
    // A student without a photo gets a boy's or girl's silhouette instead.
    $studentPhotoSrc = $imageSrc($student->photo) ?? $student->placeholderPhotoPath();
    $sealSrc = $imageSrc(SchoolSetting::get('school_seal'));
    $signatureSrc = $imageSrc(SchoolSetting::get('principal_signature'));
    $classTeacherSignatureSrc = ClassTeacherSignatures::forMarksheet($marksheet);

    // Class / Roll No and Group / Section print two to a row, like the printed marksheet.
    $pairedInfoFields = collect([
        ['label' => __('Class'), 'value' => $student->class?->display_name],
        ['label' => __('Roll No'), 'value' => BengaliNumber::localize(sprintf('%02d', $student->roll_no))],
        $student->group ? ['label' => __('Group'), 'value' => $student->group->display_name] : null,
        $student->section ? ['label' => __('Section'), 'value' => $student->section->name] : null,
    ])->filter()->values();

    // Column names, hidden columns and the page orientation: the class's own
    // marksheet settings, else Institute Settings'.
    $layoutColumns = MarksheetLayout::columns($exam->class);
    $columnLabel = fn (MarksheetColumn $column): string => $layoutColumns[$column->value]['label'];
    $shows = fn (MarksheetColumn $column): bool => $layoutColumns[$column->value]['visible'];
    $showsOutOf = fn (MarksheetColumn $column): bool => $layoutColumns[$column->value]['out_of'];
    $showsFractions = fn (MarksheetColumn $column): bool => $layoutColumns[$column->value]['fractions'];
    $orientation ??= MarksheetLayout::orientation($exam->class)->value;
    $isLandscape = $orientation === MarksheetOrientation::Landscape->value;

    // A merged subject (e.g. Bangla 1st + 2nd paper) prints one line per paper.
    $markLines = $rows->flatMap(fn (array $row): array => $row['papers'] ?? [$row]);

    // A result made by a result rule: this exam's own marks, their total and
    // what it converted to under the exam's name, then each other part
    // (1st Semester, Tutorial…) - what was scored and what it converted to.
    $allComponents = $markLines->flatMap(fn (array $line): array => $line['components']);
    $isRuleResult = $allComponents->isNotEmpty();
    $hasOwnPart = $allComponents->contains('is_own', true);
    $ownGroupName = $allComponents->firstWhere('is_own', true)['name'] ?? $exam->examType?->name;
    $otherPartNames = $allComponents->where('is_own', false)->pluck('name')->unique()->values();

    // The practical column only when some subject has practical marks.
    $hasPractical = $markLines->contains(fn (array $line): bool => $line['practical_marks'] !== null);
    $hasMergedSubjects = $rows->contains(fn (array $row): bool => $row['papers'] !== null);
    $subjectColspan = $hasMergedSubjects ? 2 : 1;

    $visible = fn (array $columns): array => array_values(array_filter($columns, $shows));
    $ownColumns = $visible(array_filter([
        MarksheetColumn::Written,
        MarksheetColumn::Mcq,
        $hasPractical ? MarksheetColumn::Practical : null,
        $hasOwnPart ? MarksheetColumn::ExamTotal : null,
        $hasOwnPart ? MarksheetColumn::Converted : null,
    ]));
    $partColumns = $visible([MarksheetColumn::PartObtained, MarksheetColumn::PartConverted]);
    $showsFullMarks = $shows(MarksheetColumn::FullMarks);
    $showsMarks = $shows(MarksheetColumn::Marks);
    $showsMergedTotal = $hasMergedSubjects && $shows(MarksheetColumn::MergedTotal);
    $closingColumns = $visible([MarksheetColumn::Best, MarksheetColumn::Grade, MarksheetColumn::GradePoint]);

    // Fixed widths keep the "1st / 2nd" paper column narrow so the marks columns get the room.
    $markColumnCount = max(1, ($showsFullMarks ? 1 : 0) + count($ownColumns) + $otherPartNames->count() * count($partColumns)
        + ($showsMarks ? 1 : 0) + ($showsMergedTotal ? 1 : 0) + count($closingColumns));
    // A subject the student is exempted from prints "Exempted" across every marks column.
    $exemptColspan = $markColumnCount;
    $paperColumnWidth = $hasMergedSubjects ? 6 : 0;
    // Many columns (a result rule's parts): the marks columns take more of the
    // width, the type gets smaller and a cell never breaks a "60/75" in two.
    $isDense = $markColumnCount > 10;
    $markColumnWidth = round(min(8, ($isLandscape ? 82 : ($isDense ? 76 : 66)) / $markColumnCount), 2);
    $tableFontSize = match (true) {
        $markColumnCount > 16 => 8,
        $markColumnCount > 12 => $isLandscape ? 9 : 8,
        $isDense => 10,
        default => 11,
    };
    $tableCellPadding = match (true) {
        $isLandscape => '2px 3px',
        $isDense => '4px 2px',
        default => '5px 6px',
    };

    $mark = fn (float|int|string $value): string => BengaliNumber::localize($formatMark((float) $value));
    // Just the marks ("60"), or out of their total ("60/75") when the column is set to show it.
    $outOf = fn (float $marks, ?float $total, MarksheetColumn $column): string => $total === null || ! $showsOutOf($column) ? $mark($marks) : $mark($marks).'/'.$mark($total);
    $convertedCell = fn (?array $component, MarksheetColumn $column): string => match (true) {
        $component === null => '-',
        $component['is_absent'] => __('Absent'),
        // Not converted at the percentage the column stands for: the subject's
        // Marks say what it came to.
        ! $component['at_rule_rate'] => '-',
        // Rounded for printing only: the result is made from the exact marks.
        default => $outOf($showsFractions($column) ? $component['marks'] : round($component['marks']), $component['out_of'], $column),
    };
    $rawCell = fn (?array $component, MarksheetColumn $column): string => match (true) {
        $component === null => '-',
        $component['is_absent'] => __('Absent'),
        $component['raw_percent'] !== null => $mark($component['raw_percent']).'%',
        $component['raw_marks'] !== null => $outOf($component['raw_marks'], $component['raw_total'], $column),
        default => '-',
    };
    // Grouped only when some grouped column is left after hiding.
    $isRuleResult = $isRuleResult && count($ownColumns) + $otherPartNames->count() * count($partColumns) > 0;
    $headerRowspan = $isRuleResult ? 2 : 1;
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        /* The signatures live in the page footer, pinned to the bottom of the
           page; margin-bottom leaves room for it inside the page border. */
        @page {
            margin-top: {{ $isLandscape ? 10 : 12 }}mm;
            margin-left: 12mm;
            margin-right: 12mm;
            margin-bottom: {{ ($isLandscape ? 30 : 45) + ($resultPublishedLabel ? 5 : 0) }}mm;
            margin-footer: {{ $isLandscape ? 7 : 11 }}mm;
            footer: html_marksheetFooter;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 12px;
            color: #1a1a1a;
        }

        /* Absolute blocks are placed against the whole A4 page (210 x 297mm,
           297 x 210mm in landscape), so the border always reaches the bottom of the page. */
        .page-border {
            position: absolute;
            top: 7mm;
            left: 7mm;
            width: {{ $isLandscape ? 283 : 196 }}mm;
            height: {{ $isLandscape ? 196 : 283 }}mm;
            border: 2px solid #1a1a1a;
        }

        .header {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: {{ $isLandscape ? 4 : 8 }}px;
            margin-bottom: {{ $isLandscape ? 6 : 12 }}px;
        }

        .header img.logo {
            height: 60px;
        }

        .header img.logo-left {
            height: auto;
            max-height: 70px;
            max-width: 32mm;
        }

        table.header-layout {
            width: 100%;
            border-collapse: collapse;
        }

        table.header-layout td {
            vertical-align: middle;
            text-align: center;
            padding: 0;
        }

        table.header-layout td.header-side {
            width: 34mm;
        }

        .qr-caption {
            font-size: 8px;
            color: #444;
        }

        .qr-link,
        .qr-code {
            font-size: 7px;
            color: #555;
        }

        .qr-code {
            font-weight: bold;
        }

        .school-name {
            font-size: 18px;
            font-weight: bold;
        }

        .school-address {
            font-size: 11px;
            color: #444;
        }

        .top-section {
            margin-bottom: 10px;
        }

        /* Widths in mm of the 186mm (portrait) / 273mm (landscape) text width: the grade
           scale on the right, the student column (photo, title, details) the rest of it,
           and in it the photo's own column. */
        @php
            [$contentWidth, $gradeColumnWidth, $photoColumnWidth] = $isLandscape ? [273, 55, 26] : [186, 50, 30];
            $studentColumnWidth = $contentWidth - $gradeColumnWidth - 2;
            $titleWidth = Marksheet::titleWidth($isLandscape ? MarksheetOrientation::Landscape : MarksheetOrientation::Portrait);
            // From the photo column to the box's left edge, so the box sits at the page centre.
            $titleMarginLeft = round($contentWidth / 2 - $titleWidth / 2 - $photoColumnWidth, 1);
        @endphp
        .grade-col {
            float: right;
            width: {{ $gradeColumnWidth }}mm;
        }

        .student-col {
            float: left;
            width: {{ $studentColumnWidth }}mm;
        }

        .photo-col {
            float: left;
            width: {{ $photoColumnWidth }}mm;
        }

        .title-col {
            float: left;
            width: {{ $titleWidth }}mm;
            margin-left: {{ $titleMarginLeft }}mm;
        }

        .top-section-end {
            clear: both;
        }

        .title {
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            padding: 6px 8px;
            border: 1px solid #1a1a1a;
            border-radius: 8px;
        }

        table.info {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        table.info td {
            padding: {{ $isLandscape ? '2px 6px 2px 0' : '4px 6px 4px 0' }};
            vertical-align: top;
        }

        table.info td.label {
            font-weight: bold;
            width: 30mm;
        }

        .photo {
            border: 1px solid #1a1a1a;
            padding: 2px;
        }

        table.grade-scale {
            width: 100%;
            border-collapse: collapse;
        }

        table.grade-scale th,
        table.grade-scale td {
            border: 1px solid #999;
            padding: 1px 3px;
            font-size: 8px;
            text-align: center;
        }

        table.grade-scale th {
            background: #f2f2f2;
        }

        table.subjects {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        table.subjects th,
        table.subjects td {
            border: 1px solid #999;
            padding: {{ $tableCellPadding }};
            font-size: {{ $tableFontSize }}px;
            @if ($isDense)
                white-space: nowrap;
            @endif
        }

        table.subjects td.subject-name {
            white-space: normal;
        }

        @if ($isDense)
            table.subjects th {
                font-size: {{ $tableFontSize - 1 }}px;
            }
        @endif

        table.subjects th {
            background: #f2f2f2;
        }

        .summary-heading {
            margin-top: {{ $isLandscape ? 8 : 14 }}px;
            font-size: 13px;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
        }

        table.summary {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        table.summary td {
            border: 1px solid #999;
            padding: {{ $isLandscape ? '3px 8px' : '6px 8px' }};
            font-size: 11px;
        }

        table.summary td.summary-label {
            font-weight: bold;
            background: #f2f2f2;
            width: 25%;
        }

        .result-published {
            margin-bottom: 4px;
            text-align: left;
            font-size: 10px;
        }

        .signatures {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        .signatures td {
            text-align: center;
            font-size: 11px;
            width: 25%;
            vertical-align: bottom;
        }

        .signatures img {
            width: 40px;
        }

        .footer {
            margin-top: 16px;
            text-align: center;
            font-size: 10px;
            color: #555;
        }

        .powered-by {
            margin-top: 6px;
            text-align: center;
            font-size: 8px;
            color: #777;
        }

        .watermark {
            position: fixed;
            top: 40%;
            left: 15%;
            font-size: 48px;
            color: #e0e0e0;
            transform: rotate(-30deg);
            z-index: -1;
        }
    </style>
</head>

<body>
    @if ($useWatermark && $watermarkText)
        <div class="watermark">{{ $watermarkText }}</div>
    @endif

    <div class="page-border"></div>

    <htmlpagefooter name="marksheetFooter">
        @if ($resultPublishedLabel)
            <div class="result-published">{{ $resultPublishedLabel }}</div>
        @endif
        <table class="signatures">
            <tr>
                <td>
                    @if ($classTeacherSignatureSrc)
                        <img src="{{ $classTeacherSignatureSrc }}" alt="Class Teacher Signature" width="80px"><br><br>
                    @else
                        <br><br><br>
                    @endif
                    {{ __('Class Teacher') }}
                </td>
                <td>
                    <br><br><br>
                    {{ __('Guardian') }}
                </td>
                <td>
                    @if ($sealSrc)
                        <img src="{{ $sealSrc }}" alt="Seal" width="50px"><br><br>
                    @else
                        <br><br>
                    @endif
                    {{ __('Institute Seal') }}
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
        <div class="powered-by">Powered by: {{ config('central.platform_name') }}</div>
    </htmlpagefooter>
    {{-- In a PDF of several of these, a page would otherwise keep the signatures of the one before it. --}}
    <sethtmlpagefooter name="marksheetFooter" value="on" show-this-page="1" />

    <div class="sheet">
        <div class="header">
            <table class="header-layout">
                <tr>
                    <td class="header-side">
                        @if ($logoSrc && $isLogoOnLeft)
                            <img class="logo logo-left" src="{{ $logoSrc }}" alt="Logo">
                        @endif
                    </td>
                    <td>
                        @if ($logoSrc && ! $isLogoOnLeft)
                            <img class="logo" src="{{ $logoSrc }}" alt="Logo">
                        @endif
                        <div class="school-name">{{ $schoolName }}</div>
                        @if ($schoolEiinLine)
                            <div class="school-address">{{ $schoolEiinLine }}</div>
                        @endif
                        @if ($schoolAddressLine)
                            <div class="school-address">{{ $schoolAddressLine }}</div>
                        @endif
                    </td>
                    <td class="header-side">
                        @if ($verificationUrl)
                            @include('documents.partials.marksheet-qr', ['verificationUrl' => $verificationUrl, 'marksheet' => $marksheet])
                        @endif
                    </td>
                </tr>
            </table>
        </div>

        {{--
            The grade scale floats to the right, from the top. The student column takes the rest:
            the photo and, beside it, the title at the page centre, then the details under both.
            The top is as tall as the taller side, not the title and the grade scale stacked.
            Floated divs, not table cells, because mPDF only draws the title's rounded corners
            on a block.
        --}}
        <div class="top-section">
            @if ($gradeScales->isNotEmpty())
                <div class="grade-col">
                    <table class="grade-scale">
                        <thead>
                            <tr>
                                <th>{{ __('Letter Grade') }}</th>
                                <th>{{ __('Marks Interval') }}</th>
                                <th>{{ __('Grade Point') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($gradeScales as $scale)
                                <tr>
                                    <td>{{ $scale->letter_grade }}</td>
                                    <td>{{ BengaliNumber::localize($formatMark($scale->min_mark) . ' - ' . $formatMark($scale->max_mark)) }}</td>
                                    <td>{{ BengaliNumber::localize(number_format($scale->grade_point, 2)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="student-col">
                <div class="photo-col">
                    @php [$photoWidth, $photoHeight] = $isLandscape ? [80, 95] : [96, 114]; @endphp
                    <img class="photo" src="{{ $studentPhotoSrc }}" alt="Photo" width="{{ $photoWidth }}" height="{{ $photoHeight }}" style="width: {{ $photoWidth }}px; height: {{ $photoHeight }}px;">
                </div>
                <div class="title-col">
                    <div class="title">{{ __('Marksheet') }}<br>{{ $exam->examType?->name }} {{ BengaliNumber::localize($exam->session_label) }}</div>
                </div>
                <div class="top-section-end"></div>
                <table class="info">
                    <tr>
                        <td class="label">{{ __('Student ID') }}</td>
                        <td colspan="3">{{ BengaliNumber::localize($student->idCardNumber()) }}</td>
                    </tr>
                    <tr>
                        <td class="label">{{ __('Student Name') }}</td>
                        <td colspan="3">{{ $student->user?->name }}</td>
                    </tr>
                    @foreach ($pairedInfoFields->chunk(2) as $fieldPair)
                        <tr>
                            @foreach ($fieldPair as $field)
                                <td class="label">{{ $field['label'] }}</td>
                                <td @if ($fieldPair->count() === 1) colspan="3" @endif>{{ $field['value'] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr>
                        <td class="label">{{ __('Session') }}</td>
                        <td colspan="3">{{ BengaliNumber::localize($student->session_label) }}</td>
                    </tr>
                </table>
            </div>
            <div class="top-section-end"></div>
        </div>

        <table class="subjects">
            {{--
                A result-rule result gets a two-row header: the exam's name over its own
                columns (CQ / MCQ / Practical / Exam Total / Converted) and each other
                part's name (1st Semester, Tutorial…) over Obtained / Converted. Every
                other column spans both rows.
            --}}
            <thead>
                <tr>
                    <th style="text-align: left;" colspan="{{ $subjectColspan }}" rowspan="{{ $headerRowspan }}">{{ __('Subject') }}</th>
                    @if ($showsFullMarks)
                        <th style="width: {{ $markColumnWidth }}%;" rowspan="{{ $headerRowspan }}">{{ $columnLabel(MarksheetColumn::FullMarks) }}</th>
                    @endif
                    @if ($isRuleResult)
                        @if (count($ownColumns) > 0)
                            <th colspan="{{ count($ownColumns) }}">{{ $ownGroupName }}</th>
                        @endif
                        @if (count($partColumns) > 0)
                            @foreach ($otherPartNames as $partName)
                                <th colspan="{{ count($partColumns) }}">{{ $partName }}</th>
                            @endforeach
                        @endif
                    @else
                        @foreach ($ownColumns as $column)
                            <th style="width: {{ $markColumnWidth }}%;">{{ $columnLabel($column) }}</th>
                        @endforeach
                    @endif
                    @if ($showsMarks)
                        <th style="width: {{ $markColumnWidth }}%;" rowspan="{{ $headerRowspan }}">{{ $columnLabel(MarksheetColumn::Marks) }}</th>
                    @endif
                    @if ($showsMergedTotal)
                        <th style="width: {{ $markColumnWidth }}%;" rowspan="{{ $headerRowspan }}">{{ $columnLabel(MarksheetColumn::MergedTotal) }}</th>
                    @endif
                    @foreach ($closingColumns as $column)
                        <th style="width: {{ $markColumnWidth }}%;" rowspan="{{ $headerRowspan }}">{{ $columnLabel($column) }}</th>
                    @endforeach
                </tr>
                @if ($isRuleResult)
                    <tr>
                        @foreach ($ownColumns as $column)
                            <th style="width: {{ $markColumnWidth }}%;">{{ $columnLabel($column) }}</th>
                        @endforeach
                        @foreach ($otherPartNames as $partName)
                            @foreach ($partColumns as $column)
                                <th style="width: {{ $markColumnWidth }}%;">{{ $columnLabel($column) }}</th>
                            @endforeach
                        @endforeach
                    </tr>
                @endif
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @if ($row['is_exempt'] ?? false)
                        {{-- Exempted by academic rule: one cell across every marks column. --}}
                        <tr>
                            <td class="subject-name" colspan="{{ $subjectColspan }}">{{ $row['subject_name'] }}</td>
                            <td style="text-align: center;" colspan="{{ $exemptColspan }}">{{ __('Exempted') }}</td>
                        </tr>
                        @continue
                    @endif
                    @php
                        $isMerged = $row['papers'] !== null;
                        $lines = $row['papers'] ?? [$row];
                        $lineCount = count($lines);
                    @endphp
                    @foreach ($lines as $lineIndex => $line)
                        <tr>
                            @if ($lineIndex === 0)
                                <td class="subject-name" rowspan="{{ $lineCount }}" colspan="{{ $isMerged ? 1 : $subjectColspan }}">{{ $row['subject_name'] }}</td>
                            @endif
                            @if ($isMerged)
                                <td style="text-align: center; width: {{ $paperColumnWidth }}%;">{{ $line['paper_label'] }}</td>
                            @endif
                            @php
                                // Absent in only the theory or the practical exam: that part shows Absent.
                                $isPartlyAbsent = ! $line['is_absent'] && (($line['is_theory_absent'] ?? false) || ($line['is_practical_absent'] ?? false));
                                $components = collect($line['components']);
                                $ownComponent = $components->firstWhere('is_own', true);
                                $lineMarks = match (true) {
                                    $line['is_absent'] => __('Absent'),
                                    $line['total_marks'] === null => '-',
                                    default => $mark($line['total_marks']),
                                };
                                // An unmerged subject's marks are its total, so the Marks and Total cells are one.
                                $lineMarksColspan = ! $isMerged ? ($showsMarks ? 1 : 0) + ($showsMergedTotal ? 1 : 0) : ($showsMarks ? 1 : 0);
                            @endphp
                            @if ($showsFullMarks)
                                <td style="text-align: center;">{{ ($line['full_marks'] ?? null) === null ? '-' : $mark($line['full_marks']) }}</td>
                            @endif
                            @foreach ($ownColumns as $column)
                                <td style="text-align: center;">{{ match ($column) {
                                    MarksheetColumn::Written => $isPartlyAbsent && $line['is_theory_absent'] ? __('Absent') : BengaliNumber::localize((string) ($line['written_marks'] ?? '-')),
                                    MarksheetColumn::Mcq => $isPartlyAbsent && $line['is_theory_absent'] ? __('Absent') : BengaliNumber::localize((string) ($line['mcq_marks'] ?? '-')),
                                    MarksheetColumn::Practical => $isPartlyAbsent && $line['is_practical_absent'] ? __('Absent') : BengaliNumber::localize((string) ($line['practical_marks'] ?? '-')),
                                    MarksheetColumn::ExamTotal => $rawCell($ownComponent, $column),
                                    default => $convertedCell($ownComponent, $column),
                                } }}</td>
                            @endforeach
                            @foreach ($otherPartNames as $partName)
                                @php $component = $components->first(fn (array $component): bool => ! $component['is_own'] && $component['name'] === $partName); @endphp
                                @foreach ($partColumns as $column)
                                    <td style="text-align: center;">{{ $column === MarksheetColumn::PartObtained ? $rawCell($component, $column) : $convertedCell($component, $column) }}</td>
                                @endforeach
                            @endforeach
                            @if ($lineMarksColspan > 0)
                                <td style="text-align: center;" colspan="{{ $lineMarksColspan }}">{{ $lineMarks }}</td>
                            @endif
                            @if ($lineIndex === 0)
                                @if ($isMerged && $showsMergedTotal)
                                    <td style="text-align: center; font-weight: bold;" rowspan="{{ $lineCount }}">
                                        {{ $row['is_absent'] ? __('Absent') : $mark($row['total_marks']) }}
                                    </td>
                                @endif
                                @foreach ($closingColumns as $column)
                                    @if ($column === MarksheetColumn::Best)
                                        <td style="text-align: center;" rowspan="{{ $lineCount }}">{{ $row['best_marks'] === null ? '-' : $mark($row['best_marks']) }}</td>
                                    @elseif ($column === MarksheetColumn::Grade)
                                        <td style="text-align: center; font-weight: bold;" rowspan="{{ $lineCount }}">{{ $row['grade_label'] ?? '-' }}</td>
                                    @else
                                        <td style="text-align: center;" rowspan="{{ $lineCount }}">{{ BengaliNumber::localize($row['grade_point'] === null ? '-' : number_format((float) $row['grade_point'], 2)) }}</td>
                                    @endif
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <div class="summary-heading">{{ __('Academic Transcript') }}</div>
        @if ($isLandscape)
            {{-- Landscape: four label / value pairs to a row, so the page keeps room for the wide marks table. --}}
            @php
                $summaryPairs = collect([
                    [__('Obtained Marks'), __(':obtained out of :full', ['obtained' => $mark($summary['obtained_marks']), 'full' => $mark($summary['obtained_full_marks'])])],
                    ($summary['attendance_full_marks'] ?? null) !== null ? [__('Attendance Marks'), __(':obtained out of :full', ['obtained' => $mark($summary['attendance_marks']), 'full' => $mark($summary['attendance_full_marks'])])] : null,
                    [__('GPA'), BengaliNumber::localize((string) $summary['gpa']).' ('.$summary['overall_grade_label'].')'],
                    [__('Class Rank'), $rankText($summary['class_rank'] ?? null)],
                    [__('Total GP'), BengaliNumber::localize((string) ($summary['total_grade_point'] ?? '-'))],
                    $hasSections ? [__('Section Rank'), $rankText($summary['section_rank'] ?? null)] : null,
                    [__('Highest Marks'), $summary['top_rank_obtained_marks'] === null ? '-' : $mark($summary['top_rank_obtained_marks'])],
                    [__('Highest GPA'), $summary['top_rank_gpa'] ? BengaliNumber::localize((string) $summary['top_rank_gpa']).' ('.$summary['top_rank_grade_label'].')' : '-'],
                    [__('Working Days'), BengaliNumber::localize((string) $summary['working_days'])],
                    [__('Present'), BengaliNumber::localize((string) $summary['present_days'])],
                ])->filter()->values();
            @endphp
            <table class="summary">
                @foreach ($summaryPairs->chunk(4) as $pairs)
                    <tr>
                        @foreach ($pairs as [$summaryLabel, $summaryValue])
                            <td class="summary-label" style="width: 13%;">{{ $summaryLabel }}</td>
                            <td @if ($loop->last && $pairs->count() < 4) colspan="{{ 1 + (4 - $pairs->count()) * 2 }}" @endif>{{ $summaryValue }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        @else
        <table class="summary">
            <tr>
                <td class="summary-label">{{ __('Obtained Marks') }}</td>
                <td>{{ __(':obtained out of :full', [
                    'obtained' => BengaliNumber::localize($formatMark((float) $summary['obtained_marks'])),
                    'full' => BengaliNumber::localize($formatMark((float) $summary['obtained_full_marks'])),
                ]) }}</td>
                <td class="summary-label">{{ __('GPA') }}</td>
                <td>{{ BengaliNumber::localize((string) $summary['gpa']) }} ({{ $summary['overall_grade_label'] }})</td>
            </tr>
            <tr>
                <td class="summary-label">{{ __('Class Rank') }}</td>
                <td>{{ $rankText($summary['class_rank'] ?? null) }}</td>
                <td class="summary-label">{{ __('Total GP') }}</td>
                <td>{{ BengaliNumber::localize((string) ($summary['total_grade_point'] ?? '-')) }}</td>
            </tr>
            @if ($hasSections)
                <tr>
                    <td class="summary-label">{{ __('Section Rank') }}</td>
                    <td colspan="3">{{ $rankText($summary['section_rank'] ?? null) }}</td>
                </tr>
            @endif
            <tr>
                <td class="summary-label">{{ __('Highest Marks') }}</td>
                <td>{{ $summary['top_rank_obtained_marks'] === null ? '-' : BengaliNumber::localize($formatMark((float) $summary['top_rank_obtained_marks'])) }}</td>
                <td class="summary-label">{{ __('Highest GPA') }}</td>
                <td>
                    @if ($summary['top_rank_gpa'])
                        {{ BengaliNumber::localize((string) $summary['top_rank_gpa']) }} ({{ $summary['top_rank_grade_label'] }})
                    @else
                        -
                    @endif
                </td>
            </tr>
            @if (($summary['attendance_full_marks'] ?? null) !== null)
                <tr>
                    <td class="summary-label">{{ __('Attendance Marks') }}</td>
                    <td colspan="3">{{ __(':obtained out of :full', [
                        'obtained' => BengaliNumber::localize($formatMark((float) $summary['attendance_marks'])),
                        'full' => BengaliNumber::localize($formatMark((float) $summary['attendance_full_marks'])),
                    ]) }}</td>
                </tr>
            @endif
            <tr>
                <td class="summary-label">{{ __('Working Days') }}</td>
                <td>{{ BengaliNumber::localize((string) $summary['working_days']) }}</td>
                <td class="summary-label">{{ __('Present') }}</td>
                <td>{{ BengaliNumber::localize((string) $summary['present_days']) }}</td>
            </tr>
        </table>
        @endif

        @if ($footerText)
            <div class="footer">{{ $footerText }}</div>
        @endif
    </div>
</body>

</html>
