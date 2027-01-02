<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Value;
use Statamic\Query\StatusQueryBuilder;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\PageBuilder\Tags\PageBuilderBlockAutoId;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;
use UAMSWeb\Aether\People\Scopes\RecognitionListMembership;
use UAMSWeb\Aether\People\Tags\PeopleLensUrl;

/**
 * The Find-a-Doc locations and providers blocks list what the editor chose (UAMS-Web/aether-clinical#276).
 *
 * Both blocks are rendered over saved entries. The choices combine as they do in the WordPress blocks: the
 * entries picked by name are always in, the other choices are filters that an entry must all pass, a
 * filter holds any of its values, and a block with no choice lists what it listed before.
 *
 * Four locations and four providers carry the data the choices read (a provider needs a location to be eligible, so Dogwood's provider has the one
 * location that carries nothing else):
 *
 * | Location | Type     | Region | Expertise | Provider | Location | Expertise |
 * | -------- | -------- | ------ | --------- | -------- | -------- | --------- |
 * | Alder    | clinic   | north  | exp-heart | Pat Ash  | Alder    | exp-heart |
 * | Birch    | clinic   | south  | exp-heart | Pat Birch| Birch    | exp-heart |
 * | Cedar    | hospital | north  | exp-bone  | Pat Cedar| Cedar    | exp-bone  |
 * | Dogwood  | none     | none   | none      | Pat Dogwood | Dogwood | none    |
 *
 * @command  vendor/bin/pest tests/Integration/Views/FadBlocksHonorChoicesTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('view')->addLocation(dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);

    foreach (['clinical_locations', 'clinical_expertise', 'people'] as $handle) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->save();
    }

    foreach (['images', 'portraits'] as $handle) {
        config()->set('filesystems.disks.fad-choices-'.$handle, ['driver' => 'local', 'root' => fadChoicesDirectory().'/'.$handle, 'url' => '/'.$handle]);
        $container = mustBe(AssetContainerInstance::class, AssetContainer::make($handle), 'the asset container');
        $container->disk('fad-choices-'.$handle);
        $container->save();
    }

    PersonName::register();

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }

    // Stored as a term field stores them: the slug, and in one place the `taxonomy::slug` reference
    fadChoicesLocation('alder', 'Alder', ['location_types' => ['clinic'], 'regions' => ['north'], 'expertise' => ['exp-heart']]);
    fadChoicesLocation('birch', 'Birch', ['location_types' => ['clinic'], 'regions' => ['south'], 'expertise' => ['exp-heart']]);
    fadChoicesLocation('cedar', 'Cedar', ['location_types' => ['location_types::hospital'], 'regions' => ['regions::north'], 'expertise' => ['exp-bone']]);
    fadChoicesLocation('dogwood', 'Dogwood', []);

    fadChoicesProvider('ash', 'Pat Ash', ['alder'], ['exp-heart']);
    fadChoicesProvider('birch', 'Pat Birch', ['birch'], ['exp-heart']);
    fadChoicesProvider('cedar', 'Pat Cedar', ['cedar'], ['exp-bone']);
    fadChoicesProvider('dogwood', 'Pat Dogwood', ['dogwood'], []);
});

afterEach(function (): void {
    app('files')->deleteDirectory(fadChoicesDirectory());
});

/**
 * This worker's directory for the containers' disks.
 */
function fadChoicesDirectory(): string
{
    static $directory = null;

    return $directory ??= sys_get_temp_dir().'/aether-clinical-fad-choices-'.uniqid();
}

/**
 * A saved, published location.
 *
 * @param  array<string, mixed>  $data
 */
function fadChoicesLocation(string $slug, string $title, array $data): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('clinical_locations');
    $entry->id('location-'.$slug);
    $entry->slug($slug);
    $entry->data(array_merge(['title' => $title, 'editors_only' => false], $data));
    $entry->saveQuietly();

    return $entry;
}

/**
 * A saved, published provider that is eligible and searchable.
 *
 * @param  list<string>  $locations  The slugs of the locations the provider sees patients at.
 * @param  list<string>  $expertise
 */
function fadChoicesProvider(string $slug, string $title, array $locations, array $expertise): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('people');
    $entry->id('person-'.$slug);
    $entry->slug($slug);
    $entry->data([
        'title' => $title,
        // aether-people computes the name the cards print; the test host registers no such computed field
        'display_name_full_with_clinical_credentials' => ['text' => $title],
        'editors_only' => false,
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => array_map(static fn (string $location): string => 'location-'.$location, $locations),
        'expertise' => $expertise,
        'credentials' => ['md'],
        // aether-people computes this on a site; the test host registers no such computed field
        'searchable' => true,
    ]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The shape a relationship or terms field hands the template: a list of items, each with an `id`.
 *
 * @param  list<string>  $ids
 * @return list<array{id: string}>
 */
function fadChoicesItems(array $ids): array
{
    return array_map(static fn (string $id): array => ['id' => $id], $ids);
}

/**
 * Render a block with the editor's choices, and name the entries it lists, in the listing's own order.
 *
 * @param  array<array-key, mixed>  $choices  The block's choice fields, as lists of ids.
 * @param  list<string>  $names  Every entry the fixture holds; the ones in the output are returned.
 * @return list<string>
 */
function fadChoicesListed(string $block, array $choices, array $names, string $layout = 'cards'): array
{
    $context = [
        'block_heading' => 'The block',
        'block_description' => 'What the editor chose',
        'background_color' => 'bg-white',
        'layout' => $layout,
        'table_columns' => [],
        'table_paginate' => false,
        'more_query' => false,
    ];

    foreach ($choices as $handle => $ids) {
        $context[(string) $handle] = fadChoicesItems(array_values(array_map(static fn (mixed $id): string => is_string($id) ? $id : '', (array) $ids)));
    }

    $html = (string) Antlers::parse('{{ partial:page_builder/'.$block.' }}', $context, true);

    return array_values(array_filter($names, static fn (string $name): bool => str_contains($html, $name)));
}

const FAD_CHOICES_LOCATIONS = ['Alder', 'Birch', 'Cedar', 'Dogwood'];

const FAD_CHOICES_PROVIDERS = ['Pat Ash', 'Pat Birch', 'Pat Cedar', 'Pat Dogwood'];

it('puts the providers in order of last name, whatever their titles say', function (string $layout): void {
    // Title, last name and first name; the last two share both and are told apart by the title
    $people = [
        'ash' => ['Pat Ash', 'Yarrow', 'Pat'],
        'birch' => ['Pat Birch', 'Birch', 'Sam'],
        'cedar' => ['Pat Cedar', 'Birch', 'Pat'],
        'dogwood' => ['Pat Dogwood', 'Birch', 'Pat'],
    ];
    foreach ($people as $slug => [, $last, $first]) {
        $person = mustBe(Entry::class, EntryFacade::find('person-'.$slug), 'the provider');
        $person->set('person_name', ['last_name' => ['text' => $last], 'first_name' => ['text' => $first]]);
        $person->saveQuietly();
    }

    $html = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_fad_providers }}', [
        'block_heading' => 'The block', 'background_color' => 'bg-white', 'layout' => $layout,
        'table_columns' => [], 'table_paginate' => false, 'more_query' => false,
    ], true);

    $places = [];
    foreach ($people as [$title]) {
        $places[$title] = strpos($html, $title);
    }
    asort($places);

    expect($places)->not->toContain(false)
        ->and(array_keys($places))->toBe(['Pat Cedar', 'Pat Dogwood', 'Pat Birch', 'Pat Ash']);
})->with(['cards' => ['cards'], 'table' => ['table']]);

