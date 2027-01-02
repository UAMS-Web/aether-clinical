<?php

declare(strict_types=1);

use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Event;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Support\Locations\LocationList;
use UAMSWeb\Aether\Clinical\Support\Trees\TreeParents;

/**
 * The locations as the list filters them, read from the indexes (UAMS-Web/aether-clinical#513).
 *
 * @command  vendor/bin/pest tests/Integration/Support/Locations/LocationListTest.php
 */
covers(LocationList::class, TreeParents::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('location-list-rows');

    $collection = mustBe(EntryCollection::class, Collection::findByHandle('clinical_locations'), 'the locations');
    $collection->structureContents(['root' => false]);
    $collection->save();

    indexedLocation('points_of_interest', 'tower', ['regions' => ['regions::delta', 'ozarks']]);
    indexedLocation('points_of_interest', '1234', ['regions' => 'river']);
    indexedLocation('points_of_interest', 'shed', []);

    $facility = ['facility_query' => true, 'facility' => 'tower'];
    $own = ['regions' => ['own']];
    foreach ([
        // At the top of the tree
        'campus' => ['regions' => ['regions::central', 'central', ' ', 'north']],
        'in-tower' => [...$facility, ...$own],
        'in-tower-list' => [...$facility, 'facility' => ['tower', 'shed']],
        'in-numbered' => [...$facility, 'facility' => '1234'],
        'in-shed' => [...$facility, ...$own, 'facility' => 'shed'],
        'in-missing' => [...$facility, ...$own, 'facility' => 'gone'],
        'in-none' => [...$facility, ...$own, 'facility' => []],
        'facility-off' => [...$facility, ...$own, 'facility_query' => false],
        // With no parent, the toggles count for nothing
        'toggles-alone' => ['parent_address_override_query' => false, ...$own],
        'no-regions' => [],
        // Inside the campus
        'child' => $own,
        'child-in-tower' => [...$facility, ...$own],
        'child-street' => ['parent_address_override_query' => true, 'parent_address_override_street_query' => true, ...$own],
        'child-street-only' => ['parent_address_override_street_query' => true, ...$own],
        'child-master-only' => ['parent_address_override_query' => true, ...$own],
        'child-facility' => ['parent_address_override_query' => true, 'parent_address_override_facility_query' => true, ...$facility, ...$own],
        'child-facility-only' => ['parent_address_override_facility_query' => true, ...$facility, ...$own],
        'child-facility-none' => ['parent_address_override_query' => true, 'parent_address_override_facility_query' => true, ...$own],
        'grandchild' => $own,
        // Inside a location that is in a facility
        'tower-child' => $own,
        'shed-child' => ['regions' => ['child']],
        'child-in-shed' => ['parent_address_override_query' => true, 'parent_address_override_facility_query' => true, ...$facility, ...$own, 'facility' => 'shed'],
        // A page on another blueprint gives nothing and takes nothing
        'page' => ['regions' => ['page']],
        'page-child' => $own,
    ] as $slug => $data) {
        indexedLocation('clinical_locations', $slug, $data);
    }
    indexedLocation('clinical_locations', 'campus-draft', ['regions' => ['draft']], false);
    indexedLocation('clinical_locations', 'draft-child', $own);

    $tree = mustBe(CollectionTree::class, mustBe(CollectionStructure::class, $collection->structure(), 'the structure')->in('default'), 'the tree');
    $tree->tree([
        ['entry' => 'campus', 'children' => [
            ['entry' => 'child', 'children' => [['entry' => 'grandchild']]],
            ['entry' => 'child-in-tower'], ['entry' => 'child-street'], ['entry' => 'child-street-only'],
            ['entry' => 'child-master-only'], ['entry' => 'child-facility'], ['entry' => 'child-facility-only'],
            ['entry' => 'child-facility-none'], ['entry' => 'child-in-shed'], ['entry' => 'page', 'children' => [['entry' => 'page-child']]],
        ]],
        ['entry' => 'in-tower', 'children' => [['entry' => 'tower-child']]],
        ['entry' => 'campus-draft', 'children' => [['entry' => 'draft-child']]],
        ['entry' => 'toggles-alone', 'children' => []],
        ['entry' => 'no-regions', 'children' => []],
        ['entry' => 'gone-parent', 'children' => [['entry' => 'facility-off']]],
        ['entry' => 'in-shed', 'children' => [['entry' => 'shed-child']]],
    ]);
    // Quietly, because the editor allows one level and an imported tree may hold more
    $tree->saveQuietly();
    Blink::flush();
});

/**
 * Save one entry whose id is its slug. A slug starting with `page` is on another blueprint, save
 * for the location inside it.
 *
 * @param  array<string, mixed>  $data
 */
function indexedLocation(string $collection, string $slug, array $data, bool $published = true): void
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    if ($collection === 'clinical_locations') {
        $entry->blueprint($slug === 'page' ? 'basic_page' : 'location');
    }
    $entry->id($slug);
    $entry->slug($slug);
    $entry->published($published);
    $entry->data(['title' => ucfirst($slug), ...$data]);
    $entry->saveQuietly();
}

/**
 * Each row's regions, keyed by id.
 *
 * @return array<array-key, list<string>>
 */
