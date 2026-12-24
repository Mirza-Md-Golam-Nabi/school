@php
    use App\Models\SchoolSetting;
    use App\Support\BengaliNumber;

    // Rendered inside DocumentLocale::using(): labels, names and digits follow the chosen language.
    $schoolName = SchoolSetting::schoolName();
    $schoolEiinLine = BengaliNumber::localize(SchoolSetting::eiinLine());
    $schoolAddress = SchoolSetting::schoolAddress();

    $title = match ($type) {
        'teacher' => __('Teacher-wise Routine'),
        'master' => __('Master Routine'),
        default => __('Class Routine'),
    };
    $rowHeading = $type === 'master' ? __('Class') : __('Day');
    $sessionLine = __('Session').': '.BengaliNumber::localize((string) $routineSet->session_year);
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 8mm 10mm;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 11px;
            color: #1a1a1a;
        }

        .header {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }

        .school-name {
            font-size: 17px;
            font-weight: bold;
        }

        .school-address {
            font-size: 10px;
            color: #444;
        }

        .title {
            text-align: center;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 2px;
        }

        .subtitle {
            text-align: center;
            font-size: 11px;
            margin-bottom: 6px;
        }

        table.routine {
            width: 100%;
            border-collapse: collapse;
        }

        table.routine th,
        table.routine td {
            border: 0.8px solid #333;
            padding: 3px;
            text-align: center;
            vertical-align: middle;
        }

        table.routine th {
            background-color: #eeeeee;
        }

        table.routine td.row-head {
            font-weight: bold;
            background-color: #f6f6f6;
            white-space: nowrap;
        }

        table.routine td.break {
            background-color: #f0f0f0;
            color: #555;
        }

        .time {
            font-size: 9px;
            font-weight: normal;
        }

        .subject {
            font-weight: bold;
        }

        .teacher,
        .group {
            font-size: 9px;
            color: #333;
        }

        .page-break {
            page-break-after: always;
        }
    </style>
</head>

<body>
    @forelse ($pages as $page)
        <div @if (! $loop->last) class="page-break" @endif>
            <div class="header">
                <div class="school-name">{{ $schoolName }}</div>
                @if ($schoolEiinLine)
                    <div class="school-address">{{ $schoolEiinLine }}</div>
                @endif
                @if ($schoolAddress)
                    <div class="school-address">{{ $schoolAddress }}</div>
                @endif
            </div>

            <div class="title">{{ $title }} - {{ $page['heading'] }}</div>
            <div class="subtitle">{{ $routineSet->name }} | {{ $sessionLine }}</div>

            <table class="routine">
                <thead>
                    <tr>
                        <th>{{ $rowHeading }}</th>
                        @foreach ($periods as $period)
                            <th>
                                {{ $period->name }}<br>
                                <span class="time">{{ BengaliNumber::localize($period->timeRange(true)) }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page['rows'] as $rowKey => $rowLabel)
                        <tr>
                            <td class="row-head">{{ $rowLabel }}</td>
                            @foreach ($periods as $period)
                                @if ($period->is_break)
                                    <td class="break">{{ $period->name }}</td>
                                    @continue
                                @endif

                                <td>
                                    @foreach ($page['cells']->get($rowKey.'|'.$period->id, collect()) as $entry)
                                        @if (! $loop->first)
                                            <br>
                                        @endif
                                        @if ($type === 'teacher')
                                            <span class="subject">{{ $entry->classSectionLabel() }}</span>
                                            @if ($entry->group)
                                                <span class="group">({{ $entry->group->display_name }})</span>
                                            @endif
                                            <br><span class="teacher">{{ $entry->subject?->display_name }}</span>
                                        @else
                                            @if ($entry->group)
                                                <span class="group">{{ $entry->group->display_name }}:</span>
                                            @endif
                                            <span class="subject">{{ $entry->subject?->display_name }}</span>
                                            @if ($entry->teacher)
                                                <br><span class="teacher">{{ $entry->teacher->user?->name }}</span>
                                            @endif
                                        @endif
                                        @if (filled($entry->effectiveRoom()))
                                            <br><span class="group">{{ __('Room') }}: {{ $entry->effectiveRoom() }}</span>
                                        @endif
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <div class="title">{{ $title }}</div>
        <div class="subtitle">{{ __('No periods have been filled in yet.') }}</div>
    @endforelse
</body>

</html>
