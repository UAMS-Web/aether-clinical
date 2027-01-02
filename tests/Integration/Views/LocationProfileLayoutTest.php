<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\LabeledValue;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;
use UAMSWeb\Aether\Clinical\Tests\Support\FilledFadSettings;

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
    Collection::make('clinical_locations')->save();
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
    $html = (string) Antlers::parse("{{ partial:clinical_locations/{$partial} }}", ['title' => 'Heart Clinic', 'collection' => 'clinical_locations', 'url' => '/location/heart', ...$context], true);

    return (string) preg_replace('/\s+/', ' ', $html);
}

/**
 * The ids of saved, listed providers who all carry the `surgeon` title.
 *
 * @return list<string>
 */
function profileProviders(int $count): array
{
    $make = static function (string $collection, string $id, array $data): string {
        $entry = mustBe(Entry::class, EntryFacade::make(), 'an entry');
        $entry->collection($collection);
        $entry->id($id);
        $entry->slug($id);
        $entry->data($data);
        $entry->save();

        return $id;
    };
    $make('clinical_locations', 'clinic', ['title' => 'Clinic']);
    $make('clinical_specializations', 'surgeon', ['title' => 'Surgeon <i>']);

    return array_map(static fn (int $i): string => $make('people', "p{$i}", [
        'title' => sprintf('Person %02d', $i),
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => ['clinic'],
        'credentials' => ['md'],
        // aether-people computes this on a site; the test host registers no such computed field
        'searchable' => true,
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

    preg_match_all('/<h2\b[^>]*>(?:<span class="title">)?([^<]+)/', $html, $headings);

    expect($headings[1])->toBe([
        'Address', 'Contact Information', 'Hours Vary', 'After Hours',
        'About Heart Clinic', 'Parking Information', 'Appointment Information', 'Telemedicine Information',
    ])
        // The photos are beside the header text, before everything below the header
        ->and(strpos($html, 'class="single-image"'))->toBeGreaterThan((int) strpos($html, 'After Hours'))
        ->toBeLessThan((int) strpos($html, 'About Heart Clinic'));
});

it('prints its own main heading, once, and asks the site for none', function (): void {
    expect(substr_count(locationProfile([]), '<h1'))->toBe(1)
        ->and(locationProfile([]))->toContain('<h1 class="page-title">Heart Clinic');
});

it('shows areas of expertise and clinical resources as cards under their headings', function (): void {
    $html = locationProfile([
        'expertise' => [['title' => 'Cardiology', 'url' => '/expertise/cardiology']],
        'clinical_resources' => [['title' => 'Heart Tips', 'url' => '/resource/tips']],
    ]);

    expect($html)->toMatch('/<section [^>]*id="expertise"[^>]*>.*?<h2 [^>]*data-jump-link="Areas of Expertise"><span class="title">Areas of Expertise Represented at Heart Clinic<\/span><\/h2>.*?<article class="card expertise-card.*?<h3 class="card-title h5"><a href="\/expertise\/cardiology" itemprop="name"[^>]*>Cardiology<\/a><\/h3>/')
        ->toMatch('/<section [^>]*id="related-resources"[^>]*>.*?<h2 [^>]*data-jump-link="Resources"><span class="title">Resources Related to Heart Clinic<\/span><\/h2>.*?<div class="card-list">.*?Heart Tips/');
});

it('prints the headings and jump links of the WordPress page, whatever the settings hold', function (): void {
    // Saved before the collection has a blueprint of its own, which changes the clinic's default one
    $providers = profileProviders(1);

    // A location card shows an image, and a clinic within this one is a saved entry whose parent it is
    $images = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $images->disk('local');
    $images->save();

    $blueprint = Blueprint::make('location');
    $blueprint->setNamespace('collections.clinical_locations');
    $blueprint->save();

    $locations = mustBe(CollectionInstance::class, Collection::findByHandle('clinical_locations'), 'the locations');
    $locations->routes('location/{slug}');
    $locations->structureContents(['root' => false]);
    $locations->save();
    foreach (['heart' => 'Heart Clinic', 'suite' => 'Suite'] as $id => $title) {
        $location = mustBe(Entry::class, EntryFacade::make(), 'an entry');
        $location->collection('clinical_locations');
        $location->blueprint('location');
        $location->id($id);
        $location->slug($id);
        $location->data(['title' => $title]);
        $location->save();
    }
    $structure = mustBe(CollectionStructure::class, $locations->structure(), 'the structure');
    $tree = mustBe(CollectionTree::class, $structure->in('default'), 'the tree');
    $tree->tree([['entry' => 'heart', 'children' => [['entry' => 'suite']]]]);
    $tree->save();

    $entry = [['title' => 'One', 'url' => '/one']];
    $context = [
        'id' => 'heart',
        'physician_locations' => $providers,
        'listed_conditions' => $entry,
        'listed_treatments' => $entry,
        'expertise' => $entry,
        'clinical_resources' => $entry,
        'related_locations' => $entry,
    ];
    $html = locationProfile($context + ['uams_fad_settings' => FilledFadSettings::all()]);

    preg_match_all('~data-jump-link="([^"]*)"><span class="title">([^<]*)</span>~', $html, $found);

    expect(array_combine($found[1], $found[2]))->toBe([
        'Providers' => 'Providers at Heart Clinic',
        'Conditions' => 'Conditions Diagnosed or Treated at Heart Clinic',
        'Treatments &amp; Procedures' => 'Medical Treatments and Procedures Performed or Prescribed at Heart Clinic',
        'Areas of Expertise' => 'Areas of Expertise Represented at Heart Clinic',
        'Clinics Within This Location' => 'Additional Clinics Within Heart Clinic',
        'Resources' => 'Resources Related to Heart Clinic',
    ])
        ->and($html)->toContain('UAMS Health providers care for a broad range of conditions, some of which may not be listed below.')
        ->toContain('UAMS Health providers perform and prescribe a broad range of treatments and procedures, some of which may not be listed below.')
        ->not->toContain('Setting');
});

it('prints each list of cards in the section element of the WordPress page', function (string $id, array $context): void {
    /** @var array<string, mixed> $context */
    expect(locationProfile($context))->toMatch('/<section class="uams-module [^"]*bg-auto" id="'.$id.'"/');
})->with([
    'areas of expertise' => ['expertise', ['expertise' => [['title' => 'Cardiology']]]],
    'clinical resources' => ['related-resources', ['clinical_resources' => [['title' => 'Heart Tips']]]],
]);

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
        ->not->toContain('card-list')
        ->not->toContain('id="providers"');
});

