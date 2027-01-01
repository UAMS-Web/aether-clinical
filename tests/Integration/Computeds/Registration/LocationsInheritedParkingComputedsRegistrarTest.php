<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Stache\Repositories\CollectionRepository;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedParkingComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedParkingService;

covers(LocationsInheritedParkingComputedsRegistrar::class);

/**
 * The parking registrar adds the seven own-or-inherited parking computeds to `clinical_locations`,
 * each answering from the campus add-on's resolver (UAMS-Web/aether-clinical#95).
 *
 * The collection repository is emptied of computed callbacks first, so only what this
 * registrar adds is read back, and the resolver is a stub with a distinct answer per method.
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Registration/LocationsInheritedParkingComputedsRegistrarTest.php
 */

/**
 * Register the parking computeds with a resolver stub, and return the callbacks they added.
 *
 * @param  ?Entry  $facility  The parking facility the stub resolves.
 * @return array<string, mixed> The callbacks by scoped key.
 */
function parkingRegistrarCallbacks(?Entry $facility): array
{
    $parking = Mockery::mock(ResolvesFacilityParking::class);
    $parking->shouldReceive('resolveParkingFacility')->andReturn($facility);
    $parking->shouldReceive('resolveParkingFacilityName')->andReturn('Lot 5');
    $parking->shouldReceive('resolveParkingInstructions')->andReturn('Take a ticket.');
    $parking->shouldReceive('resolveDirectionsFromParking')->andReturn('Walk north.');
    $parking->shouldReceive('resolveParkingFree')->andReturn(true);
    $parking->shouldReceive('resolveParkingValidated')->andReturn(false);

    $repository = mustBe(CollectionRepository::class, Collection::getFacadeRoot(), 'the collection repository');
    $callbacks = new ReflectionProperty($repository, 'computedFieldCallbacks');
    $callbacks->setValue($repository, []);

    new LocationsInheritedParkingComputedsRegistrar(new LocationInheritedParkingService($parking, app(LocationInheritedAddressService::class)))->register();

    return mustBeStringKeyed($callbacks->getValue($repository), 'the computed callbacks');
}

it('registers each parking computed on the clinical locations, answering from the resolver', function (): void {
    $facility = Mockery::mock(Entry::class);
    $facility->shouldReceive('id')->andReturn('facility-1');
    $facility->shouldReceive('get')->with('map')->andReturn(['lat' => 1, 'lng' => 2]);

    $callbacks = parkingRegistrarCallbacks($facility);
    // A location at the top of the tree, with nothing stored
    $location = Mockery::mock(Entry::class);
    $location->shouldReceive('get')->andReturnNull();
    $location->shouldReceive('id')->andReturn('clinic');
    $location->shouldReceive('blueprint')->andReturnNull();
    $values = array_map(fn (mixed $callback): mixed => is_callable($callback) ? $callback($location, null) : 'not callable', $callbacks);

    expect($values)->toBe([
        'clinical_locations.resolved_parking_facility' => 'facility-1',
        'clinical_locations.resolved_parking_facility_name' => 'Lot 5',
        'clinical_locations.resolved_parking_instructions' => 'Take a ticket.',
        'clinical_locations.resolved_directions_from_parking' => 'Walk north.',
        'clinical_locations.resolved_parking_free' => true,
        'clinical_locations.resolved_parking_validated' => false,
        'clinical_locations.resolved_parking_map' => ['lat' => 1, 'lng' => 2],
    ]);
});

it('resolves no parking facility id when the location has no parking facility', function (): void {
    $callback = parkingRegistrarCallbacks(null)['clinical_locations.resolved_parking_facility'] ?? null;

    $location = Mockery::mock(Entry::class);
    $location->shouldReceive('get', 'blueprint')->andReturnNull();
    $location->shouldReceive('id')->andReturn('clinic');

    expect(is_callable($callback) ? $callback($location, null) : 'not callable')->toBeNull();
});