it('lists every location when the block names no choice', function (string $layout): void {
    expect(fadChoicesListed('uamsweb_block_fad_locations', [], FAD_CHOICES_LOCATIONS, $layout))->toBe(FAD_CHOICES_LOCATIONS);
})->with(['cards' => ['cards'], 'table' => ['table']]);

it('shows a chosen location that is kept out of the locations list', function (string $layout): void {
    // The setting is about the list: WordPress's block shows such a location too
    fadChoicesLocation('elm', 'Elm', ['location_types' => ['clinic'], 'hidden_query' => true]);

    expect(fadChoicesListed('uamsweb_block_fad_locations', ['location_types' => ['location_types::clinic']], [...FAD_CHOICES_LOCATIONS, 'Elm'], $layout))
        ->toBe(['Alder', 'Birch', 'Elm']);
})->with(['cards' => ['cards'], 'table' => ['table']]);

it('lists the locations the locations block selects', function (array $choices, array $expected, string $layout): void {
    expect(fadChoicesListed('uamsweb_block_fad_locations', $choices, FAD_CHOICES_LOCATIONS, $layout))->toBe($expected);
})->with(function (): Generator {
    foreach (['cards', 'table'] as $layout) {
        yield "$layout, chosen locations" => [['clinical_locations' => ['location-alder', 'location-dogwood']], ['Alder', 'Dogwood'], $layout];
        yield "$layout, a location type" => [['location_types' => ['location_types::clinic']], ['Alder', 'Birch'], $layout];
        yield "$layout, a type stored with its taxonomy" => [['location_types' => ['location_types::hospital']], ['Cedar'], $layout];
        yield "$layout, either of two types" => [['location_types' => ['location_types::clinic', 'location_types::hospital']], ['Alder', 'Birch', 'Cedar'], $layout];
        yield "$layout, a region" => [['regions' => ['regions::north']], ['Alder', 'Cedar'], $layout];
        yield "$layout, an area of expertise" => [['expertise' => ['exp-bone']], ['Cedar'], $layout];
        yield "$layout, a type and a region" => [['location_types' => ['location_types::clinic'], 'regions' => ['regions::north']], ['Alder'], $layout];
        yield "$layout, a filter and a chosen location" => [['location_types' => ['location_types::hospital'], 'clinical_locations' => ['location-dogwood']], ['Cedar', 'Dogwood'], $layout];
        yield "$layout, a filter that selects nothing" => [['regions' => ['regions::nowhere']], [], $layout];
        yield "$layout, a filter that selects nothing and a chosen location" => [['regions' => ['regions::nowhere'], 'clinical_locations' => ['location-birch']], ['Birch'], $layout];
    }
});

it('selects a location by the region it takes from its parent or its building', function (array $choices, array $expected, string $layout): void {
    /** @var Collection $buildings */
    $buildings = CollectionFacade::make('points_of_interest');
    $buildings->save();

    /** @var Entry $tower */
    $tower = EntryFacade::make();
    $tower->collection('points_of_interest');
    $tower->id('tower');
    $tower->slug('tower');
    $tower->data(['title' => 'Tower', 'regions' => ['north']]);
    $tower->saveQuietly();

    // Elm and Fir are inside Alder (north), and Fir stores a region that does not apply. Gum is in the building
    fadChoicesLocation('elm', 'Elm', ['location_types' => ['clinic']]);
    fadChoicesLocation('fir', 'Fir', ['location_types' => ['hospital'], 'regions' => ['south']]);
    fadChoicesLocation('gum', 'Gum', ['facility_query' => true, 'facility' => ['tower'], 'regions' => ['south']]);

    foreach (['alder', 'elm', 'fir', 'gum'] as $slug) {
        $entry = mustBe(Entry::class, EntryFacade::find('location-'.$slug), $slug);
        $entry->blueprint('location');
        $entry->saveQuietly();
    }

    $collection = mustBe(Collection::class, CollectionFacade::findByHandle('clinical_locations'), 'the locations');
    $collection->structureContents(['root' => false]);
    $collection->save();

    $tree = mustBe(CollectionTree::class, mustBe(CollectionStructure::class, $collection->structure(), 'the structure')->in('default'), 'the tree');
    $tree->tree([
        ['entry' => 'location-alder', 'children' => [['entry' => 'location-elm'], ['entry' => 'location-fir']]],
        ['entry' => 'location-birch'], ['entry' => 'location-cedar'], ['entry' => 'location-dogwood'], ['entry' => 'location-gum'],
    ]);
    $tree->saveQuietly();
    Blink::flush();

    expect(fadChoicesListed('uamsweb_block_fad_locations', $choices, [...FAD_CHOICES_LOCATIONS, 'Elm', 'Fir', 'Gum'], $layout))->toBe($expected);
})->with(function (): Generator {
    foreach (['cards', 'table'] as $layout) {
        yield "$layout, the region they take" => [['regions' => ['regions::north']], ['Alder', 'Cedar', 'Elm', 'Fir', 'Gum'], $layout];
        yield "$layout, the region they only store" => [['regions' => ['regions::south']], ['Birch'], $layout];
        yield "$layout, a region and a type" => [['regions' => ['regions::north'], 'location_types' => ['location_types::clinic']], ['Alder', 'Elm'], $layout];
        yield "$layout, a region and a chosen location" => [['regions' => ['regions::south'], 'clinical_locations' => ['location-gum']], ['Birch', 'Gum'], $layout];
    }
});

