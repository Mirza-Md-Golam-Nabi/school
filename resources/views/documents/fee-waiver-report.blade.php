@php
    use App\Filament\Pages\FeeWaiverReport;
    use App\Models\Classes;
    use App\Models\SchoolSetting;

    $schoolName = SchoolSetting::get('school_name', '');
    $schoolAddress = SchoolSetting::get('school_address', '');
    $money = fn (float $amount): string => number_format($amount, 2);
    $classNames = Classes::query()->pluck('name', 'id');
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 10mm 8mm;
        }

        body {
            font-family: 'SolaimanLipi', sans-serif;
            font-size: 10px;
            color: #1a1a1a;
        }

        .header {
            text-align: center;
            border-bottom: 1px solid #1a1a1a;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }

        .school-name {
            font-size: 17px;
            font-weight: bold;
        }

        .school-address {
            font-size: 11px;
            color: #444;
        }

        .title {
            margin-top: 5px;
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .meta {
            margin-top: 3px;
            font-size: 11px;
        }

        h3 {
            font-size: 12px;
            margin: 10px 0 4px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #999;
            padding: 3px 5px;
            vertical-align: top;
        }

        th {
            background-color: #eeeeee;
            text-align: left;
        }

        .num {
            text-align: right;
            white-space: nowrap;
        }

        .muted {
            color: #666;
        }

        .summary td {
            text-align: center;
        }

        .summary .value {
            font-size: 13px;
            font-weight: bold;
        }
    </style>
</head>

<body>
    <div class="header">
        <div class="school-name">{{ $schoolName }}</div>
        @if ($schoolAddress)
            <div class="school-address">{{ $schoolAddress }}</div>
        @endif
        <div class="title">Waiver &amp; Discount Report</div>
        <div class="meta">{{ $filterLabel }}</div>
    </div>

    <table class="summary">
        <tr>
            <td><div class="muted">Discount</div><div class="value">{{ $money($summary['discount']) }}</div></td>
            <td><div class="muted">Waiver</div><div class="value">{{ $money($summary['waiver']) }}</div></td>
            <td><div class="muted">Default</div><div class="value">{{ $money($summary['default']) }}</div></td>
            <td><div class="muted">Total Let Go</div><div class="value">{{ $money($summary['total']) }}</div></td>
        </tr>
    </table>

    @foreach (['By Class' => $byClass, 'By Fee Type' => $byFeeType] as $title => $rows)
        <h3>{{ $title }}</h3>
        <table>
            <thead>
                <tr>
                    <th></th>
                    <th class="num">Discount</th>
                    <th class="num">Waiver</th>
                    <th class="num">Default</th>
                    <th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="num">{{ $money($row['discount']) }}</td>
                        <td class="num">{{ $money($row['waiver']) }}</td>
                        <td class="num">{{ $money($row['default']) }}</td>
                        <td class="num"><strong>{{ $money($row['total']) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">-</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach

    <h3>Given By</h3>
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th class="num">Count</th>
                <th class="num">Waiver</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($byGiver as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="num">{{ $row['count'] }}</td>
                    <td class="num">{{ $money($row['waiver']) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="muted">-</td></tr>
            @endforelse
        </tbody>
    </table>

    <h3>Waivers</h3>
    <table>
        <thead>
            <tr>
                <th style="width: 9%;">Date</th>
                <th style="width: 20%;">Student</th>
                <th style="width: 10%;">Class</th>
                <th style="width: 14%;">Fee</th>
                <th class="num" style="width: 9%;">Amount</th>
                <th>Reason</th>
                <th style="width: 12%;">Given By</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($waivers as $waiver)
                <tr>
                    <td>
                        {{ $waiver->given_at->format('d M Y') }}
                        @if ($waiver->is_estimated)
                            <div class="muted">আনুমানিক</div>
                        @endif
                    </td>
                    <td>{{ $waiver->invoice?->student?->user?->name ?? '-' }} (Roll: {{ $waiver->invoice?->student?->roll_no ?? '-' }})</td>
                    <td>{{ $classNames[$waiver->report_class_id] ?? '-' }}</td>
                    <td>{{ $waiver->invoice?->feeType?->name ?? '-' }} <div class="muted">{{ FeeWaiverReport::invoicePeriod($waiver->invoice) }}</div></td>
                    <td class="num">{{ $money((float) $waiver->amount) }}</td>
                    <td>{{ $waiver->reason ?? '-' }}</td>
                    <td>{{ $waiver->givenBy?->name ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">-</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="muted">Printed on {{ now()->format('d M Y, h:i A') }}</p>
</body>

</html>
