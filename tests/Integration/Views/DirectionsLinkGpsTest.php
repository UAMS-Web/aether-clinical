<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\MapEmbeds\Tags\DirectionsUrl;

/**
 * The directions link goes to stored GPS coordinates through `aether-map-embeds` (UAMS-Web/aether-clinical#303).
 *
 * @command  vendor/bin/pest tests/Integration/Views/DirectionsLinkGpsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    // The add-on is not in the test manifest, so its tag is registered here and allowed in a parsed string
    app('statamic.tags')->put('directions_url', DirectionsUrl::class);
    config(['statamic.antlers.allowedContentTags' => ['@default', 'directions_url', 'directions_url:*']]);
});

/**
 * Render the directions link partial over one location.
 *
 * @param  array<array-key, mixed>  $location  The location's fields.
 * @return string The rendered link.
 */
function renderDirectionsLink(array $location): string
{
    return trim((string) Antlers::parse('{{ partial:clinical_locations/directions_link :name="title" }}', [
        'title' => 'Downtown Clinic',
        'is_mobile_unit' => false,
        ...$location,
    ], true));
}

it('sends a location with stored coordinates to them, and marks the link for the native-app rewrite', function (): void {
    $html = renderDirectionsLink([
        'map' => ['lat' => '34.7487', 'lng' => '-92.3197'],
        'resolved_street_address' => '4301 W Markham St',
        'resolved_city' => 'Little Rock',
    ]);

    expect($html)->toContain('href="https://www.google.com/maps/dir/?api=1&amp;destination=34.7487%2C-92.3197"')
        ->and($html)->toContain('data-aether-directions')
        ->and($html)->toContain('aria-label="Get directions to Downtown Clinic"')
        ->and($html)->toContain('directions.js')
        ->and($html)->not->toContain('4301');
});

it('sends a location with coordinates and no address to the coordinates', function (): void {
    $html = renderDirectionsLink(['map' => ['lat' => 34.7487, 'lng' => -92.3197]]);

    expect($html)->toContain('destination=34.7487%2C-92.3197')
        ->and($html)->toContain('data-aether-directions');
});

it('keeps the address link for a location with no coordinates', function (mixed $map): void {
    $html = renderDirectionsLink([
        'map' => $map,
        'resolved_street_address' => '4301 W Markham St',
        'resolved_city' => 'Little Rock',
    ]);

    expect($html)->toContain('destination=4301%20W%20Markham%20St%2C%20Little%20Rock')
        ->and($html)->not->toContain('data-aether-directions')
        ->and($html)->not->toContain('directions.js');
})->with([
    'unset' => [null],
    'empty' => [[]],
    'half a coordinate' => [['lat' => '34.7487']],
    'out of range' => [['lat' => '134.7', 'lng' => '-92.3']],
]);

it('shows no link for a mobile unit, with or without coordinates', function (array $location): void {
    expect(renderDirectionsLink([...$location, 'is_mobile_unit' => true]))->toBe('');
})->with([
    'coordinates' => [['map' => ['lat' => '34.7487', 'lng' => '-92.3197'], 'resolved_city' => 'Little Rock']],
    'address only' => [['resolved_street_address' => '4301 W Markham St']],
]);

it('shows no link for a location with neither coordinates nor address', function (): void {
    expect(renderDirectionsLink([]))->toBe('');
});

it('keeps the profile action bar\'s Get Directions for coordinates with no address', function (): void {
    $html = trim((string) Antlers::parse('{{ partial:clinical_locations/action_bar :name="title" }}', [
        'title' => 'Downtown Clinic',
        'is_mobile_unit' => false,
        'map' => ['lat' => 34.7487, 'lng' => -92.3197],
    ], true));

    expect($html)->toContain('profile-action-bar')
        ->and($html)->toContain('destination=34.7487%2C-92.3197');
});
