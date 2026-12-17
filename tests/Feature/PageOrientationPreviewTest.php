<?php

use App\Enums\MarksheetOrientation;

function renderOrientationPreview(mixed $state, string $field = 'orientation'): string
{
    return view('filament.shared.orientation-preview', [
        'get' => fn (string $path): mixed => $path === $field ? $state : null,
        'orientationField' => $field,
    ])->render();
}

it('draws an upright page for portrait', function () {
    expect(renderOrientationPreview('P'))
        ->toContain('h-24 w-16')
        ->toContain('Portrait (খাড়া)');
});

it('draws a sideways page for landscape, from an enum state too', function () {
    expect(renderOrientationPreview(MarksheetOrientation::Landscape))
        ->toContain('h-16 w-24')
        ->toContain('Landscape (আড়াআড়ি)');
});

it('follows the field it is given', function () {
    expect(renderOrientationPreview('L', 'marksheet_settings.orientation'))
        ->toContain('Landscape (আড়াআড়ি)');
});

it('shows nothing when the field holds neither portrait nor landscape', function (mixed $state) {
    expect(trim(renderOrientationPreview($state)))->toBe('');
})->with([
    'each class setting' => 'settings',
    'empty class override' => null,
]);
