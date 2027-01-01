<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Spatie\Blink\Blink as SpatieBlink;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Repositories\EntryRepository as StacheEntryRepository;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderLayerListingComputedValues;
use UAMSWeb\Aether\Clinical\Listeners\ForgetLocationRegions;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Support\ClinicalProviderProfileEligibility;

uses(MockeryPHPUnitIntegration::class);

covers(ProviderLayerListingComputedValues::class, ForgetLocationRegions::class);

/**
 * Coverage for the listing computeds a provider's linked locations and taxonomy
 * relations feed: brand organizations, regions, the portal, and the ASP filter string.
 *
 * The entry repository is a double, so each test states exactly which ids are read
 * and what comes back, including a row that is not an entry; the eligibility
 * evaluator and the location address service are the real ones.
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/ProviderPeople/ProviderLayerListingComputedValuesTest.php
 */

/**
 * The computed values built over the given entry repository double.
 */
function listingValues(MockInterface $entries): ProviderLayerListingComputedValues
{
    return new ProviderLayerListingComputedValues(
        app(ClinicalProviderProfileEligibility::class),
        mustBe(StacheEntryRepository::class, $entries, 'the entry repository double'),
        app(LocationInheritedAddressService::class),
    );
}

/**
 * An entry double that reads the given field values, with no blueprint and no
 * structural parent, so the location address service treats it as a top-level
 * location that owns its own values.
 *
 * @param  array<array-key, mixed>  $data
 */
function listingEntry(string $id, array $data = [], ?string $collection = null): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('blueprint')->andReturn(null);
    $entry->shouldReceive('collectionHandle')->andReturn($collection);
    $entry->shouldReceive('get')->andReturnUsing(
        fn (string $key, mixed $default = null): mixed => array_key_exists($key, $data) ? $data[$key] : $default
    );
    $entry->shouldReceive('offsetExists')->andReturnUsing(fn (mixed $key): bool => is_string($key) && array_key_exists($key, $data));
    $entry->shouldReceive('offsetGet')->andReturnUsing(fn (mixed $key): mixed => is_string($key) ? ($data[$key] ?? null) : null);

    return $entry;
}

it('returns no brand organizations and reads no location when none is linked', function (array $data): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldNotReceive('whereInId');

    expect(listingValues($entries)->computeBrandOrganizations(listingEntry('person', $data)))->toBe([]);
})->with([
    'field absent' => [[]],
    'empty list' => [['clinical_locations' => []]],
]);

it('collects each distinct brand organization from the linked locations, skipping a non-entry and a blank', function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('whereInId')
        ->once()
        ->with(['loc-a', 'loc-b', 'loc-c', 'loc-d'])
        ->andReturn(EntryCollection::make([
            listingEntry('loc-a', ['brand_organization' => 'UAMS Health']),
            new stdClass,
            listingEntry('loc-b', ['brand_organization' => 'UAMS Health']),
            listingEntry('loc-c', ['brand_organization' => '']),
            listingEntry('loc-d', ['brand_organization' => "Arkansas Children's"]),
        ]));

    $person = listingEntry('person', ['clinical_locations' => ['loc-a', 'loc-b', 'loc-c', 'loc-d']]);

    expect(listingValues($entries)->computeBrandOrganizations($person))->toBe(['UAMS Health', "Arkansas Children's"]);
});

it('returns no regions and reads no location when none is linked', function (array $data): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldNotReceive('whereInId');

    expect(listingValues($entries)->computeRegions(listingEntry('person', $data)))->toBe([]);
})->with([
    'field absent' => [[]],
    'empty list' => [['clinical_locations' => []]],
]);

it('collects each distinct region the linked locations resolve to, skipping a non-entry and a location with none', function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('whereInId')
        ->once()
        ->with(['loc-a', 'loc-b', 'loc-c', 'loc-d'])
        ->andReturn(EntryCollection::make([
            listingEntry('loc-a', ['regions' => 'central']),
            new stdClass,
            listingEntry('loc-b', ['regions' => 'central']),
            listingEntry('loc-c'),
            listingEntry('loc-d', ['regions' => 'northwest']),
        ]));

    $person = listingEntry('person', ['clinical_locations' => ['loc-a', 'loc-b', 'loc-c', 'loc-d']]);

    expect(listingValues($entries)->computeRegions($person))->toBe(['central', 'northwest']);
});

it('works out a location once for all the providers there', function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('whereInId')->once()->with(['loc-a'])
        ->andReturn(EntryCollection::make([listingEntry('loc-a', ['regions' => 'central'])]));
    $entries->shouldReceive('whereInId')->once()->with(['loc-b'])
        ->andReturn(EntryCollection::make([listingEntry('loc-b', ['regions' => 'northwest'])]));
    $values = listingValues($entries);

    expect($values->computeRegions(listingEntry('one', ['clinical_locations' => ['loc-a']])))->toBe(['central'])
        ->and($values->computeRegions(listingEntry('two', ['clinical_locations' => ['loc-b', 'loc-a']])))->toBe(['northwest', 'central']);
});

