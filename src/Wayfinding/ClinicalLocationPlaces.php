<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Wayfinding;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteContract;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Computeds\Ontology\ImpliedOntologyComputedValues;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;

/**
 * Supplies the published clinical locations to `uams-web/aether-campus-wayfinding` as places (UAMS-Web/aether-clinical#340).
 *
 * Each place is an array of the arguments of the wayfinding add-on's `SuppliedPlace`, so this class
 * names none of that add-on's types and the add-on stays optional. The provider builds the value
 * objects from these arrays when the wayfinding add-on is installed.
 *
 * - **Listed:** a published location of the current site that is not "Editors Only".
 * - **Point:** the location's entrance, from `LocationInheritedAddressService::resolvePlacePoint()`. A
 *   mobile unit has none, because its profile shows no pin. A location with no building and no pin has none either.
 * - **Link:** `coterminousBuilding` is the linked building's id, given only by the location that names it.
 * - **Search words:** the location's generic name, its alternate names that are not turned off, and the names
 *   of its services that are not "Editors Only" (UAMS-Web/aether-clinical#348).
 */
final readonly class ClinicalLocationPlaces
{
    /**
     * @param  LocationInheritedAddressService  $addresses  Resolves each location's point and building link.
     * @param  ImpliedOntologyComputedValues  $ontology  Resolves each location's services.
     */
    public function __construct(
        private LocationInheritedAddressService $addresses,
        private ImpliedOntologyComputedValues $ontology
    ) {}

    /**
     * The places of the current site as instances of the wayfinding add-on's `SuppliedPlace`.
     *
     * The search words are passed only to a `SuppliedPlace` that takes them: an unknown named argument
     * is an error, and the wayfinding add-on would then list none of this source's places.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class  The installed `SuppliedPlace`.
     * @return list<T>
     */
    public function suppliedAs(string $class): array
    {
        $takesKeywords = property_exists($class, 'keywords');
        $supplied = [];

        foreach ($this->places() as $arguments) {
            if (! $takesKeywords) {
                unset($arguments['keywords']);
            }

            $supplied[] = new $class(...$arguments);
        }

        return $supplied;
    }

    /**
     * The places of the current site.
     *
     * @return list<array{id: string, title: string, url: string|null, lat: float|null, lng: float|null, coterminousBuilding: string|null, keywords: list<string>}>
     */
    public function places(): array
    {
        // Read every published location of the current site
        /** @var SiteContract $site */
        $site = Site::current();

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', 'clinical_locations');
        $query->where('site', $site->handle());
        $query->where('published', true);

        /** @var Collection<int, Entry> $locations */
        $locations = $query->get();

        // Map each listable location to a place
        $places = [];

        foreach ($locations as $location) {
            $place = $this->place($location);

            if ($place !== null) {
                $places[] = $place;
            }
        }

        return $places;
    }

    /**
     * One location as a place, or null when it is not listed.
     *
     * @return array{id: string, title: string, url: string|null, lat: float|null, lng: float|null, coterminousBuilding: string|null, keywords: list<string>}|null
     */
    private function place(Entry $location): ?array
    {
        // A place needs an id and a name to be found by
        $id = $location->id();
        $title = $location->get('title');

        if (! is_string($id) || $id === '' || ! is_string($title) || trim($title) === '') {
            return null;
        }

        // Leave out a location that is not public
        if ($location->get('editors_only') === true) {
            return null;
        }

        // A mobile unit shows no pin, so it has no point
        $point = $location->value('is_mobile_unit') === true
            ? null
            : $this->point($this->addresses->resolvePlacePoint($location));

        $url = $location->url();

        return [
            'id' => $id,
            'title' => trim($title),
            'url' => is_string($url) && $url !== '' ? $url : null,
            'lat' => $point['lat'] ?? null,
            'lng' => $point['lng'] ?? null,
            'coterminousBuilding' => $this->addresses->ownsCoterminousLink($location)
                ? $this->addresses->resolveCoterminousFacilityId($location)
                : null,
            'keywords' => $this->keywords($location, trim($title)),
        ];
    }

    /**
     * The other words a visitor may find a location by: its generic name, its alternate names and the
     * names of its services, without blanks, repeats or its own title.
     *
     * @return list<string>
     */
    private function keywords(
        Entry $location,
        string $title
    ): array {
        $words = [$location->get('generic_name')];

        // An alternate name turned off in the Control Panel is not searched
        $alternates = $location->get('alternate_name');
        foreach (is_array($alternates) ? $alternates : [] as $row) {
            if (is_array($row) && ($row['enabled'] ?? true) !== false) {
                $words[] = $row['text'] ?? null;
            }
        }

        foreach ($this->ontology->resolveImpliedServices($location) as $service) {
            if ($service->get('editors_only') !== true) {
                $words[] = $service->get('title');
            }
        }

        $kept = [];
        foreach ($words as $word) {
            $word = is_string($word) ? trim($word) : '';

            if ($word !== '' && $word !== $title && ! in_array($word, $kept, true)) {
                $kept[] = $word;
            }
        }

        return $kept;
    }

    /**
     * A stored map value as a latitude and longitude, or null when it holds neither as a number in range.
     *
     * @return array{lat: float, lng: float}|null
     */
    private function point(mixed $value): ?array
    {
        // Read a stored `lat` and `lng`
        if (! is_array($value) || ! is_numeric($value['lat'] ?? null) || ! is_numeric($value['lng'] ?? null)) {
            return null;
        }

        $lat = (float) $value['lat'];
        $lng = (float) $value['lng'];

        // Refuse a coordinate that is not on the globe
        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return null;
        }

        return ['lat' => $lat, 'lng' => $lng];
    }
}
