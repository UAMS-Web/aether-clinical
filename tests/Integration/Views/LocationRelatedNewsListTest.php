<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The "Related News" list on a location profile (UAMS-Web/uams-statamic#57).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationRelatedNewsListTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    // Ahead of the others, for its `related_list` stand-in that prints the heading and jump link
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsLabeled');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }
});

/**
 * Render the location profile.
 *
 * @param  array<string, mixed>  $context
 */
function locationNewsHtml(array $context): string
{
    return (string) Antlers::parse('{{ partial:clinical_locations/show }}', ['title' => 'Heart Clinic', ...$context], true);
}

it('lists the news in the order given, with its heading and jump link, when nothing else is related', function (): void {
    $html = locationNewsHtml(['related_news' => [
        ['title' => 'Second Story', 'url' => '/second'],
        ['title' => 'First Story', 'url' => '/first'],
    ]]);

    expect($html)->toContain('location-related')
        ->toContain('[Related News|News|<a href="/second">Second Story</a><a href="/first">First Story</a>]');
});

it('shows no related block when there is no news and nothing else is related', function (array $context): void {
    /** @var array<string, mixed> $context */
    expect(locationNewsHtml($context))->not->toContain('location-related');
})->with([
    'no post names the location' => [['related_news' => []]],
    'no add-on supplies the value' => [[]],
]);
