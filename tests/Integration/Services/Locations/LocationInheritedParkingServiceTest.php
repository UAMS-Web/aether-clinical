<?php

declare(strict_types=1);

use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint as BlueprintInstance;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedParkingService;

/**
 * Where a location's parking information comes from: its building's parking area, the area it
 * chose, or the parent it follows (UAMS-Web/aether-clinical#547). Saved entries in a real tree, so
 * the campus add-on's own resolution is the one that answers.
 *
 * @command  vendor/bin/pest tests/Integration/Services/Locations/LocationInheritedParkingServiceTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('location-parking');

    $areas = ['type' => 'entries', 'collections' => ['points_of_interest'], 'max_items' => 1];
    foreach (['clinical_locations' => ['location'], 'points_of_interest' => ['building', 'building_division', 'parking_facility']] as $handle => $blueprints) {
        $collection = mustBe(CollectionInstance::class, Collection::make($handle), 'the collection');
        $collection->structureContents(['root' => false]);
        $collection->save();

        foreach ($blueprints as $blueprint) {
            $fields = mustBe(BlueprintInstance::class, Blueprint::make($blueprint), 'the blueprint');
            $fields->setNamespace("collections.{$handle}");
            $fields->setContents(['fields' => [['handle' => 'parking_facility', 'field' => $areas], ['handle' => 'facility', 'field' => $areas]]]);
            $fields->save();
        }
    }

    parkingEntry('points_of_interest', 'deck', ['blueprint' => 'parking_facility', 'title' => 'Deck', 'map' => ['lat' => 1, 'lng' => 2], 'parking_instructions' => 'Deck text', 'directions_from_parking' => 'Deck directions', 'parking_free_query' => true, 'parking_validated_query' => false]);
    parkingEntry('points_of_interest', 'lot', ['blueprint' => 'parking_facility', 'title' => 'Lot', 'map' => ['lat' => 3, 'lng' => 4], 'parking_instructions' => 'Lot text', 'parking_free_query' => false, 'parking_validated_query' => true]);
    parkingEntry('points_of_interest', 'tower', ['blueprint' => 'building', 'parking_query' => true, 'parking_facility' => 'deck']);
    parkingEntry('points_of_interest', 'wing', ['blueprint' => 'building_division']);
    parkingTree('points_of_interest', [['entry' => 'deck'], ['entry' => 'lot'], ['entry' => 'tower', 'children' => [['entry' => 'wing']]]]);
});

/**
 * Save an entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function parkingEntry(string $collection, string $id, array $data = []): void
{
    $entry = mustBe(Entry::class, EntryFacade::make(), 'an entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->blueprint($data['blueprint'] ?? 'location');
    $entry->data(['title' => $id, ...$data]);
    $entry->save();
}

/**
 * Save a collection's tree.
 *
 * @param  list<array<string, mixed>>  $branches
 */
function parkingTree(string $collection, array $branches): void
{
    $structure = mustBe(CollectionInstance::class, Collection::find($collection), 'the collection')->structure();
    $tree = mustBe(CollectionTree::class, mustBe(CollectionStructure::class, $structure, 'the structure')->in('default'), 'the tree');
    $tree->tree($branches);
    $tree->save();
}

/**
 * Save a location, under a parent location when its data is given, and read its parking information.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>|null  $parent
 * @return array{area: mixed, name: ?string, text: mixed, directions: mixed, free: ?bool, validated: ?bool, map: mixed}
 */
function parkingOf(array $data, ?array $parent = null): array
{
    parkingEntry('clinical_locations', 'clinic', $data);
    if ($parent === null) {
        parkingTree('clinical_locations', [['entry' => 'clinic']]);
    } else {
        parkingEntry('clinical_locations', 'hospital', $parent);
        parkingTree('clinical_locations', [['entry' => 'hospital', 'children' => [['entry' => 'clinic']]]]);
    }

    $clinic = mustBe(Entry::class, EntryFacade::find('clinic'), 'the clinic');
    $service = app(LocationInheritedParkingService::class);

    return [
        'area' => $service->resolveParkingFacility($clinic)?->id(),
        'name' => $service->resolveParkingFacilityName($clinic),
        'text' => $service->resolveParkingInstructions($clinic),
        'directions' => $service->resolveDirectionsFromParking($clinic),
        'free' => $service->resolveParkingFree($clinic),
        'validated' => $service->resolveParkingValidated($clinic),
        'map' => $service->resolveParkingMap($clinic),
    ];
}