/**
 * Render the Locations block with reader filtering on or off.
 *
 * @param  array<string, mixed>  $settings  The block's own fields.
 */
function fadChoicesFilterBlock(array $settings = []): string
{
    return (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_fad_locations }}', array_merge([
        'id' => 'where',
        'block_heading' => 'The block',
        'background_color' => 'bg-white',
        'more_query' => false,
        'enable_filtering' => true,
    ], $settings), true);
}

/**
 * The facet attributes of each location card, keyed by the location's id.
 *
 * @return array<string, array{types: string, region: string}>
 */
function fadChoicesFacets(string $html): array
{
    preg_match_all('/data-id="([^"]*)" data-fad-card data-location_type="([^"]*)" data-region="([^"]*)"/', $html, $cards, PREG_SET_ORDER);

    $facets = [];
    foreach ($cards as [, $id, $types, $region]) {
        $facets[$id] = ['types' => $types, 'region' => $region];
    }

    return $facets;
}

describe('reader filtering on the locations block (UAMS-Web/uams-statamic#140)', function (): void {
    beforeEach(function (): void {
        // The page builder's tag that gives the block its id, which this test host does not register
        app('statamic.tags')->put('page_builder_block_auto_id', PageBuilderBlockAutoId::class);

        // Save the terms the locations name, so that they have a slug and a menu option
        foreach (['location_types' => ['clinic', 'hospital'], 'regions' => ['north', 'south']] as $taxonomy => $slugs) {
            foreach ($slugs as $slug) {
                /** @var Statamic\Taxonomies\Term $term */
                $term = Term::make();
                $term->taxonomy($taxonomy);
                $term->slug($slug);
                $term->dataForLocale($term->defaultLocale(), ['title' => ucfirst($slug)]);
                $term->saveQuietly();
            }
        }

        // Store Cedar's terms as the Control Panel does, because the prefixed form names no term a card can read
        fadChoicesLocation('cedar', 'Cedar', ['location_types' => ['hospital'], 'regions' => ['north'], 'expertise' => ['exp-bone']]);
    });

    it('adds nothing while the switch is off or was never saved', function (mixed $switch): void {
        $html = fadChoicesFilterBlock(['enable_filtering' => $switch]);

        expect($html)->toContain('data-id="location-alder"')
            ->and($html)->not->toContain('data-fad-card')
            ->and($html)->not->toContain('fadFilter')
            ->and($html)->not->toContain('<select')
            ->and($html)->not->toContain('No locations match');
    })->with(['off' => [false], 'never saved' => [null]]);

    it('shows the two archive menus, the no-match message and the count announcement when it is on', function (): void {
        $html = fadChoicesFilterBlock();

        expect($html)->toContain("x-data=\"fadFilter(['location_type', 'region'], 'location', 'locations')\"")
            ->and($html)->toContain('data-fad-namespace="module-where"')
            ->and(preg_match_all('/<select[^>]*data-fad-facet="([^"]*)" x-model="filters\.\1"/', $html, $menus))->toBe(2)
            ->and($menus[1])->toBe(['location_type', 'region'])
            ->and($html)->toContain('id="module-where-location_type"')
            ->and($html)->toContain('<option value="clinic">')
            ->and($html)->toContain('<option value="north">')
            ->and($html)->toContain('No locations match the selected filters.')
            ->and($html)->toContain('x-text="announcement"');
    });

    it('gives each card its own types and region, not the choices of the block', function (): void {
        // Choose a type for the block and pick a location that has none, so a value leaking from the block would show
        $html = fadChoicesFilterBlock([
            'location_types' => fadChoicesItems(['location_types::clinic']),
            'clinical_locations' => fadChoicesItems(['location-cedar', 'location-dogwood']),
        ]);

        expect(fadChoicesFacets($html))->toBe([
            'location-alder' => ['types' => 'clinic', 'region' => 'north'],
            'location-birch' => ['types' => 'clinic', 'region' => 'south'],
            'location-cedar' => ['types' => 'hospital', 'region' => 'north'],
            'location-dogwood' => ['types' => '', 'region' => ''],
        ]);
    });

    it('lists every location whether it is on or off', function (): void {
        // Add twelve to the four the fixture holds
        foreach (range(1, 12) as $number) {
            fadChoicesLocation('extra-'.$number, 'Extra '.$number, []);
        }

        expect(substr_count(fadChoicesFilterBlock(), 'data-id="location-'))->toBe(16)
            ->and($html = fadChoicesFilterBlock(['enable_filtering' => false]))->not->toContain('locations-pagination')
            ->and(substr_count($html, 'data-id="location-'))->toBe(16);
    });

    it('shows cards when a table layout was saved before the switch was turned on', function (): void {
        $html = fadChoicesFilterBlock(['layout' => 'table', 'table_columns' => []]);

        expect($html)->not->toContain('<table')
            ->and(fadChoicesFacets($html))->toHaveCount(4);
    });

    it('shows no menus when there is no location to list', function (): void {
        foreach (['alder', 'birch', 'cedar', 'dogwood'] as $slug) {
            fadChoicesSwitch('location-'.$slug, published: false, editorsOnly: false);
        }

        $html = fadChoicesFilterBlock();

        expect($html)->toContain('No locations found.')
            ->and($html)->not->toContain('<select');
    });
});

