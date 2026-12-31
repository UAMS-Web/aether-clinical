<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * A location profile's photo block: the wayfinding photo, then the gallery
 * (UAMS-Web/aether-clinical#483).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationPhotosTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
});

it('shows the wayfinding photo first, then the gallery, and no block without either', function (array $wayfinding, array $gallery, array $expected): void {
    /** @var list<string> $wayfinding */
    /** @var list<string> $gallery */
    $photo = static fn (string $name): array => ['url' => "/images/{$name}.svg", 'extension' => 'svg', 'alt' => "Photo {$name}"];
    $html = (string) Antlers::parse('{{ partial:clinical_locations/profile_overview }}', [
        'title' => 'Downtown Clinic',
        'resolved_wayfinding_image' => array_map($photo, $wayfinding),
        'resolved_gallery_image' => array_map($photo, $gallery),
    ], true);

    preg_match_all('/<li class="location-gallery-item">\s*<img src="\/images\/(\w+)\.svg" alt="Photo (\w+)"/', $html, $shown);

    expect($shown[1])->toBe($expected)
        ->and($shown[2])->toBe($expected)
        ->and(substr_count($html, '<section class="location-gallery"'))->toBe($expected === [] ? 0 : 1);
})->with([
    'the wayfinding photo alone' => [['road'], [], ['road']],
    'both' => [['road'], ['lobby', 'desk'], ['road', 'lobby', 'desk']],
    'the gallery alone' => [[], ['lobby'], ['lobby']],
    'neither' => [[], [], []],
]);
