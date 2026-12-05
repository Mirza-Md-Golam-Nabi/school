{{-- One compact admit card at the top of its page (A4 portrait, or A5 landscape - as wide as A4). --}}
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 8mm;
        }
    </style>
    @include('documents.partials.admit-card-compact-styles')
</head>

<body>
    @include('documents.partials.admit-card-compact-card', [
        'admitCard' => $admitCard,
        'branding' => \App\Support\AdmitCardBranding::fromSettings(),
    ])
</body>

</html>
