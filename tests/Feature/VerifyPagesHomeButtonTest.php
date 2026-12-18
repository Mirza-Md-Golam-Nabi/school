<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('ends every QR verification page with a button back to the home page', function (string $routeName, array $parameters): void {
    $homeButton = '<a class="home-link" href="'.route('home').'">';

    $this->get(route($routeName, $parameters))
        ->assertSee($homeButton, false)
        ->assertSee('হোম পেজে যান');
})->with([
    'document search' => ['verify', []],
    'marksheet' => ['marksheets.verify', ['code' => 'UNKNOWN1']],
    'fee receipt' => ['fee-receipts.verify', ['code' => 'UNKNOWN1']],
    'admit card' => ['admit-cards.verify', ['token' => 'UNKNOWN1']],
    'id card' => ['id-cards.verify', ['token' => 'UNKNOWN1']],
    'transfer certificate' => ['transfer-certificates.verify', ['code' => 'UNKNOWN1']],
]);

it('shows the home page button only once on a page that has its own after-card section', function (): void {
    $html = $this->get(route('fee-receipts.verify', ['code' => 'UNKNOWN1']))->getContent();

    expect(substr_count($html, 'class="home-link"'))->toBe(1);
});
