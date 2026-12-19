{{--
    The tabulation sheet's marks table, shared by every layout.

    $columns, $rows: from BuildExamTabulationSheetDetail (a group's own, for Class 9-10)
    $reservedColumnsPercent: width the columns other than the subjects' take
    $formatMark, $hasSections, $attendanceFullMarks, $exam: from the sheet

    A subject takes one column per marks part it is examined in - C (CQ), M (MCQ),
    P (Practical). A student is two lines: those marks, then under them the result
    rule's other parts (T 18) and the subject's total.
--}}
@php
    use App\Actions\BuildExamTabulationSheetDetail;
    use App\Enums\MarksheetColumn;
    use App\Support\MarksheetLayout;

    $hasMergedColumns = $columns->contains(fn (array $column): bool => count($column['papers']) === 2);
    $headRows = $hasMergedColumns ? 3 : 2;
    $columnSpan = fn (array $column): int => array_sum(array_map('count', $column['mark_parts'])) + (count($column['papers']) === 2 ? 1 : 0);
    $leafCount = max($columns->sum($columnSpan), 1);
    // A subject of a single column gets a wider one, so its name's words do not break.
    $isSingle = fn (array $column): bool => $columnSpan($column) === 1;
    $singleWeight = 1.45;
    $leafWidth = max(100 - $reservedColumnsPercent, 20) / max($columns->sum(fn (array $column): float => $isSingle($column) ? $singleWeight : $columnSpan($column)), 1);
    // Many narrow columns: smaller type and padding, so a mark stays on one line.
    $density = match (true) {
        $leafCount > 16 => 'font-size: 8px; padding: 2px 1px;',
        $leafCount > 10 => 'font-size: 9px; padding: 3px 2px;',
        default => '',
    };
    $subjectStyle = fn (array $column, int $span): string => 'width: '.round($leafWidth * ($isSingle($column) ? $singleWeight : $span), 2).'%; '.$density;
    // The subjects' names in smaller type still on a crowded sheet, so a long word fits its column.
    $nameStyle = $leafCount > 16 ? 'font-size: 7px; padding: 2px 0;' : '';
    $mergedLabel = MarksheetLayout::label(MarksheetColumn::MergedTotal, $exam->class);
    $showsAttendance = ($attendanceFullMarks ?? null) !== null;
@endphp
<table class="tabulation">
    <thead>
        <tr>
            <th class="roll-col" rowspan="{{ $headRows }}">Roll</th>
            <th class="name-col" rowspan="{{ $headRows }}">Name</th>
            @if ($hasSections)
                <th class="section-col" rowspan="{{ $headRows }}">Section</th>
            @endif
            @foreach ($columns as $column)
                <th class="subject-col" colspan="{{ $columnSpan($column) }}" @if ($hasMergedColumns && count($column['papers']) === 1) rowspan="2" @endif style="{{ $subjectStyle($column, $columnSpan($column)).$nameStyle }}">{{ $column['label'] }}</th>
            @endforeach
            @if ($showsAttendance)
                <th class="total-col" rowspan="{{ $headRows }}">Att. ({{ $formatMark((float) $attendanceFullMarks) }})</th>
            @endif
            <th class="total-col" rowspan="{{ $headRows }}">Total</th>
            <th class="gpa-col" rowspan="{{ $headRows }}">GPA</th>
            <th class="grade-col" rowspan="{{ $headRows }}">Grade</th>
            <th class="rank-col" rowspan="{{ $headRows }}">Rank</th>
            @if ($hasSections)
                <th class="sec-rank-col" rowspan="{{ $headRows }}">Sec. Rank</th>
            @endif
        </tr>
        @if ($hasMergedColumns)
            <tr>
                @foreach ($columns as $column)
                    @if (count($column['papers']) === 2)
                        @foreach ($column['papers'] as $paperId)
                            <th class="subject-col" colspan="{{ count($column['mark_parts'][$paperId]) }}" style="{{ $subjectStyle($column, count($column['mark_parts'][$paperId])) }}">{{ $loop->first ? '1st' : '2nd' }}</th>
                        @endforeach
                        <th class="subject-col" rowspan="2" style="{{ $subjectStyle($column, 1) }}">{{ $mergedLabel }}</th>
                    @endif
                @endforeach
            </tr>
        @endif
        <tr>
            @foreach ($columns as $column)
                @foreach ($column['papers'] as $paperId)
                    @foreach ($column['mark_parts'][$paperId] as $markPart)
                        <th class="subject-col" style="{{ $subjectStyle($column, 1) }}">{{ BuildExamTabulationSheetDetail::MARK_PART_LETTERS[$markPart] }}</th>
                    @endforeach
                @endforeach
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            @php
                // A subject with nothing for the second line is one cell over both: exempted, absent,
                // not taken, or examined in one part whose mark is the subject's total.
                $cell = fn (int|string $key): array => $row['marks'][$key] ?? [];
                $wholeCell = fn (array $mark): ?string => match (true) {
                    $mark['is_exempt'] ?? false => __('Exempted'),
                    $mark['is_absent'] ?? false => BuildExamTabulationSheetDetail::ABSENT_MARK,
                    ($mark['value'] ?? null) === null => '-',
                    default => null,
                };
                $paperCell = function (array $column, int $paperId) use ($cell, $wholeCell, $formatMark): ?string {
                    $mark = $cell($paperId);
                    $parts = $column['mark_parts'][$paperId];
                    $isOwnTotal = count($parts) === 1 && ($mark['parts'] ?? []) === [] && ($mark['mark_parts'][$parts[0]] ?? null) === ($mark['value'] ?? null);

                    return $wholeCell($mark) ?? ($isOwnTotal ? $formatMark($mark['value']) : null);
                };
                // A table row without a cell of its own breaks the PDF's table, so the second line prints only when needed.
                $lines = $columns->contains(fn (array $column): bool => collect($column['papers'])->contains(fn (int $paperId): bool => $paperCell($column, $paperId) === null)) ? 2 : 1;
            @endphp
            <tr>
                <td class="roll-col" rowspan="{{ $lines }}">{{ sprintf('%02d', $row['roll_no']) }}</td>
                <td class="name-col" rowspan="{{ $lines }}">{{ $row['name'] }}</td>
                @if ($hasSections)
                    <td class="section-col" rowspan="{{ $lines }}">{{ $row['section_name'] ?? '-' }}</td>
                @endif
                @foreach ($columns as $column)
                    @foreach ($column['papers'] as $paperId)
                        @if ($paperCell($column, $paperId) !== null)
                            <td class="subject-col" colspan="{{ count($column['mark_parts'][$paperId]) }}" rowspan="{{ $lines }}" style="{{ $subjectStyle($column, count($column['mark_parts'][$paperId])) }}">{{ $paperCell($column, $paperId) }}</td>
                        @else
                            @foreach ($column['mark_parts'][$paperId] as $markPart)
                                @php($partMark = $cell($paperId)['mark_parts'][$markPart] ?? null)
                                <td class="subject-col" style="{{ $subjectStyle($column, 1) }}">{{ is_string($partMark) ? $partMark : $formatMark($partMark) }}</td>
                            @endforeach
                        @endif
                    @endforeach
                    @if (count($column['papers']) === 2)
                        <td class="subject-col subject-total" rowspan="{{ $lines }}" style="{{ $subjectStyle($column, 1) }}">{{ $wholeCell($cell($column['key'])) ?? $formatMark($cell($column['key'])['value']) }}</td>
                    @endif
                @endforeach
                @if ($showsAttendance)
                    <td class="total-col" rowspan="{{ $lines }}">{{ $row['attendance_marks'] === null ? '-' : $formatMark((float) $row['attendance_marks']) }}</td>
                @endif
                <td class="total-col" rowspan="{{ $lines }}">{{ $formatMark($row['total_marks']) }}</td>
                <td class="gpa-col" rowspan="{{ $lines }}">{{ number_format($row['gpa'], 2) }}</td>
                <td class="grade-col" rowspan="{{ $lines }}">{{ $row['grade_label'] ?? '-' }}</td>
                <td class="rank-col" rowspan="{{ $lines }}">{{ $row['class_rank'] ?? '-' }}</td>
                @if ($hasSections)
                    <td class="sec-rank-col" rowspan="{{ $lines }}">{{ $row['section_rank'] ?? '-' }}</td>
                @endif
            </tr>
            @if ($lines === 2)
                <tr>
                    @foreach ($columns as $column)
                        @foreach ($column['papers'] as $paperId)
                            @continue($paperCell($column, $paperId) !== null)
                            <td class="subject-col" colspan="{{ count($column['mark_parts'][$paperId]) }}" style="{{ $subjectStyle($column, count($column['mark_parts'][$paperId])) }}">
                                @foreach ($cell($paperId)['parts'] as $partLine)
                                    <div class="mark-part">{{ $partLine }}</div>
                                @endforeach
                                <div class="subject-total">{{ $formatMark($cell($paperId)['value']) }}</div>
                            </td>
                        @endforeach
                    @endforeach
                </tr>
            @endif
        @endforeach
    </tbody>
</table>
