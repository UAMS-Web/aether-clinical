<?php

declare(strict_types=1);

use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;
use UAMSWeb\Aether\Clinical\Tests\Support\FilledFadSettings;

/**
 * An area of expertise page shows its providers and locations as cards, and every related list in
 * title order (UAMS-Web/aether-clinical#492). The provider cards are shared with the clinical
 * resource page.
 *
 * `clinical_provider_eligible` hands its list on here. `ClinicalProviderEligibleTest` covers it.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertiseRelatedCardsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    // The add-on's own cards, ahead of the fixtures that stand in for them
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
    foreach (['regions', 'location_types'] as $handle) {
        mustBe(TaxonomyInstance::class, Taxonomy::make($handle), 'the taxonomy')->save();
    }
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', PassThroughStandIn::class);
});

/**
 * The given number of providers, last first, named `Provider 01` and up.
 *
 * @return list<array<string, mixed>>
 */
function areaProviders(int $count): array
{
    return array_map(static fn (int $number): array => [
        'title' => sprintf('Sorting name %02d', $number),
        'slug' => "provider-{$number}",
        'url' => "/people/provider-{$number}",
        'display_name_full_with_clinical_credentials' => ['text' => sprintf('Provider %02d, M.D.', $number)],
        'clinical_locations' => [],
    ], range($count, 1));
}

/**
 * Render the related sections of an area, or of a clinical resource.
 *
 * @param  array<string, mixed>  $page
 */
function areaRelatedHtml(array $page, string $view = 'clinical_expertise/related'): string
{
    return (string) Antlers::parse('{{ partial:'.$view.' }}', $page + ['title' => 'Heart Care', 'url' => '/expertise/heart'], true);
}

/**
 * The names on the provider cards, in order.
 *
 * @return list<string>
 */
function providerCardNames(string $html): array
{
    preg_match_all('/<span class="name">([^<]*)<\/span>/', $html, $names);

    return $names[1];
}

it('shows providers as cards, by their sorting name, under a heading the jump links list', function (): void {
    $html = areaRelatedHtml(['clinical_providers' => areaProviders(3)]);

    expect(providerCardNames($html))->toBe(['Provider 01, M.D.', 'Provider 02, M.D.', 'Provider 03, M.D.'])
        ->and(substr_count($html, '<div class="card provider-card"'))->toBe(3)
        ->and($html)->toContain('id="related-providers-title" data-jump-link="Providers"><span class="title">Providers</span></h2>')
        ->not->toContain('Sorting name')
        ->not->toContain('<details');
});

it('prints every provider once in one list, then the button the site shows for a long list', function (string $view, int $count): void {
    $html = (string) preg_replace('/>\s+</', '><', areaRelatedHtml(['clinical_providers' => areaProviders($count)], $view));

    expect(providerCardNames($html))->toHaveCount($count)
        ->and(array_unique(providerCardNames($html)))->toHaveCount($count)
        ->and(substr_count($html, 'card-list-doctors'))->toBe(1)
        ->and($html)->toContain('</div></div><div class="ajax-filter-load-more"><button class="btn btn-lg btn-primary" aria-label="Load all providers">Load All</button></div></div></div></div></section>')
        ->not->toContain('<details');
})->with(['clinical_expertise/related', 'clinical_resources/related'])->with([1, 19]);

it('has no card for a provider with no display name', function (): void {
    $nameless = ['title' => 'McCoy, Leonard', 'slug' => 'mccoy', 'url' => '/people/mccoy', 'clinical_locations' => []];
    $html = areaRelatedHtml(['clinical_providers' => [$nameless, ...areaProviders(1)]]);

    expect(providerCardNames($html))->toBe(['Provider 01, M.D.'])
        ->and($html)->not->toContain('McCoy');
});

