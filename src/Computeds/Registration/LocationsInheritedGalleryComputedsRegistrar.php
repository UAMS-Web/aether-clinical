<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Contracts\Assets\Asset;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedGalleryService;

/**
 * Registers the `clinical_locations` computeds `resolved_wayfinding_image` and
 * `resolved_gallery_image`, the photos a profile shows: the location's own, or its parent's
 * when it does not override them (UAMS-Web/aether-clinical#483, UAMS-Web/uams-statamic#1578). See {@see LocationInheritedGalleryService}.
 */
final readonly class LocationsInheritedGalleryComputedsRegistrar
{
    /**
     * @param  LocationInheritedGalleryService  $galleries  Resolves the own-or-inherited photos for a location.
     */
    public function __construct(
        private LocationInheritedGalleryService $galleries
    ) {}

    /**
     * Register the photo computeds on the `clinical_locations` collection.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callback
        $service = $this->galleries;

        // Register the gallery assets, resolved from the location or the parent it inherits from
        Collection::computed(
            'clinical_locations',
            'resolved_gallery_image',
            /** @return list<Asset> */
            fn (Entry $entry, mixed $_stored): array => $service->resolveGallery($entry)
        );

        // Register the wayfinding photo, resolved the same way
        Collection::computed(
            'clinical_locations',
            'resolved_wayfinding_image',
            /** @return list<Asset> */
            fn (Entry $entry, mixed $_stored): array => $service->resolveWayfinding($entry)
        );
    }
}
