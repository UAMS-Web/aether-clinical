<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Taxonomy;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The location profile's cards and the order of its sections, as on the WordPress location page
 * (UAMS-Web/aether-clinical#486).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationProfileLayoutTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('location-layout');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);

    foreach (['portraits', 'portraits_wide'] as $container) {
        $assets = mustBe(AssetContainerInstance::class, AssetContainer::make($container), 'the asset container');
        $assets->disk('local');
        $assets->save();
    }

    $people = mustBe(CollectionInstance::class, Collection::make('people'), 'the people collection');
    $people->routes('people/{slug}');
    $people->save();
    Collection::make('clinical_specializations')->save();
    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }
});

/**
 * Render the location profile, or one of its partials, as one line.
 *
 * @param  array<string, mixed>  $context
 */
function locationProfile(array $context, string $partial = 'show'): string
{
    $html = (string) Antlers::parse("{{ partial:clinical_locations/{$partial} }}", ['title' => 'Heart Clinic', 'url' => '/location/heart', ...$context], true);

    return (string) preg_replace('/\s+/', ' ', $html);
}

/**
 * Providers who all carry the `surgeon` title.
 *
 * @return list<Entry>
 */
function profileProviders(int $count): array
{
    $make = static function (string $collection, string $id, array $data): Entry {
        $entry = mustBe(Entry::class, EntryFacade::make(), 'an entry');
        $entry->collection($collection);
        $entry->id($id);
        $entry->slug($id);
        $entry->data($data);
        $entry->save();

        return $entry;
    };
    $make('clinical_specializations', 'surgeon', ['title' => 'Surgeon <i>']);

    return array_map(static fn (int $i): Entry => $make('people', "p{$i}", [
        'title' => sprintf('Person %02d', $i),
        'clinical_specializations' => ['surgeon'],
        'display_name_full_with_clinical_credentials' => ['text' => "Name {$i}, M.D."],
    ]), range(1, $count));
}

it('puts the address, contact information and hours before the photos and About, and the rest after', function (): void {
    $html = locationProfile([
        'resolved_street_address' => '1 Main St.',
        'external_website_url' => 'https://example.com',
        'phone' => '+15015550100',
        'hours_variable_query' => true,
        'variable_hours_description' => '<p>By appointment.</p>',
        'after_hours_description' => '<p>Call 911.</p>',
        'resolved_gallery_image' => [['url' => '/a.svg', 'extension' => 'svg', 'alt' => 'A']],
        'about' => '<p>About us.</p>',
        'resolved_parking_facility_name' => 'Deck 1',
        'setting_up_appointment_info' => '<p>Ring us.</p>',
        'telemed_query' => true,
    ]);

    preg_match_all('/class="(location-(?:address|website|contact|hours|after-hours|gallery|about|parking|appointment-info|telemedicine))[ "]/', $html, $sections);

    expect($sections[1])->toBe([
        'location-address', 'location-website', 'location-contact', 'location-hours', 'location-after-hours',
        'location-gallery', 'location-about', 'location-parking', 'location-appointment-info', 'location-telemedicine',
    ]);
});

it('shows areas of expertise and clinical resources as cards under their headings', function (): void {
    $html = locationProfile([
        'expertise' => [['title' => 'Cardiology', 'url' => '/expertise/cardiology']],
        'clinical_resources' => [['title' => 'Heart Tips', 'url' => '/resource/tips']],
    ]);

    expect($html)->toMatch('/<section [^>]*id="expertise"[^>]*> <h2 [^>]*data-jump-link="Areas of Expertise">Areas of Expertise<\/h2>.*?<article class="card expertise-card.*?<h3 class="card-title h5"><a href="\/expertise\/cardiology" itemprop="name">Cardiology<\/a><\/h3>/')
        ->toMatch('/<section [^>]*id="related-resources"[^>]*> <h2 [^>]*data-jump-link="Resources">Clinical Resources<\/h2>.*?<div class="card-list">.*?Heart Tips/');
});

it('takes nothing from the location for a card whose entry has no value of its own', function (): void {
    $html = locationProfile([
        'excerpt' => 'The excerpt of the location',
        'intro' => 'The introduction of the location',
        'expertise' => [['title' => 'Cardiology']],
        'clinical_resources' => [['title' => 'Heart Tips']],
    ]);

    expect($html)->toContain('Cardiology')
        ->toContain('Heart Tips')
        ->not->toContain('href="/location/heart"')
        ->not->toContain('The excerpt of the location')
        // Once, as the page's own introduction
        ->and(substr_count($html, 'The introduction of the location'))->toBe(1);
});

it('shows no related block, heading or card without related items', function (): void {
    expect(locationProfile(['expertise' => [], 'clinical_resources' => [], 'physician_locations' => []]))
        ->not->toContain('location-related')
        ->not->toContain('card-list');
});

it('shows a short provider list as cards with no filter or pager', function (): void {
    $html = locationProfile(['eligible_providers' => profileProviders(2)], 'providers');

    expect($html)->toContain('<h2 id="location-providers-title" data-jump-link="Providers">Providers at This Location</h2>')
        ->toMatch('/<div class="card provider-card">.*<span class="name">Name 1, M\.D\.<\/span> <span class="subtitle">Surgeon &lt;i&gt;<\/span>.*Name 2, M\.D\./')
        ->not->toContain('Person 0')
        ->not->toContain('<form')
        ->not->toContain('pagination')
        ->and(preg_match_all('/<a href="([^"]+)" class="btn btn-primary stretched-link"/', $html, $links))->toBe(2)
        ->and($links[1])->toBe(['/people/p1', '/people/p2']);
});

it('filters and pages a long provider list', function (): void {
    $providers = profileProviders(13);
    $html = locationProfile(['eligible_providers' => $providers], 'providers');
    $filtered = locationProfile(['eligible_providers' => $providers, 'get' => ['provider_title' => 'surgeon', 'provider_page' => '2']], 'providers');

    expect(substr_count($html, '<div class="card provider-card">'))->toBe(12)
        ->and($html)->toContain('<form method="get" action="/location/heart#providers"')
        ->toContain('<option value="surgeon">Surgeon &lt;i&gt;</option>')
        ->toContain('role="status">1-12 of 13 Providers</p>')
        ->toContain('Page 1 of 2')
        ->toContain('href="/location/heart?provider_page=2#providers" rel="next"')
        ->not->toContain('rel="prev"')
        ->not->toContain('>Reset</a>')
        ->and(substr_count($filtered, '<div class="card provider-card">'))->toBe(1)
        ->and($filtered)->toContain('<option value="surgeon" selected>')
        ->toContain('href="/location/heart?provider_title=surgeon#providers" rel="prev"')
        ->toContain('<a href="/location/heart#providers" class="btn btn-outline-primary">Reset</a>')
        ->not->toContain('rel="next"');
});