it('shows locations as cards, by title, where the appointment band links to', function (): void {
    $html = areaRelatedHtml(['clinical_locations' => [
        ['title' => 'West Clinic', 'url' => '/location/west'],
        ['title' => 'East Clinic', 'url' => '/location/east'],
    ]]);

    expect(substr_count($html, 'class="card h-100 location-card"'))->toBe(2)
        ->and((int) strpos($html, 'East Clinic'))->toBeLessThan((int) strpos($html, 'West Clinic'))
        ->and($html)->toMatch('/<section class="uams-module location-list bg-auto" id="locations"[^>]*>(\s*<div class="[^"]+">){3}\s*<h2 class="module-title" id="related-locations-title" data-jump-link="Locations"><span class="title">Locations<\/span><\/h2>/')
        ->toContain('<h3 class="card-title h5"><a href="/location/east"');
});

it('lists conditions and treatments by title', function (string $field): void {
    $html = areaRelatedHtml([$field => [
        ['title' => 'stroke', 'url' => '/stroke'],
        ['title' => 'Angina', 'url' => '/angina'],
        ['title' => 'Bruit', 'url' => '/bruit'],
    ]]);

    preg_match_all('/<li>(.*?)<\/li>/s', $html, $names);

    expect(array_map(strip_tags(...), $names[1]))->toBe(['Angina', 'Bruit', 'stroke']);
})->with(['clinical_conditions', 'clinical_services']);

it('does not fill a card with the values of the area page', function (): void {
    $html = areaRelatedHtml([
        'generic_name' => 'The page name',
        'clinical_title' => 'The page job title',
        'portrait' => ['url' => '/page.jpg'],
        'clinical_providers' => areaProviders(1),
        'clinical_locations' => [['title' => 'East Clinic', 'url' => '/location/east']],
        'excerpt' => 'The page excerpt',
        'clinical_expertise_related' => [['title' => 'Vein Care', 'url' => '/expertise/vein']],
        'clinical_resources' => [['title' => 'Vein Facts', 'url' => '/resource/vein']],
    ]);

    expect($html)->toContain('Provider 01, M.D.')
        ->toContain('East Clinic')
        ->toContain('Vein Care')
        ->toContain('Vein Facts')
        ->not->toContain('The page')
        ->not->toContain('page.jpg');
});

it('renders nothing when nothing is related', function (): void {
    expect(trim(areaRelatedHtml(['clinical_conditions' => [], 'clinical_providers' => []])))->toBe('');
});

it('shows each card and area its own values', function (): void {
    $provider = areaProviders(1)[0] + ['clinical_title' => 'Cardiologist'];
    $html = areaRelatedHtml([
        'clinical_providers' => [$provider],
        'clinical_expertise_related' => [['title' => 'Vein Care', 'url' => '/expertise/vein', 'excerpt' => 'Care for veins']],
    ]);

    expect($html)->toContain('<span class="subtitle">Cardiologist</span>')
        ->toContain('<a href="/expertise/vein" aria-label="Go to Area of Expertise page for Vein Care">Vein Care</a>')
        ->toContain('<p>Care for veins</p>');
});

it('puts the sections in the order of the WordPress page, with news last', function (): void {
    $entry = static fn (string $title): array => [['title' => $title, 'url' => '/'.$title]];
    $html = areaRelatedHtml([
        'clinical_providers' => areaProviders(1),
        'clinical_locations' => $entry('East Clinic'),
        'clinical_expertise_related' => $entry('Vein Care'),
        'clinical_conditions' => $entry('Angina'),
        'clinical_services' => $entry('Dialysis'),
        'clinical_resources' => $entry('Vein Facts'),
        'related_news' => $entry('A new clinic'),
    ]);

    // One name of each section, since the site's own list has a stand-in with no heading
    preg_match_all('/Vein Facts(?=<)|Angina(?=<)|Dialysis(?=<)|Provider 01, M\.D\.(?=<)|East Clinic(?=<)|Vein Care(?=<)|A new clinic(?=<)/', $html, $names);

    expect(array_values(array_unique($names[0])))->toBe([
        'Vein Facts', 'Angina', 'Dialysis', 'Provider 01, M.D.', 'East Clinic', 'Vein Care', 'A new clinic',
    ]);
});

