{{--
    What the slip needs on top of its own styles when it is a browser page:
    an A5 sheet on screen, and the same sheet alone on paper.
--}}
<style>
    @font-face {
        font-family: 'SolaimanLipi';
        src: url('{{ asset('fonts/SolaimanLipi.ttf') }}') format('truetype');
    }

    @page {
        size: A5 portrait;
        margin: 5mm;
    }

    *,
    *::before,
    *::after {
        box-sizing: border-box;
    }

    html {
        color-scheme: light;
        -webkit-text-size-adjust: 100%;
    }

    body {
        margin: 0;
        /* Latin text in the sans face the PDF uses, Bangla in SolaimanLipi. */
        font-family: Arial, Helvetica, Roboto, 'SolaimanLipi', sans-serif;
        background: #e5e7eb;
    }

    /* script: --fit shrinks the sheet to the phone's width */
    .paper {
        width: 148mm;
        margin: 16px auto;
        padding: 5mm;
        background: #fff;
        box-shadow: 0 2px 12px rgb(0 0 0 / .18);
        zoom: var(--fit, 1);
    }

    /* A slip with many fee lines runs onto a second sheet; each then gets a whole border. */
    .slip {
        display: flex;
        flex-direction: column;
        min-height: 199mm;
        padding: 5mm;
        border: 2px solid #1a1a1a;
        -webkit-box-decoration-break: clone;
        box-decoration-break: clone;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .slip-footer {
        order: 1;
        margin-top: auto;
        padding-top: 8mm;
        break-inside: avoid;
    }

    table.fees tr {
        break-inside: avoid;
    }

    hr.sign-line {
        border: 0;
        margin-inline: auto;
        background: #1a1a1a;
        print-color-adjust: exact;
    }

    .qr-image {
        width: 15mm;
        height: 15mm;
    }

    .toolbar {
        position: sticky;
        top: 0;
        z-index: 1;
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 8px;
        padding: calc(10px + env(safe-area-inset-top)) 10px 10px;
        background: #fff;
        border-bottom: 1px solid #d1d5db;
        font-family: system-ui, 'SolaimanLipi', sans-serif;
    }

    .toolbar [hidden] {
        display: none;
    }

    .toolbar button,
    .toolbar a {
        min-height: 44px;
        padding: 0 16px;
        display: inline-flex;
        align-items: center;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        background: #fff;
        color: #1f2937;
        font: 600 15px system-ui, sans-serif;
        text-decoration: none;
        cursor: pointer;
    }

    .toolbar button.primary {
        border-color: #4f46e5;
        background: #4f46e5;
        color: #fff;
    }

    .toolbar p {
        flex-basis: 100%;
        margin: 0;
        text-align: center;
        font-size: 14px;
        color: #b45309;
    }

    @media print {
        .toolbar {
            display: none !important;
        }

        body {
            background: #fff;
        }

        .paper {
            width: auto;
            margin: 0;
            padding: 0;
            box-shadow: none;
            zoom: 1;
        }
    }
</style>