it('shows a short provider list as cards with no filter or pager', function (): void {
    $html = locationProfile(['physician_locations' => profileProviders(2)], 'providers');

    expect($html)->toContain('<h2 class="module-title" id="location-providers-title" data-jump-link="Providers"><span class="title">Providers at Heart Clinic</span></h2>')
        ->toMatch('/<div class="card provider-card" data-fad-card.*<span class="name">Name 1, M\.D\.<\/span> <span class="subtitle">Surgeon &lt;i&gt;<\/span>.*Name 2, M\.D\./')
        ->not->toContain('Person 0')
        ->not->toContain('pagination')
        ->and(preg_match_all('/<a href="([^"]+)" class="btn btn-primary stretched-link"/', $html, $links))->toBe(2)
        ->and($links[1])->toBe(['/people/p1', '/people/p2']);
});

it('prints every provider of a long list, with the clinical title filter and Load All', function (): void {
    $html = locationProfile(['physician_locations' => profileProviders(13)], 'providers');

    expect(substr_count($html, 'class="card provider-card"'))->toBe(13)
        ->and($html)->not->toContain('card-locations')
        ->and($html)->toContain('x-data="fadFilter([\'specialty\'], \'provider\', \'providers\')"')
        ->toContain('<option value="">Any Clinical Title</option>')
        ->toContain('<option value="surgeon">Surgeon &lt;i&gt;</option>')
        ->toContain('value="Reset"')
        ->toContain('>Load All</button>')
        ->not->toContain('provider_region')
        ->not->toContain('pagination');
});

it('lists conditions and treatments in title order, without the Editors Only ones', function (): void {
    $html = locationProfile([
        'prepend_the' => true,
        'listed_conditions' => [['title' => 'Vertigo <b>'], ['title' => 'Asthma'], ['title' => 'Drafted', 'editors_only' => true]],
        'listed_treatments' => [['title' => 'Vaccines', 'url' => '/treatment/vaccines'], ['title' => 'Dialysis']],
    ]);

    expect($html)->toMatch('/<section class="uams-module conditions-treatments bg-auto" id="conditions".*?Asthma.*?Vertigo &lt;b&gt;.*?<section class="uams-module conditions-treatments bg-auto" id="treatments".*?href="\/treatment\/vaccines"/')
        // A name without an address is text, not a link to the location's own page
        ->toContain('<li>Dialysis</li>', '<li>Asthma</li>', '<li><a href="/treatment/vaccines" aria-label="Go to Treatment page for Vaccines" class="btn btn-outline-primary">Vaccines</a></li>')
        ->toContain('Conditions Diagnosed or Treated at the Heart Clinic</span>')
        ->not->toContain('Drafted');
});