it('puts the sections of a clinical resource page in the order of the WordPress page', function (int $resources): void {
    $entry = static fn (string $title): array => [['title' => $title, 'url' => '/'.$title]];
    $html = areaRelatedHtml([
        'clinical_providers' => areaProviders(1),
        'clinical_locations' => $entry('East Clinic'),
        'clinical_expertise' => $entry('Vein Care'),
        'clinical_conditions' => $entry('Angina'),
        'clinical_services' => $entry('Dialysis'),
        'clinical_resources' => array_fill(0, $resources, $entry('Vein Facts')[0]),
    ], 'clinical_resources/related');

    preg_match_all('/Vein Facts(?=<)|Angina(?=<)|Dialysis(?=<)|Provider 01, M\.D\.(?=<)|East Clinic(?=<)|Vein Care(?=<)/', $html, $names);

    expect(array_values(array_unique($names[0])))->toBe([
        'Vein Facts', 'Angina', 'Dialysis', 'Provider 01, M.D.', 'East Clinic', 'Vein Care',
    ]);
})->with(['resource cards' => 1, 'a list of resources' => 5]);

it('lists conditions and treatments in the markup of the WordPress loops', function (string $view, string $conditionsNote, string $treatmentsNote): void {
    $html = areaRelatedHtml([
        'clinical_conditions' => [['title' => 'Vertigo <b>'], ['title' => 'Asthma', 'url' => '/condition/asthma'], ['title' => 'Drafted', 'editors_only' => true]],
        'clinical_services' => [['title' => 'Dialysis']],
        // The page's own values, which no name may take
        'url' => '/the-page',
    ], $view);
    $section = static fn (string $id, string $heading, string $jump, string $note, string $names): string => '<section class="uams-module conditions-treatments bg-auto" id="'.$id.'"><div class="container-fluid"><div class="row"><div class="col-xs-12">'
        .'<h2 class="module-title" data-jump-link="'.$jump.'"><span class="title">'.$heading.'</span></h2>'.$note
        .'<div class="list-container list-container-rows"><ul class="list">'.$names.'</ul></div></div></div></div></section>';

    expect((string) preg_replace(['/\s+/', '/> </'], [' ', '><'], $html))
        ->toContain($section('conditions', 'Related Conditions', 'Conditions', $conditionsNote, '<li><a href="/condition/asthma" aria-label="Go to Condition page for Asthma" class="btn btn-outline-primary">Asthma</a></li><li>Vertigo &lt;b&gt;</li>'))
        ->toContain($section('treatments', 'Related Medical Treatments and Procedures', 'Treatments &amp; Procedures', $treatmentsNote, '<li>Dialysis</li>'))
        ->not->toContain('Drafted');
})->with([
    'area of expertise' => [
        'clinical_expertise/related',
        '<p class="note">UAMS Health providers care for a broad range of conditions, some of which may not be listed below.</p>',
        '<p class="note">UAMS Health providers perform and prescribe a broad range of treatments and procedures, some of which may not be listed below.</p>',
    ],
    'clinical resource' => ['clinical_resources/related', '', ''],
]);

it('has no section for conditions and treatments that only editors may see', function (string $view): void {
    $hidden = [['title' => 'Drafted', 'editors_only' => true]];

    expect(trim(areaRelatedHtml(['clinical_conditions' => $hidden, 'clinical_services' => $hidden], $view)))->toBe('');
})->with(['clinical_expertise/related', 'clinical_resources/related']);

