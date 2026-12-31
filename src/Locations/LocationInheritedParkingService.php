<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Locations;

use Statamic\Entries\Entry;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;

/**
 * Resolves the parking information a `clinical_locations` profile shows, its map included
 * (UAMS-Web/aether-clinical#547).
 *
 * A child location shows its parent's parking information, text the parent wrote itself included,
 * unless it overrides it (`parent_parking_override_query`), as the field's instructions say and as
 * Find-a-Doc does. The location that owns the information then answers through the
 * campus add-on's {@see ResolvesFacilityParking}: from the parking area of the building it is in,
 * or from its own values where it turns an inherit switch off.
 */
final readonly class LocationInheritedParkingService implements ResolvesFacilityParking
{
    /**
     * The toggle a child sets to use its own parking information.
     */
    private const string OVERRIDE = 'parent_parking_override_query';

    /**
     * @param  ResolvesFacilityParking  $parking  Resolves parking through the building or the location's own choice.
     * @param  LocationInheritedAddressService  $addresses  Finds the parent location a child inherits from.
     */
    public function __construct(
        private ResolvesFacilityParking $parking,
        private LocationInheritedAddressService $addresses
    ) {}

    /**
     * The parking area entry, or null.
     */
    public function resolveParkingFacility(Entry $entry): ?Entry
    {
        return $this->parking->resolveParkingFacility($this->source($entry));
    }

    /**
     * The parking area's name, or null.
     */
    public function resolveParkingFacilityName(Entry $entry): ?string
    {
        return $this->parking->resolveParkingFacilityName($this->source($entry));
    }

    /**
     * The parking instructions, as stored.
     */
    public function resolveParkingInstructions(Entry $entry): mixed
    {
        $owner = $this->owner($entry);

        // The owner's own text wins over the area it chose
        return $owner->get('parking_instructions_inherit_query') === false
            ? $owner->get('parking_instructions')
            : $this->parking->resolveParkingInstructions($this->source($owner));
    }

    /**
     * The directions from the parking area, as stored.
     */
    public function resolveDirectionsFromParking(Entry $entry): mixed
    {
        $owner = $this->owner($entry);

        // The owner's own text wins over the area it chose
        return $owner->get('directions_from_parking_inherit_query') === false
            ? $owner->get('directions_from_parking')
            : $this->parking->resolveDirectionsFromParking($this->source($owner));
    }

    /**
     * Whether the parking area is free, or null when it is not known.
     */
    public function resolveParkingFree(Entry $entry): ?bool
    {
        return $this->parking->resolveParkingFree($this->source($entry));
    }

    /**
     * Whether the parking area validates parking, or null when it is not known.
     */
    public function resolveParkingValidated(Entry $entry): ?bool
    {
        return $this->parking->resolveParkingValidated($this->source($entry));
    }

    /**
     * The parking area's map point, as stored, or null.
     */
    public function resolveParkingMap(Entry $entry): mixed
    {
        return $this->resolveParkingFacility($entry)?->get('map');
    }

    /**
     * The entry the campus add-on resolves the parking area from.
     *
     * It is the owner, except for a child that overrides its parent and names a parking area without
     * sitting in a building of its own: such a child is not asked whether it has parking, and the
     * campus add-on reads an unanswered question as "ask the parent".
     */
    private function source(Entry $location): Entry
    {
        $owner = $this->owner($location);

        if ($owner->get('facility_query') || ! $this->addresses->resolveParentLocation($owner) instanceof Entry) {
            return $owner;
        }

        $area = $owner->augmentedValue('parking_facility');
        $area = $area instanceof Value ? $area->value() : $area;

        return $area instanceof Entry ? $area : $owner;
    }

    /**
     * The location whose parking information a location shows: itself, or the parent it follows.
     */
    private function owner(Entry $location): Entry
    {
        // An overriding child answers for itself
        if ($location->get(self::OVERRIDE)) {
            return $location;
        }

        // The tree is one level deep, so the parent is the top
        return $this->addresses->resolveParentLocation($location) ?? $location;
    }
}