it('lists every provider when the block names no choice', function (string $layout): void {
    expect(fadChoicesListed('uamsweb_block_fad_providers', [], FAD_CHOICES_PROVIDERS, $layout))->toBe(FAD_CHOICES_PROVIDERS);
})->with(['cards' => ['cards'], 'table' => ['table']]);

it('lists the providers in the groups the providers block selects', function (array $choices, array $expected, string $layout): void {
    // Two providers who share a group and no location, region or area of expertise, one of them in a second group
    foreach (['person-ash' => ['group-therapy', 'group-spine'], 'person-cedar' => ['group-therapy'], 'person-birch' => ['group-sleep']] as $id => $groups) {
        $person = mustBe(Entry::class, EntryFacade::find($id), 'the provider');
        $person->set('people_groups', $groups);
        $person->saveQuietly();
    }

    expect(fadChoicesListed('uamsweb_block_fad_providers', $choices, FAD_CHOICES_PROVIDERS, $layout))->toBe($expected);
})->with(function (): Generator {
    foreach (['cards', 'table'] as $layout) {
        yield "$layout, no group" => [[], FAD_CHOICES_PROVIDERS, $layout];
        yield "$layout, a group" => [['people_groups' => ['group-therapy']], ['Pat Ash', 'Pat Cedar'], $layout];
        yield "$layout, either of two groups" => [['people_groups' => ['group-spine', 'group-sleep']], ['Pat Ash', 'Pat Birch'], $layout];
        yield "$layout, a group and an area of expertise" => [['people_groups' => ['group-therapy'], 'expertise' => ['exp-bone']], ['Pat Cedar'], $layout];
        yield "$layout, a group and a chosen provider" => [['people_groups' => ['group-sleep'], 'providers' => ['person-dogwood']], ['Pat Birch', 'Pat Dogwood'], $layout];
        yield "$layout, a group with nobody in it" => [['people_groups' => ['group-empty']], [], $layout];
    }
});

it('reads a choice kept on the main site from a page on another site', function (string $handle): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);

    /** @var Collection $collection */
    $collection = CollectionFacade::make($handle);
    $collection->save();

    // The entry has a version on the main site only
    /** @var Entry $choice */
    $choice = EntryFacade::make();
    $choice->collection($handle);
    $choice->locale('default');
    $choice->id('choice-main-site');
    $choice->slug('main-site');
    $choice->data(['title' => 'Main site']);
    $choice->saveQuietly();

    /** @var Entry $page */
    $page = EntryFacade::make();
    $page->collection('people');
    $page->locale('health');

    // Read the field as the block ships it
    /** @var array{fields: list<array{handle?: string, field?: mixed}>} $fieldset */
    $fieldset = Yaml::parseFile(servedResourcePath('fieldsets/uamsweb_block_fad_providers.yaml'));
    /** @var array<string, mixed> $config */
    $config = array_column($fieldset['fields'], 'field', 'handle')[$handle];
    $field = new Field($handle, $config);
    $field->setParent($page);

    $fieldtype = mustBe(Fieldtype::class, $field->fieldtype(), 'the fieldtype');
    $query = mustBe(StatusQueryBuilder::class, $fieldtype->augment(['choice-main-site']), 'the chosen entries');
    /** @var iterable<Entry> $entries */
    $entries = $query->get();
    $ids = [];
    foreach ($entries as $entry) {
        $ids[] = $entry->id();
    }

    expect($ids)->toBe(['choice-main-site']);
})->with(['groups' => ['people_groups'], 'recognition lists' => ['recognition_lists']]);

/**
 * Put the page being rendered on a second site, where no `people` entry is stored.
 */
function fadChoicesOnASecondSite(): void
{
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
    Site::setCurrent('health');
}

it('lists the same providers on a site that stores none (UAMS-Web/aether-clinical#452)', function (array $choices, array $expected, string $layout): void {
    fadChoicesOnASecondSite();

    expect(fadChoicesListed('uamsweb_block_fad_providers', $choices, FAD_CHOICES_PROVIDERS, $layout))->toBe($expected);
})->with(function (): Generator {
    foreach (['cards', 'table'] as $layout) {
        yield "$layout, no choice" => [[], FAD_CHOICES_PROVIDERS, $layout];
        yield "$layout, chosen providers" => [['providers' => ['person-dogwood', 'person-ash']], ['Pat Ash', 'Pat Dogwood'], $layout];
        yield "$layout, a location" => [['clinical_locations' => ['location-birch']], ['Pat Birch'], $layout];
        yield "$layout, a region" => [['regions' => ['regions::north']], ['Pat Ash', 'Pat Cedar'], $layout];
        yield "$layout, an area of expertise" => [['expertise' => ['exp-bone']], ['Pat Cedar'], $layout];
    }
});

it('leaves out on a second site whoever it leaves out on the people site', function (string $field, mixed $value, string $layout): void {
    $person = mustBe(Entry::class, EntryFacade::find('person-ash'), 'the provider');
    $field === 'published' ? $person->published($value) : $person->set($field, $value);
    $person->saveQuietly();

    fadChoicesOnASecondSite();

    expect(fadChoicesListed('uamsweb_block_fad_providers', ['providers' => ['person-ash', 'person-cedar']], FAD_CHOICES_PROVIDERS, $layout))
        ->toBe(['Pat Cedar']);
})->with([
    'unpublished' => ['published', false],
    'editors only' => ['editors_only', true],
    'not searchable' => ['searchable', false],
    'not eligible' => ['clinical_role_query', false],
])->with(['cards', 'table']);