it('prints each section as the full-width section of the WordPress page', function (string $view, string $field, string $section, string $columns): void {
    $html = (string) preg_replace('/>\s+</', '><', areaRelatedHtml([$field => [['title' => 'Vein Care', 'url' => '/vein', ...areaProviders(1)[0]]]], $view));

    expect(trim($html))->toStartWith('<section class="uams-module '.$section)
        ->toContain('><div class="container-fluid"><div class="row">'.$columns.'<h2 class="module-title" ')
        ->and(substr_count($html, '<section'))->toBe(1);
})->with([
    'area, resources' => ['clinical_expertise/related', 'clinical_resources', 'stacked-image-text bg-auto" id="related-resources"', '<div class="col-12">'],
    'area, providers' => ['clinical_expertise/related', 'clinical_providers', 'bg-auto" id="providers"', '<div class="col-12">'],
    'area, locations' => ['clinical_expertise/related', 'clinical_locations', 'location-list bg-auto" id="locations"', '<div class="col-12">'],
    'area, related areas' => ['clinical_expertise/related', 'clinical_expertise_related', 'link-list link-list-layout-split bg-auto" id="related-expertise"', '<div class="col-12 col-md-6 heading"><div class="text-container">'],
    'area, news' => ['clinical_expertise/related', 'related_news', 'link-list link-list-layout-split bg-auto" id="related-news"', '<div class="col-12 col-md-6 heading"><div class="text-container">'],
    'resource, resources' => ['clinical_resources/related', 'clinical_resources', 'stacked-image-text bg-auto" id="related-resources"', '<div class="col-12">'],
    'resource, providers' => ['clinical_resources/related', 'clinical_providers', 'bg-auto" id="providers"', '<div class="col-12">'],
    'resource, locations' => ['clinical_resources/related', 'clinical_locations', 'location-list bg-auto" id="locations"', '<div class="col-12">'],
    'resource, areas' => ['clinical_resources/related', 'clinical_expertise', 'expertise-list bg-auto" id="expertise"', '<div class="col-12">'],
]);

it('lists more than four related resources beside the heading, each with its type and description', function (): void {
    $words = implode(' ', array_map(static fn (int $number): string => 'number'.$number, range(1, 30)));
    $resource = static fn (string $title, array $values): array => ['title' => $title, 'url' => '/'.$title, 'blueprint' => 'article', ...$values];
    $html = areaRelatedHtml(['intro' => 'The page intro', 'clinical_resources' => [
        $resource('one', ['title_short' => 'One & only', 'intro' => '<p>Short &amp; plain.</p>']),
        $resource('two', ['blueprint' => 'provider_spotlight', 'intro' => "<p>{$words}</p>"]),
        $resource('three', []), $resource('four', []), $resource('five', []),
    ]], 'clinical_resources/related');
    $html = (string) preg_replace('/>\s+</', '><', $html);

    expect($html)->toContain('<section class="uams-module link-list link-list-layout-split bg-auto" id="related-resources"')
        ->toContain('<div class="col-12 col-md-6 list"><ul><li class="item"><div class="text-container"><h3 class="h5"><a href="/one" aria-label="View Clinical Resource page for One &amp; only">One &amp; only</a><span class="subtitle"><span class="sr-only">(</span>Article<span class="sr-only">)</span></span></h3><p>Short &amp; plain.</p></div></li>')
        ->toContain('</span>Provider Spotlight<span')
        ->toContain('number23 …</p>')
        ->not->toContain('number24')
        ->not->toContain('The page intro')
        ->and(substr_count($html, '<li class="item">'))->toBe(5);
});

it('prints the sections after the article, and none on a provider spotlight', function (string $view, string $blueprint, bool $shown): void {
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);
    $html = areaRelatedHtml(['blueprint' => $blueprint, 'clinical_locations' => [['title' => 'East Clinic', 'url' => '/location/east']]], $view);
    [$article, $after] = explode('</article>', $html, 2) + [1 => ''];

    expect(str_contains($after, 'id="locations"'))->toBe($shown)
        ->and($article)->not->toContain('id="locations"');
})->with([
    'area' => ['clinical_expertise/show', 'clinical_expertise', true],
    'resource' => ['clinical_resources/show', 'article', true],
    'spotlight' => ['clinical_resources/show', 'provider_spotlight', false],
]);