function indexedRegions(): array
{
    return array_column(app(LocationList::class)->rows(), 'regions', 'id');
}

it('gives the locations in any of the given regions, as slugs or references', function (array $regions): void {
    // The same as reading every row's regions
    $expected = array_keys(array_filter(indexedRegions(), static fn (array $slugs): bool => array_intersect($slugs, ['delta', 'river']) !== []));

    expect(app(LocationList::class)->idsInRegions(array_values(array_filter($regions, is_string(...)))))->toBe($expected)
        ->toContain('in-tower', 'in-numbered', 'tower-child')
        ->not->toContain('campus', 'child', 'child-street');
})->with(['slugs' => [['delta', 'river']], 'references' => [['regions::delta', 'regions::river']]]);

it('gives no location for a region none is in, or for none', function (): void {
    expect(app(LocationList::class)->idsInRegions(['nowhere']))->toBe([])
        ->and(app(LocationList::class)->idsInRegions([]))->toBe([]);
});

it("gives each location its own regions, its facility's or its parent's", function (string $id, array $regions): void {
    expect(indexedRegions()[$id])->toBe($regions);
})->with([
    'its own, each once' => ['campus', ['central', 'north']],
    'none' => ['no-regions', []],
    "a facility's" => ['in-tower', ['delta', 'ozarks']],
    'the first facility of a list' => ['in-tower-list', ['delta', 'ozarks']],
    'a facility with a numeric id' => ['in-numbered', ['river']],
    'its own, in a facility with none' => ['in-shed', ['own']],
    'its own, in a facility that is gone' => ['in-missing', ['own']],
    'its own, with no facility chosen' => ['in-none', ['own']],
    "its parent's own, when the parent's facility has none" => ['shed-child', ['own']],
    "its parent's, when its own facility has none" => ['child-in-shed', ['central', 'north']],
    'a facility switched off' => ['facility-off', ['own']],
    'no parent, whatever the toggles' => ['toggles-alone', ['own']],
    "the parent's" => ['child', ['central', 'north']],
    "the parent's, though a facility is stored" => ['child-in-tower', ['central', 'north']],
    'its own address' => ['child-street', ['own']],
    'its own address without the main switch' => ['child-street-only', ['central', 'north']],
    'the main switch alone' => ['child-master-only', ['central', 'north']],
    'its own facility' => ['child-facility', ['delta', 'ozarks']],
    'its own facility without the main switch' => ['child-facility-only', ['central', 'north']],
    'in no facility, unlike its parent' => ['child-facility-none', ['central', 'north']],
    'two levels up' => ['grandchild', ['central', 'north']],
    "its parent's facility's" => ['tower-child', ['delta', 'ozarks']],
    "an unpublished parent's" => ['draft-child', ['draft']],
    'another blueprint inside a location' => ['page', ['page']],
    'a location inside another blueprint' => ['page-child', ['own']],
]);

it('agrees with the address service about every location', function (): void {
    $service = app(LocationInheritedAddressService::class);
    $expected = [];
    foreach (Entry::whereCollection('clinical_locations') as $entry) {
        $location = mustBe(EntryInstance::class, $entry, 'a location');
        $id = $location->id();
        $expected[is_string($id) ? $id : ''] = $service->resolveRegionSlugs($location);
    }

    $regions = indexedRegions();
    ksort($expected);
    ksort($regions);

    expect($regions)->toBe($expected)->toHaveCount(26);
});

it('gives the values the filters read, in the order of the query', function (): void {
    indexedLocation('clinical_locations', 'zed', ['title' => 'Zed', 'location_types' => ['location_types::clinic', '', 7, 'lab'], 'expertise' => ['heart', 7]]);
    indexedLocation('clinical_locations', 'blank', ['title' => ['odd'], 'location_types' => 'clinic', 'expertise' => 'skin']);

    $rows = app(LocationList::class)->rows(static function (EntryQueryBuilder $query): void {
        $query->whereIn('id', ['blank', 'zed']);
        $query->orderBy('id', 'desc');
    });

    expect($rows)->toBe([
        ['id' => 'zed', 'title' => 'Zed', 'types' => ['clinic', 'lab'], 'regions' => [], 'expertise' => ['heart']],
        ['id' => 'blank', 'title' => '', 'types' => ['clinic'], 'regions' => [], 'expertise' => ['skin']],
    ]);
});

it('loads no location and no facility', function (): void {
    // The first run builds the indexes, which does read entries
    indexedRegions();
    Blink::flush();

    $loaded = [];
    Event::listen(RetrievingKey::class, static function (RetrievingKey $event) use (&$loaded): void {
        if (str_starts_with($event->key, 'stache::items::entries::')) {
            $loaded[] = $event->key;
        }
    });

    indexedRegions();
    expect($loaded)->toBe([]);

    // Control: the listener does see an entry being loaded
    Entry::find('campus');
    expect($loaded)->not->toBe([]);
});

it('finds no parents in a collection without a tree, or in none', function (): void {
    expect(TreeParents::of('points_of_interest'))->toBe([])
        ->and(TreeParents::of('no_such_collection'))->toBe([]);
});
