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
        }

        table.list th {
            background: #f2f2f2;
            font-weight: bold;
            text-align: left;
        }
    </style>
</head>

<body>
    @foreach ($groups as $group)
        @unless ($loop->first)
            <pagebreak />
        @endunless

        @include('documents.partials.school-header')
        <div class="list-info">
            <div class="title">Card Number List</div>
            <div class="subtitle">{{ $deviceName ? $deviceName.' - ' : '' }}{{ $group['title'] }} - Total: {{ count($group['rows']) }} - Date: {{ now()->format('d/m/Y') }}</div>
        </div>

        <table class="list">
            <thead>
                <tr>
                    @foreach ($group['headers'] as $header)
                        <th>{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($group['rows'] as $row)
                    <tr>
                        @foreach ($row as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>

</html>