it('links a provider to the clinical profile where the site has one, else to their own page (UAMS-Web/aether-clinical#461)', function (string $layout, bool $second, string $href): void {
    $people = mustBe(Collection::class, CollectionFacade::findByHandle('people'), 'the people collection');
    // The test app does not boot the people add-on's tags
    PeopleLensUrl::register();

    if ($second) {
        fadChoicesOnASecondSite();
    }
    $people->routes('/people/{slug}');
    $people->save();

    $html = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_fad_providers }}', [
        'block_heading' => 'The block',
        'background_color' => 'bg-white',
        'layout' => $layout,
        'table_columns' => [],
        'table_paginate' => false,
        'more_query' => false,
    ], true);

    expect($html)->toContain($href)->not->toContain('/health/people/');
})->with(['cards', 'table'])->with([
    'a site with the provider lens' => [true, 'href="/health/provider/ash"'],
    'a site without it' => [false, 'href="/people/ash"'],
]);

it('lists the providers the providers block selects', function (array $choices, array $expected, string $layout): void {
    expect(fadChoicesListed('uamsweb_block_fad_providers', $choices, FAD_CHOICES_PROVIDERS, $layout))->toBe($expected);
})->with(function (): Generator {
    foreach (['cards', 'table'] as $layout) {
        yield "$layout, chosen providers" => [['providers' => ['person-dogwood', 'person-ash']], ['Pat Ash', 'Pat Dogwood'], $layout];
        yield "$layout, a location" => [['clinical_locations' => ['location-alder', 'location-birch']], ['Pat Ash', 'Pat Birch'], $layout];
        yield "$layout, a region" => [['regions' => ['regions::north']], ['Pat Ash', 'Pat Cedar'], $layout];
        yield "$layout, an area of expertise" => [['expertise' => ['exp-heart']], ['Pat Ash', 'Pat Birch'], $layout];
        yield "$layout, a location and an area of expertise" => [['clinical_locations' => ['location-alder', 'location-cedar'], 'expertise' => ['exp-heart']], ['Pat Ash'], $layout];
        yield "$layout, a region and a chosen provider" => [['regions' => ['regions::north'], 'providers' => ['person-dogwood']], ['Pat Ash', 'Pat Cedar', 'Pat Dogwood'], $layout];
        yield "$layout, a filter that selects nothing" => [['regions' => ['regions::nowhere']], [], $layout];
        yield "$layout, a filter that selects nothing and a chosen provider" => [['regions' => ['regions::nowhere'], 'providers' => ['person-birch']], ['Pat Birch'], $layout];
    }
});

it('lists what the special interest fields select (UAMS-Web/aether-clinical#382)', function (string $block, array $choices, array $expected): void {
    // Give a location and a provider a condition, a service or both
    foreach (['location-alder', 'person-ash'] as $id) {
        $entry = mustBe(Entry::class, EntryFacade::find($id), 'the entry');
        $entry->set('special_interest_clinical_conditions', ['cond-asthma']);
        $entry->saveQuietly();
    }

    foreach (['location-birch', 'person-birch'] as $id) {
        $entry = mustBe(Entry::class, EntryFacade::find($id), 'the entry');
        $entry->set('special_interest_clinical_services', ['svc-surgery']);
        $entry->saveQuietly();
    }

    foreach (['location-cedar', 'person-cedar'] as $id) {
        $entry = mustBe(Entry::class, EntryFacade::find($id), 'the entry');
        $entry->set('special_interest_clinical_conditions', ['cond-asthma']);
        $entry->set('special_interest_clinical_services', ['svc-surgery']);
        $entry->saveQuietly();
    }

    $names = $block === 'uamsweb_block_fad_providers' ? FAD_CHOICES_PROVIDERS : FAD_CHOICES_LOCATIONS;

    expect(fadChoicesListed($block, $choices, $names))->toBe($expected);
})->with([
    'locations, a condition' => ['uamsweb_block_fad_locations', ['special_interest_clinical_conditions' => ['cond-asthma']], ['Alder', 'Cedar']],
    'locations, a service' => ['uamsweb_block_fad_locations', ['special_interest_clinical_services' => ['svc-surgery']], ['Birch', 'Cedar']],
    'locations, both' => ['uamsweb_block_fad_locations', ['special_interest_clinical_conditions' => ['cond-asthma'], 'special_interest_clinical_services' => ['svc-surgery']], ['Cedar']],
    'providers, a condition' => ['uamsweb_block_fad_providers', ['special_interest_clinical_conditions' => ['cond-asthma']], ['Pat Ash', 'Pat Cedar']],
    'providers, a service' => ['uamsweb_block_fad_providers', ['special_interest_clinical_services' => ['svc-surgery']], ['Pat Birch', 'Pat Cedar']],
    'providers, both' => ['uamsweb_block_fad_providers', ['special_interest_clinical_conditions' => ['cond-asthma'], 'special_interest_clinical_services' => ['svc-surgery']], ['Pat Cedar']],
]);

/**
 * A saved, published Area of Expertise or clinical resource.
 *
 * @param  array<string, mixed>  $data
 */
function fadChoicesEntry(string $collection, string $blueprint, string $id, string $title, array $data): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->blueprint($blueprint);
    $entry->id($id);
    $entry->slug($id);
    $entry->data(array_merge(['title' => $title, 'editors_only' => false], $data));
    $entry->saveQuietly();

    return $entry;
}

