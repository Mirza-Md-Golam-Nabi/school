<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 12mm 10mm;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 11px;
            color: #1a1a1a;
        }

        @include('documents.partials.school-header-styles')

        .list-info {
            text-align: center;
            margin-bottom: 8px;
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

        table.list {
            width: 100%;
            border-collapse: collapse;
        }

        table.list th,
        table.list td {
            border: 1px solid #999;
            padding: 4px 6px;
            vertical-align: top;
        }

        table.list th {
            background: #f2f2f2;
            font-weight: bold;
            text-align: left;
        }

        table.list th.roll,
        table.list td.roll {
            width: 40px;
            text-align: center;
        }

        .empty {
            text-align: center;
            color: #666;
            padding: 12px;
        }
    </style>
</head>

<body>
    @include('documents.partials.school-header')
    <div class="list-info">
        <div class="title">Subject Exemption List</div>
        <div class="subtitle">{{ $class->display_name }} - Session: {{ $sessionLabel }}</div>
        <div class="subtitle">Students: {{ $students->count() }}</div>
    </div>

    <table class="list">
        <thead>
            <tr>
                <th class="roll">Roll</th>
                <th>Student</th>
                <th>Section</th>
                <th>Group</th>
                <th>Subjects</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($students as $student)
                <tr>
                    <td class="roll">{{ $student['roll'] }}</td>
                    <td>{{ $student['name'] }}</td>
                    <td>{{ $student['section'] }}</td>
                    <td>{{ $student['group'] }}</td>
                    <td>{{ implode(', ', $student['subjects']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="empty">No subject exemptions</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>

</html>
