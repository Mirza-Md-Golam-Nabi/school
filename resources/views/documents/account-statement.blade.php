@php
    use App\Models\SchoolSetting;

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolAddress = SchoolSetting::get('school_address', '');
    $money = fn (float $amount): string => number_format($amount, 2);
@endphp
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
            font-size: 10px;
            color: #1a1a1a;
        }

        .header {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: 8px;
            margin-bottom: 10px;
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
            margin-top: 6px;
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .meta {
            margin-top: 4px;
            font-size: 11px;
        }

        table.summary {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        table.summary td {
            border: 1px solid #999;
            padding: 5px 6px;
            text-align: center;
        }

        table.summary .label {
            font-size: 9px;
            color: #555;
        }

        table.summary .value {
            font-size: 12px;
            font-weight: bold;
        }

        table.report {
            width: 100%;
            border-collapse: collapse;
        }

        table.report th,
        table.report td {
            border: 1px solid #999;
            padding: 4px 5px;
            vertical-align: top;
        }

        table.report th {
            background-color: #eeeeee;
            font-weight: bold;
            text-align: left;
        }

        .num {
            text-align: right;
            white-space: nowrap;
        }

        .muted {
            color: #666;
        }

        tr.opening td,
        tr.closing td {
            font-weight: bold;
            background-color: #f6f6f6;
        }
    </style>
</head>

<body>
    <div class="header">
        <div class="school-name">{{ $schoolName }}</div>
        @if ($schoolAddress)
            <div class="school-address">{{ $schoolAddress }}</div>
        @endif
        <div class="title">Account Statement</div>
        <div class="meta">{{ $account->name }} | {{ $rangeLabel }}</div>
    </div>

    <table class="summary">
        <tr>
            <td><div class="label">Opening Balance</div><div class="value">{{ $money($summary['opening']) }}</div></td>
            <td><div class="label">Received</div><div class="value">{{ $money($summary['received']) }}</div></td>
            <td><div class="label">Paid</div><div class="value">{{ $money($summary['paid']) }}</div></td>
            <td><div class="label">Closing Balance</div><div class="value">{{ $money($summary['closing']) }}</div></td>
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th style="width: 11%;">Date</th>
                <th>Description</th>
                <th style="width: 20%;">Party</th>
                <th class="num" style="width: 12%;">Received</th>
                <th class="num" style="width: 12%;">Paid</th>
                <th class="num" style="width: 13%;">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr class="opening">
                <td colspan="5">Opening Balance</td>
                <td class="num">{{ $money($summary['opening']) }}</td>
            </tr>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['entry']->transaction_date->format('d M Y') }}</td>
                    <td>
                        {{ $row['entry']->description }}
                        <div class="muted">{{ $row['entry']->source_type?->getLabel() }}</div>
                    </td>
                    <td>{{ $row['party'] ?? '-' }}</td>
                    <td class="num">{{ $row['received'] > 0 ? $money($row['received']) : '' }}</td>
                    <td class="num">{{ $row['paid'] > 0 ? $money($row['paid']) : '' }}</td>
                    <td class="num">{{ $money($row['balance']) }}</td>
                </tr>
            @endforeach
            <tr class="closing">
                <td colspan="3">Total / Closing Balance</td>
                <td class="num">{{ $money($summary['received']) }}</td>
                <td class="num">{{ $money($summary['paid']) }}</td>
                <td class="num">{{ $money($summary['closing']) }}</td>
            </tr>
        </tbody>
    </table>

    <p class="muted">Printed on {{ now()->format('d M Y, h:i A') }}</p>
</body>

</html>
