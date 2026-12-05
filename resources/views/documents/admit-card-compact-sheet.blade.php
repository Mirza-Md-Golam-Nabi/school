@php
    /**
     * Up to three compact admit cards on one A4 page. The page is split into
     * three equal 99mm slots; every card is 87mm tall (its details area has a
     * fixed height) with 6mm free above and below it, and the cut lines fall
     * exactly on the slot borders (99mm and 198mm) - so after cutting every
     * piece is the same size with the card in its middle.
     *
     * The cut line's 1px border (~0.26mm) is taken off the space below it,
     * so the slots do not drift down the page.
     *
     * @var \Illuminate\Support\Collection<int, \App\Models\AdmitCard> $admitCards
     * @var \App\Support\AdmitCardBranding $branding
     */
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 6mm 6mm 2mm 6mm;
        }

        .acc-slot-cut {
            border-top: 1px dashed #b8c8d8;
            margin: 6mm -6mm 5.74mm -6mm;
        }
    </style>
    @include('documents.partials.admit-card-compact-styles')
</head>

<body>
    @foreach ($admitCards as $admitCard)
        @include('documents.partials.admit-card-compact-card', ['admitCard' => $admitCard, 'branding' => $branding])

        @if (! $loop->last)
            <div class="acc-slot-cut"></div>
        @endif
    @endforeach
</body>

</html>
