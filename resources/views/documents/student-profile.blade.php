<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 12mm 12mm;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 11px;
            color: #1a1a1a;
        }

        @include('documents.partials.school-header-styles')

        .title {
            text-align: center;
            margin: 6px 0 10px;
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
        }

        table.identity {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        table.identity td {
            vertical-align: top;
        }

        .student-name {
            font-size: 16px;
            font-weight: bold;
        }

        .student-name-bn {
            font-size: 13px;
            margin-top: 2px;
        }

        .identity-line {
            margin-top: 3px;
            color: #444;
        }

        .photo {
            width: 90px;
            height: 108px;
            border: 1px solid #999;
        }

        .section-title {
            margin-top: 10px;
            padding: 3px 6px;
            background: #f2f2f2;
            border: 1px solid #999;
            border-bottom: none;
            font-weight: bold;
        }

        table.details {
            width: 100%;
            border-collapse: collapse;
        }

        table.details td {
            border: 1px solid #999;
            padding: 4px 6px;
        }

        table.details td.label {
            width: 20%;
            color: #444;
        }

        table.details td.value {
            width: 30%;
        }
    </style>
</head>

<body>
    @include('documents.partials.school-header')

    <div class="title">Student Profile</div>

    <table class="identity">
        <tr>
            <td>
                <div class="student-name">{{ $student->user?->name }}</div>
                @if ($student->name_bn)
                    <div class="student-name-bn">{{ $student->name_bn }}</div>
                @endif
                <div class="identity-line">Student ID: {{ $student->idCardNumber() }}</div>
                <div class="identity-line">
                    {{ $student->class?->name }}
                    @if ($student->section)
                        - {{ $student->section->name }}
                    @endif
                    | Roll: {{ sprintf('%02d', $student->roll_no) }}
                </div>
            </td>
            <td style="width: 95px; text-align: right;">
                <img class="photo" src="{{ $photoSrc }}" alt="">
            </td>
        </tr>
    </table>

    @foreach ($sections as $heading => $fields)
        <div class="section-title">{{ $heading }}</div>
        <table class="details">
            {{-- Two label/value pairs to a row; an odd last pair leaves its partner cells empty. --}}
            @foreach (array_chunk($fields, 2, true) as $pair)
                <tr>
                    @foreach ($pair as $label => $value)
                        <td class="label">{{ $label }}</td>
                        <td class="value">{{ $value }}</td>
                    @endforeach
                    @if (count($pair) === 1)
                        <td class="label"></td>
                        <td class="value"></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endforeach

    <div class="section-title">Subjects</div>
    <table class="details">
        @foreach ($subjectGroups as $group)
            <tr>
                <td class="label">{{ $group['heading'] }}</td>
                <td>{{ $group['subjects']->implode(', ') ?: '-' }}</td>
            </tr>
        @endforeach
    </table>
</body>

</html>