it('prints the headings and jump links of the WordPress page, whatever the settings hold', function (): void {
    $entry = [['title' => 'One', 'url' => '/one']];
    $html = areaRelatedHtml([
        'uams_fad_settings' => FilledFadSettings::all(),
        'clinical_providers' => areaProviders(1),
        'clinical_locations' => $entry,
        'clinical_expertise_related' => $entry,
        'clinical_conditions' => $entry,
        'clinical_services' => $entry,
        'clinical_resources' => $entry,
    ]);

    preg_match_all('~data-jump-link="([^"]*)"><span class="title">([^<]*)</span>~', $html, $found);

    expect(array_combine($found[1], $found[2]))->toBe([
        'Resources' => 'Related Resources',
        'Conditions' => 'Related Conditions',
        'Treatments &amp; Procedures' => 'Related Medical Treatments and Procedures',
        'Providers' => 'Providers',
        'Locations' => 'Locations',
        'Related Areas' => 'Related Areas of Expertise',
    ])
        ->and($html)->not->toContain('Setting');
});

it('prints the headings and jump links of the WordPress resource page, whatever the settings hold', function (int $resources): void {
    $entry = [['title' => 'One', 'url' => '/one']];
    $html = areaRelatedHtml([
        'uams_fad_settings' => FilledFadSettings::all(),
        'clinical_resources' => array_fill(0, $resources, $entry[0]),
        'clinical_conditions' => $entry,
        'clinical_services' => $entry,
        'clinical_providers' => areaProviders(1),
        'clinical_locations' => $entry,
        'clinical_expertise' => $entry,
    ], 'clinical_resources/related');

    preg_match_all('~data-jump-link="([^"]*)"><span class="title">([^<]*)</span>~', $html, $found);

    expect(array_combine($found[1], $found[2]))->toBe([
        'Resources' => 'Related Resources',
        'Conditions' => 'Related Conditions',
        'Treatments &amp; Procedures' => 'Related Medical Treatments and Procedures',
        'Providers' => 'Related Providers',
        'Locations' => 'Related Locations',
        'Areas of Expertise' => 'Related Areas of Expertise',
    ])
        ->and($html)->not->toContain('Setting')
        // The notes on conditions and treatments are not on the WordPress page
        ->not->toContain('some of which may not be listed below');
})->with(['as cards' => [1], 'as a list' => [5]]);

it('words the button of a resource card by its type, and puts the type after the title', function (string $blueprint, string $button, string $type): void {
    $html = (string) preg_replace('/>\s+</', '><', (string) Antlers::parse('{{ partial:clinical_resources/card }}', [
        'title' => 'Vein Facts', 'url' => '/resource/vein', 'blueprint' => $blueprint,
    ], true));

    expect($html)
        ->toContain('<span itemprop="https://schema.org/name">Vein Facts</span><span class="subtitle"><span class="sr-only">(</span>'.$type.'<span class="sr-only">)</span></span></')
        ->toContain('aria-label="'.$button.', Vein Facts" data-itemtitle="Vein Facts">'.$button.'</a>');
})->with([
    ['article', 'Read the Article', 'Article'],
    ['infographic', 'View the Infographic', 'Infographic'],
    ['video', 'Watch the Video', 'Video'],
    ['document', 'Read the Document', 'Document'],
    ['provider_spotlight', 'Read the Q&amp;A', 'Provider Spotlight'],
    ['audio', 'View the Clinical Resource', 'Audio'],
]);

it('names the area of a card in the attributes the analytics reads', function (): void {
    $html = (string) Antlers::parse('{{ partial:clinical_expertise/card }}', [
        'title' => 'Vein <Care>', 'url' => '/expertise/vein', 'parent_expertise_name' => 'Heart', 'parent_expertise_url' => '/expertise/heart',
    ], true);

    preg_match_all('~data-categorytitle="([^"]*)" data-itemtitle="([^"]*)"~', $html, $found);

    expect($found[1])->toBe(['Name', 'Parent Name', 'View Area of Expertise'])
        ->and(array_unique($found[2]))->toHaveCount(1)
        ->and($html)->toContain('aria-label="View Area of Expertise page for ');
});