describe('the Areas of Expertise and Clinical Resources blocks (UAMS-Web/aether-clinical#382)', function (): void {
    beforeEach(function (): void {
        app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/views');
        app('statamic.tags')->put('page_builder_block_auto_id', PageBuilderBlockAutoId::class);

        /** @var Collection $resources */
        $resources = CollectionFacade::make('clinical_resources');
        $resources->save();

        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-heart', 'Heart Area', ['clinical_locations' => ['location-alder', 'location-birch']]);
        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-bone', 'Bone Area', ['clinical_locations' => ['location-cedar']]);
        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-none', 'Lone Area', []);

        fadChoicesEntry('clinical_resources', 'article', 'res-pulse', 'Pulse Article', ['clinical_expertise' => ['exp-heart'], 'clinical_locations' => ['location-alder'], 'clinical_providers' => ['person-ash']]);
        fadChoicesEntry('clinical_resources', 'article', 'res-joint', 'Joint Article', ['clinical_expertise' => ['exp-bone'], 'clinical_locations' => ['location-cedar'], 'clinical_providers' => ['person-cedar']]);
        fadChoicesEntry('clinical_resources', 'article', 'res-loose', 'Loose Article', []);
    });

    it('lists the areas the Areas of Expertise block selects', function (array $choices, array $expected): void {
        expect(fadChoicesListed('uamsweb_block_fad_expertise', $choices, ['Bone Area', 'Heart Area', 'Lone Area']))->toBe($expected);
    })->with([
        'no choice' => [[], ['Bone Area', 'Heart Area', 'Lone Area']],
        'a location' => [['clinical_locations' => ['location-cedar']], ['Bone Area']],
        'a region' => [['regions' => ['regions::south']], ['Heart Area']],
        'a location and a region' => [['clinical_locations' => ['location-cedar'], 'regions' => ['regions::south']], []],
        'a filter and a picked area' => [['clinical_locations' => ['location-cedar'], 'expertise' => ['exp-none']], ['Bone Area', 'Lone Area']],
        'a filter that selects nothing' => [['regions' => ['regions::nowhere']], []],
    ]);

    it('lists only the picked entries when no filter is set', function (string $block, string $field, string $id, array $names, array $expected): void {
        // With no filter the block renders the picked entries themselves, so hand it the entries
        $html = (string) Antlers::parse('{{ partial:page_builder/'.$block.' }}', [
            'block_heading' => 'The block',
            'background_color' => 'bg-white',
            'more_query' => false,
            $field => [mustBe(Entry::class, EntryFacade::find($id), 'the picked entry')],
        ], true);

        expect(array_values(array_filter($names, static fn (mixed $name): bool => is_string($name) && str_contains($html, $name))))->toBe($expected);
    })->with([
        'a picked area' => ['uamsweb_block_fad_expertise', 'expertise', 'exp-none', ['Bone Area', 'Heart Area', 'Lone Area'], ['Lone Area']],
        'a picked resource' => ['uamsweb_block_fad_clinical_resources', 'clinical_resources', 'res-loose', ['Joint Article', 'Loose Article', 'Pulse Article'], ['Loose Article']],
    ]);

    it('lists the resources the Clinical Resources block selects', function (array $choices, array $expected): void {
        expect(fadChoicesListed('uamsweb_block_fad_clinical_resources', $choices, ['Joint Article', 'Loose Article', 'Pulse Article']))->toBe($expected);
    })->with([
        'no choice' => [[], ['Joint Article', 'Loose Article', 'Pulse Article']],
        'an area of expertise' => [['expertise' => ['exp-bone']], ['Joint Article']],
        'a location' => [['clinical_locations' => ['location-alder']], ['Pulse Article']],
        'a provider' => [['providers' => ['person-cedar']], ['Joint Article']],
        'an area and a location' => [['expertise' => ['exp-bone'], 'clinical_locations' => ['location-alder']], []],
        'a filter and a picked resource' => [['providers' => ['person-ash'], 'clinical_resources' => ['res-loose']], ['Loose Article', 'Pulse Article']],
    ]);
});

/**
 * Publish an entry or take it back, or switch "Editors Only" on or off.
 */
function fadChoicesSwitch(string $id, bool $published, bool $editorsOnly): void
{
    $entry = mustBe(Entry::class, EntryFacade::find($id), 'the entry');
    $entry->published($published);
    $entry->set('editors_only', $editorsOnly);
    $entry->saveQuietly();
}