const DECK_PARKING = ['area' => 'deck', 'name' => 'Deck', 'text' => 'Deck text', 'directions' => 'Deck directions', 'free' => true, 'validated' => false, 'map' => ['lat' => 1, 'lng' => 2]];
const LOT_PARKING = ['area' => 'lot', 'name' => 'Lot', 'text' => 'Lot text', 'directions' => null, 'free' => false, 'validated' => true, 'map' => ['lat' => 3, 'lng' => 4]];
const NO_PARKING = ['area' => null, 'name' => null, 'text' => null, 'directions' => null, 'free' => null, 'validated' => null, 'map' => null];

it('takes everything from the parking area of the building, or of the building its wing is in', function (string $facility): void {
    expect(parkingOf(['facility_query' => true, 'facility' => $facility]))->toBe(DECK_PARKING);
})->with(['tower', 'wing']);

it('takes the area a location chose over its building', function (): void {
    expect(parkingOf(['facility_query' => true, 'facility' => 'tower', 'parking_facility_inherit_query' => false, 'parking_facility' => 'lot']))->toBe(LOT_PARKING)
        ->and(parkingOf(['facility_query' => false, 'parking_query' => true, 'parking_facility' => 'lot']))->toBe(LOT_PARKING);
});

it("keeps the area's map beside a location's own text", function (): void {
    expect(parkingOf(['facility_query' => true, 'facility' => 'tower', 'parking_instructions_inherit_query' => false, 'parking_instructions' => 'Own text', 'directions_from_parking_inherit_query' => false, 'directions_from_parking' => 'Own directions']))
        ->toBe([...DECK_PARKING, 'text' => 'Own text', 'directions' => 'Own directions']);
});

it("shows a child its parent's parking, the parent's own text included", function (array $child): void {
    /** @var array<string, mixed> $child */
    $parent = ['facility_query' => true, 'facility' => 'tower', 'parking_instructions_inherit_query' => false, 'parking_instructions' => 'Parent text'];

    expect(parkingOf($child, $parent))->toBe([...DECK_PARKING, 'text' => 'Parent text']);
})->with([
    'nothing of its own' => [[]],
    'the switch off, over values it does not use' => [['parent_parking_override_query' => false, 'facility_query' => true, 'facility' => 'lot', 'parking_facility' => 'lot', 'parking_instructions_inherit_query' => false, 'parking_instructions' => 'Unused']],
]);

it('shows an overriding child the area it chose, or its own building', function (array $child, array $expected): void {
    /** @var array<string, mixed> $child */
    expect(parkingOf(['parent_parking_override_query' => true, ...$child], ['facility_query' => true, 'facility' => 'tower']))->toBe($expected);
})->with([
    'an area' => [['parking_facility' => 'lot'], LOT_PARKING],
    'an area, with its own text' => [['parking_facility' => 'lot', 'parking_instructions_inherit_query' => false, 'parking_instructions' => 'Own text'], [...LOT_PARKING, 'text' => 'Own text']],
    'a building, over an area it does not use' => [['facility_query' => true, 'facility' => 'tower', 'parking_facility' => 'lot'], DECK_PARKING],
]);

it('answers nothing for a location with no building, or whose building names no area', function (): void {
    parkingEntry('points_of_interest', 'annex', ['blueprint' => 'building']);

    expect(parkingOf([]))->toBe(NO_PARKING)
        ->and(parkingOf(['facility_query' => true, 'facility' => 'annex']))->toBe(NO_PARKING);
});
