<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedParkingService;

/**
 * Registers the own-or-inherited parking computeds on the `clinical_locations` collection,
 * exposing each location's effective parking entity and its name, instructions, directions
 * free/validated flags and map point for templates and structured data.
 *
 * `uams-web/aether-campus` registers the same handles on `points_of_interest` and leaves this
 * collection to the clinical add-on, whose {@see LocationInheritedParkingService} follows a
 * child location to its parent before asking the campus add-on.
 */
final readonly class LocationsInheritedParkingComputedsRegistrar
{
    /**
     * @param  LocationInheritedParkingService  $parking  Resolves the own-or-inherited parking values.
     */
    public function __construct(
        private LocationInheritedParkingService $parking
    ) {}

    /**
     * Register each effective-parking computed on `clinical_locations`.
     */
    public function register(): void
    {
        // Alias the injected resolver for the computed callbacks
        $parking = $this->parking;

        // Map each computed handle to the callback that resolves its value
        $computeds = [
            'resolved_parking_facility' => fn (Entry $entry, mixed $_stored): mixed => $parking->resolveParkingFacility($entry)?->id(),
            'resolved_parking_facility_name' => fn (Entry $entry, mixed $_stored): ?string => $parking->resolveParkingFacilityName($entry),
            'resolved_parking_instructions' => fn (Entry $entry, mixed $_stored): mixed => $parking->resolveParkingInstructions($entry),
            'resolved_directions_from_parking' => fn (Entry $entry, mixed $_stored): mixed => $parking->resolveDirectionsFromParking($entry),
            'resolved_parking_free' => fn (Entry $entry, mixed $_stored): ?bool => $parking->resolveParkingFree($entry),
            'resolved_parking_validated' => fn (Entry $entry, mixed $_stored): ?bool => $parking->resolveParkingValidated($entry),
            'resolved_parking_map' => fn (Entry $entry, mixed $_stored): mixed => $parking->resolveParkingMap($entry),
        ];

        // Register every computed on the clinical locations
        foreach ($computeds as $handle => $callback) {
            Collection::computed('clinical_locations', $handle, $callback);
        }
    }
}