it('reads a single stored id, and passes over what is not an id', function (mixed $stored): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('whereInId')->once()
        ->andReturn(EntryCollection::make([listingEntry('loc-a', ['regions' => 'central'])]));

    expect(listingValues($entries)->computeRegions(listingEntry('one', ['clinical_locations' => $stored])))->toBe(['central']);
})->with([
    'a single id' => ['loc-a'],
    'a blank row among ids' => [[null, 'loc-a']],
]);

it('forgets the kept regions when an entry is saved, moved or deleted', function (): void {
    isolateStacheAndBlueprintsIn('location-regions');
    $collection = mustBe(CollectionInstance::class, Collection::make('clinical_locations'), 'a collection');
    $collection->structureContents(['root' => false]);
    $collection->save();

    $entry = mustBe(Entry::class, EntryFacade::make(), 'an entry');
    $entry->collection('clinical_locations');
    $entry->slug('a');
    /** @var SpatieBlink $known */
    $known = Blink::store(ProviderLayerListingComputedValues::LOCATION_REGIONS);

    $known->put('loc-a', 'central');

    $entry->save();
    expect($known->has('loc-a'))->toBeFalse();

    $known->put('loc-a', 'central');
    $structure = mustBe(CollectionStructure::class, $collection->structure(), 'a structure');
    mustBe(CollectionTree::class, $structure->in('default') ?? $structure->makeTree('default'), 'a tree')->save();
    expect($known->has('loc-a'))->toBeFalse();

    $known->put('loc-a', 'central');
    $entry->delete();
    expect($known->has('loc-a'))->toBeFalse();
});

it('returns no portal and looks up no location when none is linked', function (array $data): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldNotReceive('find');

    expect(listingValues($entries)->computePortal(listingEntry('person', $data)))->toBeNull();
})->with([
    'field absent' => [[]],
    'empty list' => [['clinical_locations' => []]],
]);

it('reads the portal from the first linked location only', function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('find')
        ->once()
        ->with('loc-first')
        ->andReturn(listingEntry('loc-first', ['portals' => 'mychart']));

    $person = listingEntry('person', ['clinical_locations' => ['loc-first', 'loc-second', 'loc-third']]);

    expect(listingValues($entries)->computePortal($person))->toBe('mychart');
});

it('returns no portal when the first linked location cannot be found', function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('find')->once()->with('loc-missing')->andReturn(null);

    $person = listingEntry('person', ['clinical_locations' => ['loc-missing']]);

    expect(listingValues($entries)->computePortal($person))->toBeNull();
});

it('returns an empty ASP filter and reads nothing when no relation is set', function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldNotReceive('whereInId');

    $person = listingEntry('person', ['expertise' => [], 'conditions' => [], 'treatments' => []]);

    expect(listingValues($entries)->computeAspFilter($person))->toBe('');
});

it("joins the expertise, condition and treatment titles in order, keeping only each relation's own collection", function (): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('whereInId')
        ->once()
        ->with(['exp-1', 'exp-2', 'exp-3'])
        ->andReturn(EntryCollection::make([
            listingEntry('exp-1', ['title' => 'Cardiology'], 'clinical_expertise'),
            new stdClass,
            listingEntry('exp-2', ['title' => 'Stray condition'], 'clinical_conditions'),
            listingEntry('exp-3', ['title' => 'Oncology'], 'clinical_expertise'),
        ]));
    $entries->shouldReceive('whereInId')
        ->once()
        ->with(['cond-1', 'cond-2', 'cond-3'])
        ->andReturn(EntryCollection::make([
            listingEntry('cond-1', ['title' => 'Heart failure'], 'clinical_conditions'),
            new stdClass,
            listingEntry('cond-2', ['title' => 'Stray service'], 'clinical_services'),
            listingEntry('cond-3', ['title' => 'Cardiology'], 'clinical_conditions'),
        ]));
    $entries->shouldReceive('whereInId')
        ->once()
        ->with(['svc-1', 'svc-2', 'svc-3'])
        ->andReturn(EntryCollection::make([
            listingEntry('svc-1', ['title' => 'Ablation'], 'clinical_services'),
            new stdClass,
            listingEntry('svc-2', ['title' => 'Stray expertise'], 'clinical_expertise'),
            listingEntry('svc-3', ['title' => ''], 'clinical_services'),
        ]));

    $person = listingEntry('person', [
        'expertise' => ['exp-1', 'exp-2', 'exp-3'],
        'conditions' => ['cond-1', 'cond-2', 'cond-3'],
        'treatments' => ['svc-1', 'svc-2', 'svc-3'],
    ]);

    expect(listingValues($entries)->computeAspFilter($person))->toBe('Cardiology; Oncology; Heart failure; Ablation');
});

it('builds the ASP filter from a single relation when the others are empty', function (string $field, string $collection): void {
    $entries = Mockery::mock(StacheEntryRepository::class);
    $entries->shouldReceive('whereInId')
        ->once()
        ->with(['id-1'])
        ->andReturn(EntryCollection::make([listingEntry('id-1', ['title' => 'Only title'], $collection)]));

    $person = listingEntry('person', [$field => ['id-1']]);

    expect(listingValues($entries)->computeAspFilter($person))->toBe('Only title');
})->with([
    'expertise' => ['expertise', 'clinical_expertise'],
    'conditions' => ['conditions', 'clinical_conditions'],
    'treatments' => ['treatments', 'clinical_services'],
]);
