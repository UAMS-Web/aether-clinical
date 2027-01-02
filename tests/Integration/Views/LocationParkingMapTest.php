<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\MapEmbeds\ServiceProvider;
use UAMSWeb\Aether\MapEmbeds\Tags\MapViewer;
use UAMSWeb\Aether\MapEmbeds\Tags\StaticMapUrl;

/**
 * The parking section with a map: the text and its button in one column, and the map with its
 * numbered legend in the other, as on the WordPress location page (UAMS-Web/aether-clinical#547).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationParkingMapTest.php
 */
beforeEach(function (): void {
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);

    // The map add-on's partial, tags and settings, which a site loads through its provider
    app('view')->addLocation(ServiceProvider::VIEWS_PATH);
    app('statamic.tags')->put('map_viewer', MapViewer::class);
    app('statamic.tags')->put('static_map_url', StaticMapUrl::class);
    config(['maps' => require dirname(__DIR__, 3).'/vendor/uams-web/aether-map-embeds/config/maps.php']);
});

const PARKING_POINT = ['lat' => 34.5, 'lng' => -92.25];
const CLINIC_POINT = ['lat' => 34.75, 'lng' => -92.5];

/**
 * The parking section of a location's page as one line, or an empty string.
 *
 * @param  array<string, mixed>  $context
 */
function parkingSection(array $context): string
{
    $html = (string) Antlers::parse('{{ partial:clinical_locations/profile_details }}', ['title' => 'Heart "A" Clinic', 'resolved_parking_clinic_map' => CLINIC_POINT, 'config' => ['maps' => config('maps')], ...$context], true);
    $html = (string) preg_replace(['/\s+/', '/> </'], [' ', '><'], $html);

    return preg_match('~<section class="uams-module bg-auto" id="parking-info">.*?</section>~', $html, $found) === 1 ? $found[0] : '';
}

/**
 * The pins the map is given, each as its label, its point and whether it has a directions link.
 *
 * @return list<string>
 */
function parkingPins(string $section): array
{
    preg_match('~ data-markers="([^"]*)"~', $section, $found);
    $pins = json_decode(html_entity_decode($found[1] ?? '[]', ENT_QUOTES), true);

    return array_map(
        fn (mixed $pin): string => is_array($pin) ? implode(' ', array_map(json_encode(...), [$pin['label'] ?? null, $pin['lat'] ?? null, $pin['lng'] ?? null, $pin['url'] ?? null])) : '',
        is_array($pins) ? array_values($pins) : []
    );
}

/**
 * The legend's lines.
 *
 * @return list<string>
 */
function parkingLegend(string $section): array
{
    preg_match('~<div class="map-legend bg-info" aria-label="Legend for map"><ol data-categorytitle="Directions">(.*?)</ol></div>~', $section, $legend);
    preg_match_all('~<li>(.*?)</li>~', $legend[1] ?? '', $lines);

    return $lines[1];
}

it('prints the text, the button, the map and the legend as WordPress does', function (): void {
    $section = parkingSection(['resolved_parking_map' => PARKING_POINT, 'resolved_parking_instructions' => '<p>Park here.</p>', 'resolved_directions_from_parking' => '<p>Walk in.</p>']);

    $clinic = '<a href="https://www.google.com/maps/dir/Current+Location/34.75,-92.5" target="_blank" aria-label="Get directions to Heart &quot;A&quot; Clinic" data-typetitle="Get directions to the clinic">Get Directions</a>';
    $parking = 'href="https://www.google.com/maps/dir/Current+Location/34.5,-92.25" target="_blank" aria-label="Get directions to the parking area" data-typetitle="Get directions to the parking area">Get Directions</a>';

    expect($section)
        ->toContain('<div class="col-xs-12 col-md-6"><div class="module-body"><h2 data-jump-link="Parking Information">Parking Information</h2><p>Park here.</p><a class="btn btn-primary" '.$parking.'<h3>Directions From the Parking Area</h3><p>Walk in.</p></div></div><div class="col-xs-12 col-md-6 parking-map-container">')
        ->toContain('id="map"')
        ->toContain('embed-responsive embed-responsive-16by9')
        ->toContain('data-lat="34.5"')
        ->toContain('data-zoom="16"')
        ->not->toContain('module-title')
        ->and(parkingLegend($section))->toBe(["Clinic ({$clinic})", "Parking (<a {$parking})"])
        ->and(parkingPins($section))->toBe([
            '"Clinic" 34.75 -92.5 "https:\/\/www.google.com\/maps\/dir\/Current+Location\/34.75,-92.5"',
            '"Parking" 34.5 -92.25 "https:\/\/www.google.com\/maps\/dir\/Current+Location\/34.5,-92.25"',
        ]);
});

it('shows a map alone under the directions heading', function (): void {
    expect(parkingSection(['resolved_parking_map' => PARKING_POINT]))->toContain('<h2 data-jump-link="Parking Information">Directions From the Parking Area</h2>');
});

it('leaves the clinic out for a mobile unit, and when it has no point', function (array $context): void {
    /** @var array<string, mixed> $context */
    $section = parkingSection(['resolved_parking_map' => PARKING_POINT, ...$context]);

    expect(parkingLegend($section))->toHaveCount(1)
        ->and(parkingLegend($section)[0])->toStartWith('Parking (')
        ->and($section)->not->toContain('34.75');
})->with([
    'mobile unit' => [['is_mobile_unit' => true]],
    'no point' => [['resolved_parking_clinic_map' => null]],
    'half a point' => [['resolved_parking_clinic_map' => ['lat' => 34.75]]],
]);

it('keeps one column, with no map, legend or button, without a parking map', function (mixed $map): void {
    expect(parkingSection(['resolved_parking_map' => $map, 'resolved_parking_instructions' => '<p>Park here.</p>']))
        ->toContain('<div class="col-xs-12"><h2 class="module-title" data-jump-link="Parking Information"><span class="title">Parking Information</span></h2><div class="module-body"><p>Park here.</p></div></div>')
        ->not->toContain('map')
        ->not->toContain('Get Directions')
        ->and(parkingSection(['resolved_parking_map' => $map]))->toBe('');
})->with([null, [[]], [['lat' => 'x', 'lng' => 1]]]);

it('offers the Parking Instructions action for a map alone', function (): void {
    $html = (string) Antlers::parse('{{ partial:clinical_locations/action_bar name="A" show_parking="true" }}', ['resolved_parking_map' => PARKING_POINT], true);

    expect($html)->toContain('href="#parking-info"');
});
