<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\PageBuilder\Modifiers\LinkContactDetails;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;

/**
 * The listings and blocks that can hold an "Editors Only" page leave it out, for every reader.
 *
 * Only the location and area of expertise content pages carry the switch, so each surface here is
 * one that lists those collections without narrowing to a blueprint, or renders a picked list.
 *
 * @command  vendor/bin/pest tests/Integration/Views/EditorsOnlyListingsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    // The rendering stand-ins come first, so the wrappers print their slots and the blocks show their lists
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    // Behind the stand-ins, the page builder's own views supply the footer link partial and its button
    app('view')->addLocation(dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    // The page builder's block header passes its description through this
    app('statamic.modifiers')->put('link_contact_details', LinkContactDetails::class);

    foreach (['clinical_locations', 'clinical_expertise'] as $handle) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->save();
    }

    // The containers the listed entries' image fields name
    foreach (['images', 'portraits'] as $handle) {
        config()->set('filesystems.disks.editors-only-'.$handle, ['driver' => 'local', 'root' => editorsOnlyDirectory().'/'.$handle, 'url' => '/'.$handle]);
        $container = mustBe(AssetContainerInstance::class, AssetContainer::make($handle), 'the asset container');
        $container->disk('editors-only-'.$handle);
        $container->save();
    }

    // aether-people's own fieldtype, which the person blueprint uses
    PersonName::register();

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }

    foreach (['clinical_locations', 'clinical_expertise'] as $collection) {
        editorsOnlyEntry($collection, 'open-page', 'Open Page', false);
        editorsOnlyEntry($collection, 'staff-page', 'Staff Page', true);
    }
});

afterEach(function (): void {
    app('files')->deleteDirectory(editorsOnlyDirectory());
});

/**
 * This worker's directory for the containers' disks.
 */
function editorsOnlyDirectory(): string
{
    static $directory = null;

    return $directory ??= sys_get_temp_dir().'/aether-clinical-editors-only-'.uniqid();
}

/**
 * A saved, published entry whose slug is prefixed with its collection.
 */
