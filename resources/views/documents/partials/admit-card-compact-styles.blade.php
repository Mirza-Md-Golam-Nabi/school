{{-- Styles of the compact admit card (three per A4 page, no routine) - a light blue frame,
     a soft header band, a blue "Admit Card" pill. mPDF: rounded corners only on divs,
     layout with tables. --}}
<style>
    body {
        font-family: 'SolaimanLipi', sans-serif;
        font-size: 11.5px;
        color: #1f2d3d;
    }

    .acc-frame {
        border: 3px solid #a9d0f0;
        border-radius: 4px;
        padding: 2px;
        background-color: #ffffff;
        page-break-inside: avoid;
    }

    .acc-card {
        border: 1px solid #cfe1f2;
    }

    table.acc-head {
        width: 100%;
        border-collapse: collapse;
        background-color: #eef3f9;
    }

    table.acc-head td {
        padding: 12px 10px 11px 10px;
        vertical-align: middle;
    }

    table.acc-head td.acc-logo-cell {
        width: 70px;
        text-align: center;
    }

    .acc-school-name {
        font-size: 22px;
        font-weight: bold;
        color: #1b2a4a;
    }

    .acc-school-line {
        font-size: 10.5px;
        color: #3d4f63;
        margin-top: 1px;
    }

    .acc-school-band {
        font-size: 10.5px;
        color: #3d4f63;
        background-color: #dbe8f5;
        padding: 1px 4px;
        margin-top: 2px;
    }

    table.acc-head td.acc-qr-cell {
        width: 70px;
        text-align: center;
        padding-left: 4px;
        padding-right: 4px;
    }

    table.acc-head td.acc-photo-cell {
        width: 80px;
        text-align: center;
    }

    .acc-photo {
        border: 1px solid #c3d3e3;
        background-color: #ffffff;
    }

    table.acc-photo-placeholder {
        border-collapse: collapse;
        background-color: #ffffff;
    }

    table.acc-photo-placeholder td {
        border: 1px solid #c3d3e3;
        color: #6f8399;
        font-size: 10px;
        text-align: center;
        vertical-align: middle;
    }

    .acc-title {
        margin-top: 10px;
        text-align: center;
    }

    .acc-pill {
        width: 160px;
        margin: 0 auto;
        background-color: #a9d0f0;
        border-radius: 3px;
        color: #1d3c78;
        font-size: 15px;
        font-weight: bold;
        padding: 4px 0;
    }

    .acc-exam-name {
        font-size: 11.5px;
        font-weight: bold;
        color: #1f6fb2;
        margin-top: 2px;
    }

    table.acc-body {
        width: 100%;
        border-collapse: collapse;
        margin-top: 5px;
    }

    table.acc-body td.acc-col {
        vertical-align: top;
        padding: 0 10px;
    }

    table.acc-body td.acc-sign-cell {
        width: 22%;
        vertical-align: bottom;
        text-align: center;
        padding: 0 12px 2px 12px;
        font-size: 10.5px;
        color: #3d4f63;
    }

    table.acc-info {
        width: 100%;
        border-collapse: collapse;
    }

    table.acc-info td {
        padding: 4px 2px;
        vertical-align: top;
    }

    table.acc-info td.acc-label {
        color: #4f5d6b;
        width: 92px;
        white-space: nowrap;
    }

    table.acc-info td.acc-colon {
        width: 10px;
        color: #4f5d6b;
    }

    table.acc-info td.acc-value {
        color: #111c2a;
        font-weight: bold;
    }

    .acc-sign-line {
        border-top: 1px solid #6f8399;
        padding-top: 2px;
    }

    .acc-footer {
        padding: 3px 10px 3px 10px;
        text-align: right;
        font-size: 7.5px;
        color: #8a9bb0;
    }
</style>
