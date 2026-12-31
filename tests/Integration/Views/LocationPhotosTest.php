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

/**
 * The photo column of a location with these photos.
 *
 * @param  list<string>  $wayfinding
 * @param  list<string>  $gallery
 */
function locationPhotos(array $wayfinding, array $gallery): string
{
    $photo = static fn (string $name): array => ['url' => "/images/{$name}.svg", 'extension' => 'svg', 'alt' => "Photo {$name}"];

    return (string) Antlers::parse('{{ partial:clinical_locations/photos }}', [
        'resolved_wayfinding_image' => $wayfinding === [] ? null : array_map($photo, $wayfinding),
        'resolved_gallery_image' => $gallery === [] ? null : array_map($photo, $gallery),
    ], true);
}

it('shows several photos as a carousel, the wayfinding photo first', function (array $wayfinding, array $gallery, array $expected): void {
    /** @var list<string> $wayfinding */
    /** @var list<string> $gallery */
    /** @var list<string> $expected */
    $html = locationPhotos($wayfinding, $gallery);

    preg_match_all('/<div class="carousel-item( active)?">\s*(?:<picture>)?\s*<img src="\/images\/(\w+)\.svg" alt="Photo (\w+)"/', $html, $slides);
    preg_match_all('/data-slide-to="(\d)"/', $html, $positions);

    expect($slides[2])->toBe($expected)
        ->and($slides[3])->toBe($expected)
        ->and($slides[1])->toBe(array_pad([' active'], count($expected), ''))
        ->and($positions[1])->toBe(array_map(strval(...), array_keys($expected)))
        ->and($html)->toContain('id="location-info-carousel"')
        ->not->toContain('single-image');
})->with([
    'both' => [['road'], ['lobby', 'desk'], ['road', 'lobby', 'desk']],
    'a gallery alone' => [[], ['lobby', 'desk'], ['lobby', 'desk']],
]);

it('shows one photo alone, without a carousel', function (array $wayfinding, array $gallery): void {
    /** @var list<string> $wayfinding */
    /** @var list<string> $gallery */
    $html = locationPhotos($wayfinding, $gallery);

    expect($html)->toMatch('/<img src="\/images\/road\.svg" alt="Photo road" class="single-image"/')
        ->not->toContain('carousel')
        ->and(substr_count($html, '<img'))->toBe(1);
})->with([
    'the wayfinding photo' => [['road'], []],
    'a gallery photo' => [[], ['road']],
]);

it('shows no photo column without a photo', function (): void {
    expect(trim(locationPhotos([], [])))->toBe('');
});