function editorsOnlyEntry(string $collection, string $slug, string $title, bool $editorsOnly): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->id($collection.'-'.$slug);
    $entry->slug($collection.'-'.$slug);
    $entry->data(['title' => $title, 'editors_only' => $editorsOnly]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Save one public and one Editors Only provider, both eligible and searchable.
 */
function editorsOnlySeedProviders(): void
{
    /** @var Collection $people */
    $people = CollectionFacade::make('people');
    $people->save();

    foreach (['Open' => false, 'Staff' => true] as $name => $editorsOnly) {
        $person = editorsOnlyEntry('people', strtolower($name).'-person', $name.' Person', $editorsOnly);
        $person->merge([
            'uams_worker_query' => true,
            'uams_worker_subtype' => 'employee',
            'uams_employee_subtype' => 'regular',
            'trainee_type' => 'none',
            'clinical_role_query' => true,
            'direct_patient_care_query' => true,
            'clinical_locations' => ['clinical_locations-open-page'],
            'credentials' => ['md'],
            // aether-people computes this on a site; the test host registers no such computed field
            'searchable' => true,
        ]);
        $person->saveQuietly();
    }
}

/**
 * Render a partial of the add-on.
 *
 * @param  array<string, mixed>  $context
 */
function editorsOnlyRender(string $template, array $context = []): string
{
    return (string) Antlers::parse($template, $context, true);
}

it('leaves an Editors Only page out of the location and area filter options', function (string $template, string $collection): void {
    $html = editorsOnlyRender($template);

    expect($html)->toContain('value="'.$collection.'-open-page"')
        ->and($html)->not->toContain('value="'.$collection.'-staff-page"');
})->with([
    'provider directory, areas' => ['{{ partial:people/provider/directory_filters }}', 'clinical_expertise'],
    'provider directory, locations' => ['{{ partial:people/provider/directory_filters }}', 'clinical_locations'],
    'block filter, areas' => ['{{ partial:page_builder/components/block_fad_filter fad_filter_collection="people" }}', 'clinical_expertise'],
]);

it('leaves an Editors Only page out of the Locations List block and the locations archive', function (string $template): void {
    $html = editorsOnlyRender($template, [
        'block_heading' => 'Our locations',
        'block_description' => 'Where to find us',
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
    ]);

    expect($html)->toContain('Open Page')
        ->and($html)->not->toContain('Staff Page');
})->with([
    'block' => ['{{ partial:page_builder/uamsweb_block_fad_locations }}'],
    'archive' => ['{{ partial:clinical_locations/listing }}'],
]);

it('leaves a picked Editors Only page out of the Areas of Expertise block, whatever the hosting page is', function (bool $hostIsEditorsOnly): void {
    $html = editorsOnlyRender('{{ partial:page_builder/uamsweb_block_fad_expertise }}', [
        'block_heading' => 'Our care',
        'block_description' => 'What we treat',
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
        'editors_only' => $hostIsEditorsOnly,
        'expertise' => [
            ['id' => 'open', 'title' => 'Open Page'],
            ['id' => 'staff', 'title' => 'Staff Page', 'editors_only' => true],
        ],
    ]);

    expect($html)->toContain('Open Page')
        ->and($html)->not->toContain('Staff Page');
})->with(['on a public page' => [false], 'on an Editors Only page' => [true]]);

it('leaves an Editors Only provider out of the provider directory and the Providers block', function (string $template): void {
    editorsOnlySeedProviders();

    $html = editorsOnlyRender($template, [
        'block_heading' => 'Our providers',
        'block_description' => 'Who cares for you',
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
    ]);

    // One provider: the public one. The other is eligible and searchable, and only the switch keeps it out
    expect(preg_match_all('/<div class="card provider-card"|<div class="item">/', $html))->toBe(1);
})->with([
    'directory' => ['{{ partial:people/provider/listing }}'],
    'block' => ['{{ partial:page_builder/uamsweb_block_fad_providers }}'],
]);

it('renders the Providers and Locations blocks when the editor leaves the description empty', function (string $template, string $card, mixed $description): void {
    editorsOnlySeedProviders();

    $html = editorsOnlyRender($template, [
        'block_heading' => 'Our block',
        'block_description' => $description,
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
    ]);

    expect($html)->toContain($card);
})->with([
    'providers, no description' => ['{{ partial:page_builder/uamsweb_block_fad_providers }}', '<div class="card provider-card"', null],
    'providers, empty description' => ['{{ partial:page_builder/uamsweb_block_fad_providers }}', '<div class="card provider-card"', ''],
    'providers, a description' => ['{{ partial:page_builder/uamsweb_block_fad_providers }}', '<div class="card provider-card"', 'Who cares for you'],
    'locations, no description' => ['{{ partial:page_builder/uamsweb_block_fad_locations }}', 'Open Page', null],
    'locations, empty description' => ['{{ partial:page_builder/uamsweb_block_fad_locations }}', 'Open Page', ''],
    'locations, a description' => ['{{ partial:page_builder/uamsweb_block_fad_locations }}', 'Open Page', 'Where to find us'],
]);

it('still leaves a block out when its heading is missing, so the gate dropped only the description', function (string $template, string $card): void {
    editorsOnlySeedProviders();

    $html = editorsOnlyRender($template, [
        'block_heading' => null,
        'block_description' => 'A description alone is not enough',
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
    ]);

    expect($html)->not->toContain($card);
})->with([
    'providers' => ['{{ partial:page_builder/uamsweb_block_fad_providers }}', '<div class="card provider-card"'],
    'locations' => ['{{ partial:page_builder/uamsweb_block_fad_locations }}', 'Open Page'],
]);

it('prints no description element from the shared block header when the description is empty', function (mixed $description, bool $expectsElement): void {
    $header = (string) file_get_contents(dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views/page_builder/components/_block_header.antlers.html');

    $html = editorsOnlyRender($header, [
        'heading' => 'Providers',
        'description' => $description,
        'block' => ['hide_block_heading' => false],
    ]);

    expect($html)->toContain('>Providers<')
        ->and(str_contains($html, 'module-description'))->toBe($expectsElement);
})->with([
    'no description' => [null, false],
    'empty description' => ['', false],
    'a description' => ['Who cares for you', true],
]);

it('renders the Areas of Expertise and Clinical Resources blocks when the editor leaves the description empty', function (string $template, string $marker, mixed $description): void {
    $html = editorsOnlyRender($template, [
        'block_heading' => 'Our block',
        'block_description' => $description,
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
        'expertise' => [['title' => 'Open Page']],
    ]);

    expect($html)->toContain($marker);
})->with([
    'expertise, no description' => ['{{ partial:page_builder/uamsweb_block_fad_expertise }}', 'Open Page', null],
    'expertise, empty description' => ['{{ partial:page_builder/uamsweb_block_fad_expertise }}', 'Open Page', ''],
    'expertise, a description' => ['{{ partial:page_builder/uamsweb_block_fad_expertise }}', 'Open Page', 'What we treat'],
    'clinical resources, no description' => ['{{ partial:page_builder/uamsweb_block_fad_clinical_resources }}', 'clinical-resource-list', null],
    'clinical resources, empty description' => ['{{ partial:page_builder/uamsweb_block_fad_clinical_resources }}', 'clinical-resource-list', ''],
    'clinical resources, a description' => ['{{ partial:page_builder/uamsweb_block_fad_clinical_resources }}', 'clinical-resource-list', 'What to read'],
]);

it('still leaves the Areas of Expertise and Clinical Resources blocks out when the heading is missing', function (string $template, string $marker): void {
    $html = editorsOnlyRender($template, [
        'block_heading' => null,
        'block_description' => 'A description alone is not enough',
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
        'expertise' => [['title' => 'Open Page']],
    ]);

    expect($html)->not->toContain($marker);
})->with([
    'expertise' => ['{{ partial:page_builder/uamsweb_block_fad_expertise }}', 'Open Page'],
    'clinical resources' => ['{{ partial:page_builder/uamsweb_block_fad_clinical_resources }}', 'clinical-resource-list'],
]);

/**
 * Render a Find-a-Doc block over the seeded content, with the settings that decide whether it shows.
 *
 * @param  array<string, mixed>  $settings  Merged over a heading and a background; an omitted key stays unset.
 */
function fadBlockRender(string $block, array $settings): string
{
    editorsOnlySeedProviders();

    /** @var Collection $resources */
    $resources = CollectionFacade::make('clinical_resources');
    $resources->save();

    return editorsOnlyRender('{{ partial:page_builder/uamsweb_block_fad_'.$block.' }}', array_merge([
        'block_heading' => 'Our block',
        'background_color' => 'bg-white',
        'expertise' => [['title' => 'Open Page']],
    ], $settings));
}

dataset('find-a-doc blocks', [
    'areas of expertise' => ['expertise', 'Open Page'],
    'clinical resources' => ['clinical_resources', 'No clinical resources found.'],
    'locations' => ['locations', 'Open Page'],
    'providers' => ['providers', '<div class="card provider-card"'],
]);

it('renders a Find-a-Doc block when its link switch is off or unset', function (string $block, string $content, ?bool $switch): void {
    $html = fadBlockRender($block, $switch === null ? [] : ['more_query' => $switch]);

    expect($html)->toContain($content)
        ->and($html)->not->toContain('/footer-link');
})->with('find-a-doc blocks')->with([
    'off' => [false],
    'unset' => [null],
]);

it('prints the footer heading and link once when a Find-a-Doc block has its link switch on', function (string $block, string $content): void {
    $html = fadBlockRender($block, ['more_query' => true, 'more_heading' => 'More', 'more_button_text' => 'All', 'more_button_url' => '/footer-link']);

    expect($html)->toContain($content)
        ->and(substr_count($html, 'href="/footer-link"'))->toBe(1)
        ->and(substr_count($html, '<p class="lead">More</p>'))->toBe(1);
})->with('find-a-doc blocks');

it('leaves a Find-a-Doc block out when its link switch is on and part of the link is missing', function (string $block, string $content, string $missing): void {
    $settings = ['more_query' => true, 'more_heading' => 'More', 'more_button_text' => 'All', 'more_button_url' => '/footer-link'];
    unset($settings[$missing]);

    $html = fadBlockRender($block, $settings);

    expect($html)->not->toContain($content);
})->with('find-a-doc blocks')->with(['more_heading', 'more_button_text', 'more_button_url']);

it('gives each card its coordinates only on the list of every match, for the sort by distance', function (): void {
    foreach (range(1, 12) as $number) {
        editorsOnlyEntry('clinical_locations', sprintf('more-%02d', $number), sprintf('More %02d', $number), false);
    }
    $near = mustBe(Entry::class, EntryFacade::find('clinical_locations-open-page'), 'the open location');
    $near->set('map', ['lat' => 34.7465, 'lng' => -92.2896]);
    $near->saveQuietly();

    $paged = editorsOnlyRender('{{ partial:clinical_locations/listing }}');

    expect($paged)->toContain('data-locations-distance data-archive=', 'locations-distance.js', 'Page 1 of 2')
        ->not->toContain('data-lat');

    $all = editorsOnlyRender('{{ partial:clinical_locations/listing }}', ['get' => ['list' => 'all']]);

    expect($all)->toContain('data-lat="34.7465" data-lng="-92.2896"', 'Open Page', 'More 12')
        ->not->toContain('Page 1 of', 'Staff Page')
        ->and(substr_count($all, 'class="item d-flex mw-100"'))->toBe(13)
        // A location with no coordinates carries none, and the script lists it last
        ->and(substr_count($all, 'data-lat='))->toBe(1);

    // The script reads the cards and the count from inside one region, the list it replaces
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?>'.$all);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);
    $region = '//*[@data-locations-results]//';
    $class = static fn (string $name): string => "*[contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')]";

    $count = static function (string $path) use ($xpath): int {
        $found = $xpath->query($path);

        return $found === false ? 0 : $found->length;
    };

    expect($count($region.$class('card-list').'/'.$class('item')))->toBe(13)
        ->and($count($region.$class('locations-result-count')))->toBe(1);
});