it('shows no areas of expertise where a removal rule hides them', function (): void {
    $areas = ['expertise' => [['title' => 'Cardiology']]];

    expect(locationProfile($areas + ['hide_medical_ontology' => true]))->not->toContain('id="expertise"')
        ->and(locationProfile($areas + ['hide_medical_ontology' => false]))->toContain('id="expertise"');
});

it('shows no conditions or treatments section without one to list', function (): void {
    expect(locationProfile(['listed_conditions' => [['title' => 'Drafted', 'editors_only' => true]], 'listed_treatments' => []]))
        ->not->toContain('conditions-treatments');
});

it('names the parent under the main heading, with "the" when the parent takes it', function (bool $takesThe, string $expected): void {
    expect(locationProfile([
        'parent_location_name' => 'Heart Center',
        'parent_location_url' => '/location/heart-center',
        'parent_location_prepend_the' => $takesThe,
    ]))->toContain('<span class="subtitle"><span class="sr-only">(</span>Part of '.$expected.'<a href="/location/heart-center">Heart Center</a><span class="sr-only">)</span></span>');
})->with(['with it' => [true, 'the '], 'without it' => [false, '']]);

it('puts "the" before its name in every heading when the button group says so', function (bool $answer, string $name): void {
    // A button group gives its answer as a labeled value, not as a boolean
    $html = locationProfile([
        'prepend_the' => new LabeledValue($answer, $answer ? 'Yes' : 'No'),
        'about' => '<p>About us.</p>',
        'expertise' => [['title' => 'Cardiology']],
        'listed_conditions' => [['title' => 'Asthma']],
    ]);

    expect($html)->toContain("About {$name}</span>")
        ->toContain("Areas of Expertise Represented at {$name}</span>")
        ->toContain("Conditions Diagnosed or Treated at {$name}</span>");
})->with(['Yes' => [true, 'the Heart Clinic'], 'No' => [false, 'Heart Clinic']]);

it('escapes the label of the website button, and names it without one', function (): void {
    expect(locationProfile(['external_website_url' => 'https://example.com', 'external_website_label' => 'Our <b>site</b>']))
        ->toContain('data-categorytitle="External Link">Our &lt;b&gt;site&lt;/b&gt; <span')
        ->and(locationProfile(['external_website_url' => 'https://example.com']))->toContain('>Visit website <span');
});

it('escapes the introduction', function (): void {
    expect(locationProfile(['intro' => 'Lead <i>two</i>', 'about' => '<p>About us.</p>']))
        ->toContain('Lead &lt;i&gt;two&lt;/i&gt;');
});

it('does not print the short description, or make an About section for it', function (): void {
    expect(locationProfile(['short_desc' => 'Short text.', 'about' => '<p>About us.</p>']))
        ->toContain('About us.')
        ->not->toContain('Short text.')
        ->and(locationProfile(['short_desc' => 'Short text.']))
        ->not->toContain('id="description"');
});

it('shows no map of the location itself', function (): void {
    $html = locationProfile(['resolved_map' => ['lat' => 34.7487, 'lng' => -92.3197], 'resolved_street_address' => '1 Main St.']);

    expect($html)->toContain('1 Main St.')
        ->not->toContain('location-map')
        ->not->toContain('34.7487');
});

it('marks Affiliation and Prescription Information to be listed under About', function (bool $affiliated, string $prescription, array $under): void {
    $sections = $affiliated ? [['type' => 'affiliation', 'body' => 'Teaching network.']] : [];
    $html = locationProfile(['about' => '<p>About us.</p>', 'description_sections' => $sections, 'prescription_text' => $prescription], 'profile_overview');

    preg_match_all('/<h3 id="([^"]*)" data-jump-link-under="About">/', $html, $found);

    expect($found[1])->toBe($under)
        ->and($html)->toContain('data-jump-link="About"');
})->with([
    'both' => [true, 'Call ahead.', ['affiliation', 'prescription-info']],
    'an affiliation' => [true, '', ['affiliation']],
    'neither' => [false, '', []],
]);

it('does not reuse a stored card that lists locations, as on an area of expertise page', function (): void {
    $providers = profileProviders(1);
    $elsewhere = (string) Antlers::parse('{{ include:find_a_doc/provider_cards :providers="list" fad_facet="true" }}', ['list' => array_map(static fn (string $id): mixed => EntryFacade::find($id), $providers)], true);

    expect($elsewhere)->toContain('card-locations')
        ->and(locationProfile(['physician_locations' => $providers], 'providers'))->not->toContain('card-locations');
});