describe('a block with a filter set keeps the visibility conditions (UAMS-Web/aether-clinical#426)', function (): void {
    beforeEach(function (): void {
        app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/views');
        app('statamic.tags')->put('page_builder_block_auto_id', PageBuilderBlockAutoId::class);
    });

    // Each case first lists the entries the filter selects with nothing hiding them, which shows it would select them
    it('leaves an unpublished and an "Editors Only" location out', function (string $layout): void {
        fadChoicesLocation('elm', 'Elm', ['regions' => ['north']]);
        fadChoicesLocation('fir', 'Fir', ['regions' => ['north']]);
        $choices = ['regions' => ['regions::north'], 'clinical_locations' => ['location-elm', 'location-fir']];
        $names = ['Alder', 'Cedar', 'Elm', 'Fir'];

        expect(fadChoicesListed('uamsweb_block_fad_locations', $choices, $names, $layout))->toBe($names);

        fadChoicesSwitch('location-elm', published: false, editorsOnly: false);
        fadChoicesSwitch('location-fir', published: true, editorsOnly: true);

        expect(fadChoicesListed('uamsweb_block_fad_locations', $choices, $names, $layout))->toBe(['Alder', 'Cedar']);
    })->with(['cards' => ['cards'], 'table' => ['table']]);

    it('leaves an unpublished, an "Editors Only" and an ineligible provider out', function (string $layout): void {
        foreach (['elm' => 'Pat Elm', 'fir' => 'Pat Fir', 'gum' => 'Pat Gum'] as $slug => $title) {
            fadChoicesProvider($slug, $title, ['alder'], ['exp-heart']);
        }

        $choices = ['regions' => ['regions::north'], 'providers' => ['person-elm', 'person-fir', 'person-gum']];
        $names = ['Pat Ash', 'Pat Cedar', 'Pat Elm', 'Pat Fir', 'Pat Gum'];

        expect(fadChoicesListed('uamsweb_block_fad_providers', $choices, $names, $layout))->toBe($names);

        fadChoicesSwitch('person-elm', published: false, editorsOnly: false);
        fadChoicesSwitch('person-fir', published: true, editorsOnly: true);
        // Without a clinical role the provider is not eligible to be listed
        $person = mustBe(Entry::class, EntryFacade::find('person-gum'), 'the provider');
        $person->set('clinical_role_query', false);
        $person->saveQuietly();

        expect(fadChoicesListed('uamsweb_block_fad_providers', $choices, $names, $layout))->toBe(['Pat Ash', 'Pat Cedar']);
    })->with(['cards' => ['cards'], 'table' => ['table']]);

    it('leaves an unpublished and an "Editors Only" area of expertise out', function (): void {
        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-heart', 'Heart Area', ['clinical_locations' => ['location-alder']]);
        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-draft', 'Draft Area', ['clinical_locations' => ['location-alder']]);
        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-staff', 'Staff Area', ['clinical_locations' => ['location-alder']]);
        $choices = ['clinical_locations' => ['location-alder'], 'expertise' => ['exp-draft', 'exp-staff']];
        $names = ['Draft Area', 'Heart Area', 'Staff Area'];

        expect(fadChoicesListed('uamsweb_block_fad_expertise', $choices, $names))->toBe($names);

        fadChoicesSwitch('exp-draft', published: false, editorsOnly: false);
        fadChoicesSwitch('exp-staff', published: true, editorsOnly: true);

        expect(fadChoicesListed('uamsweb_block_fad_expertise', $choices, $names))->toBe(['Heart Area']);
    });

    it('leaves an unpublished, an "Editors Only" resource and a hidden spotlight out', function (): void {
        /** @var Collection $resources */
        $resources = CollectionFacade::make('clinical_resources');
        $resources->save();

        fadChoicesProvider('elm', 'Pat Elm', ['alder'], ['exp-heart']);

        foreach (['res-pulse' => 'Pulse Article', 'res-draft' => 'Draft Article', 'res-staff' => 'Staff Article'] as $id => $title) {
            fadChoicesEntry('clinical_resources', 'article', $id, $title, ['clinical_expertise' => ['exp-heart']]);
        }

        fadChoicesEntry('clinical_resources', 'provider_spotlight', 'res-spot', 'Spotlight Article', ['clinical_expertise' => ['exp-heart'], 'featured_provider' => 'person-elm']);
        $choices = ['expertise' => ['exp-heart'], 'clinical_resources' => ['res-draft', 'res-staff', 'res-spot']];
        $names = ['Draft Article', 'Pulse Article', 'Spotlight Article', 'Staff Article'];

        expect(fadChoicesListed('uamsweb_block_fad_clinical_resources', $choices, $names))->toBe($names);

        fadChoicesSwitch('res-draft', published: false, editorsOnly: false);
        fadChoicesSwitch('res-staff', published: true, editorsOnly: true);
        // The spotlight is hidden because the provider it features is "Editors Only"
        fadChoicesSwitch('person-elm', published: true, editorsOnly: true);

        expect(fadChoicesListed('uamsweb_block_fad_clinical_resources', $choices, $names))->toBe(['Pulse Article']);
    });
});

/**
 * A block's entries field as a saved page hands it to the template: the stored ids, with the entries
 * that can be shown worked out from them.
 *
 * @param  list<string>  $ids
 */
function fadChoicesStored(string $handle, string $collection, array $ids): Value
{
    $field = new Field($handle, ['type' => 'entries', 'collections' => [$collection]]);

    return new Value($ids, $handle, mustBe(Fieldtype::class, $field->fieldtype(), 'the fieldtype'));
}

/**
 * Render a block over fields as a saved page hands them to the template.
 *
 * @param  array<string, mixed>  $fields
 */
function fadChoicesRendered(string $block, array $fields): string
{
    return (string) Antlers::parse('{{ partial:page_builder/'.$block.' }}', array_merge([
        'id' => 'where',
        'block_heading' => 'The block',
        'background_color' => 'bg-white',
        'more_query' => false,
    ], $fields), true);
}

/**
 * A dataset's block settings, keyed by field handle.
 *
 * @param  array<array-key, mixed>  $settings
 * @return array<string, mixed>
 */
function fadChoicesSettings(array $settings): array
{
    return array_filter($settings, is_string(...), ARRAY_FILTER_USE_KEY);
}

describe('a block whose choices cannot be shown lists nothing (UAMS-Web/aether-clinical#548)', function (): void {
    beforeEach(function (): void {
        app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/views');
        app('statamic.tags')->put('page_builder_block_auto_id', PageBuilderBlockAutoId::class);

        foreach (['clinical_resources', 'recognition_lists'] as $handle) {
            /** @var Collection $collection */
            $collection = CollectionFacade::make($handle);
            $collection->save();
        }

        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-heart', 'Heart Area', ['clinical_locations' => ['location-alder']]);
        fadChoicesEntry('clinical_expertise', 'clinical_expertise', 'exp-bone', 'Bone Area', ['clinical_locations' => ['location-cedar']]);
        fadChoicesEntry('clinical_resources', 'article', 'res-pulse', 'Pulse Article', ['clinical_expertise' => ['exp-heart']]);
        fadChoicesEntry('clinical_resources', 'article', 'res-joint', 'Joint Article', ['clinical_expertise' => ['exp-bone']]);
    });

    $blocks = [
        'providers' => ['uamsweb_block_fad_providers', 'providers', 'people', 'person-ash', 'person-birch', ['Pat Ash', 'Pat Birch', 'Pat Cedar', 'Pat Dogwood']],
        'locations' => ['uamsweb_block_fad_locations', 'clinical_locations', 'clinical_locations', 'location-alder', 'location-birch', ['Alder', 'Birch', 'Cedar', 'Dogwood']],
        'areas of expertise' => ['uamsweb_block_fad_expertise', 'expertise', 'clinical_expertise', 'exp-heart', 'exp-bone', ['Heart Area', 'Bone Area']],
        'clinical resources' => ['uamsweb_block_fad_clinical_resources', 'clinical_resources', 'clinical_resources', 'res-pulse', 'res-joint', ['Pulse Article', 'Joint Article']],
    ];

    it('lists the chosen entries that can be shown, and prints nothing once none can', function (string $block, string $field, string $collection, string $first, string $second, array $names, array $settings): void {
        $render = static fn (string ...$ids): string => fadChoicesRendered($block, [$field => fadChoicesStored($field, $collection, array_values($ids)), ...fadChoicesSettings($settings)]);
        $listed = static fn (string $html): array => array_values(array_filter($names, static fn (mixed $name): bool => is_string($name) && str_contains($html, $name)));

        // No choice lists everything, which is what a block with hidden choices must not do
        expect($listed($render()))->toBe($names)
            ->and($listed($render($first, $second)))->toBe([$names[0], $names[1]]);

        fadChoicesSwitch($first, published: false, editorsOnly: false);

        expect($listed($render($first, $second)))->toBe([$names[1]])
            ->and(trim(strip_tags($render($first))))->toBe('', 'unpublished')
            ->and(trim(strip_tags($render('deleted'))))->toBe('', 'deleted')
            ->and(trim(strip_tags($render($first, 'deleted'))))->toBe('', 'unpublished and deleted')
            // The wrapper's class ends in `-list` for each block, so no wrapper is left either
            ->and($render($second))->toContain('-list')
            ->and($render($first))->not->toContain('-list');

        fadChoicesSwitch($first, published: true, editorsOnly: true);

        // A resource picked by name keeps its own rule: only a hidden spotlight is left out of the picks
        if ($field !== 'clinical_resources') {
            expect(trim(strip_tags($render($first))))->toBe('');
        }
    })->with(function () use ($blocks): Generator {
        foreach ($blocks as $name => $block) {
            yield $name => [...$block, []];
        }

        yield 'providers, as a table' => [...$blocks['providers'], ['layout' => 'table']];
        yield 'locations, as a table' => [...$blocks['locations'], ['layout' => 'table', 'table_columns' => []]];
        yield 'locations, with reader filtering' => [...$blocks['locations'], ['enable_filtering' => true]];
    });

    it('applies a filter whose entry is not published, by what is linked to it', function (string $block, string $field, string $collection, string $id, array $names, array $expected): void {
        fadChoicesSwitch($id, published: false, editorsOnly: false);

        $html = fadChoicesRendered($block, [$field => fadChoicesStored($field, $collection, [$id])]);

        expect(array_values(array_filter($names, static fn (mixed $name): bool => is_string($name) && str_contains($html, $name))))->toBe($expected);
    })->with([
        'providers by area' => ['uamsweb_block_fad_providers', 'expertise', 'clinical_expertise', 'exp-heart', FAD_CHOICES_PROVIDERS, ['Pat Ash', 'Pat Birch']],
        'locations by area' => ['uamsweb_block_fad_locations', 'expertise', 'clinical_expertise', 'exp-bone', FAD_CHOICES_LOCATIONS, ['Cedar']],
        'areas by location' => ['uamsweb_block_fad_expertise', 'clinical_locations', 'clinical_locations', 'location-cedar', ['Heart Area', 'Bone Area'], ['Bone Area']],
        'resources by area' => ['uamsweb_block_fad_clinical_resources', 'expertise', 'clinical_expertise', 'exp-heart', ['Pulse Article', 'Joint Article'], ['Pulse Article']],
    ]);

    it('lists no provider for a recognition list that is not published and names none', function (): void {
        // aether-people registers its scope on a site; the test host does not
        app('statamic.scopes')->put('recognition_list_membership', RecognitionListMembership::class);
        fadChoicesEntry('recognition_lists', 'recognition_lists', 'list-top', 'Top list', []);
        fadChoicesSwitch('list-top', published: false, editorsOnly: false);

        expect(trim(strip_tags(fadChoicesRendered('uamsweb_block_fad_providers', ['recognition_lists' => fadChoicesStored('recognition_lists', 'recognition_lists', ['list-top'])]))))->toBe('');
    });

    it('keeps the message in a block with no choice when there is nothing to list', function (string $block, string $collection, string $message): void {
        $hidden = [
            'clinical_locations' => ['location-alder', 'location-birch', 'location-cedar', 'location-dogwood'],
            'clinical_expertise' => ['exp-heart', 'exp-bone'],
            'clinical_resources' => ['res-pulse', 'res-joint'],
        ];

        foreach ($hidden[$collection] ?? [] as $id) {
            fadChoicesSwitch($id, published: false, editorsOnly: false);
        }

        expect(fadChoicesRendered($block, []))->toContain('-list')->toContain($message);
    })->with([
        'locations' => ['uamsweb_block_fad_locations', 'clinical_locations', 'No locations found.'],
        'areas of expertise' => ['uamsweb_block_fad_expertise', 'clinical_expertise', 'No areas of expertise found.'],
        'clinical resources' => ['uamsweb_block_fad_clinical_resources', 'clinical_resources', 'No clinical resources found.'],
    ]);

    it('lists the locations whatever page the address asks for', function (): void {
        request()->merge(['page' => 2]);

        expect(fadChoicesRendered('uamsweb_block_fad_locations', ['clinical_locations' => fadChoicesStored('clinical_locations', 'clinical_locations', ['location-alder'])]))->toContain('Alder');
    });

    it('names the ids the editor chose', function (mixed $field, string $expected): void {
        expect((string) Antlers::parse('{{ fad_chosen:picked }}', ['picked' => $field], true))->toBe($expected);
    })->with([
        'nothing' => [null, ''],
        'an empty list' => [[], ''],
        'items with an id' => [[['id' => 'a'], ['id' => 7], ['title' => 'No id'], 'b', 'a'], 'a,7,b'],
        'stored, one shown and one deleted' => fn (): array => [fadChoicesStored('picked', 'clinical_expertise', ['gone', 'exp-heart']), 'gone,exp-heart'],
        'an entry' => fn (): array => [[EntryFacade::find('exp-heart')], 'exp-heart'],
    ]);
});
