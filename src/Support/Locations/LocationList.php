<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Locations;

use Illuminate\Support\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;
use UAMSWeb\Aether\Clinical\Support\Trees\TreeParents;

/**
 * The practice locations as the list filters them (UAMS-Web/aether-clinical#510).
 *
 * Every value is read from the Stache indexes and the collection's tree, so no location and no
 * facility is loaded. A row's regions are the ones
 * {@see LocationInheritedAddressService::resolveRegionSlugs()} gives for the location, by the
 * same rules: a change to either belongs in both, and `LocationListTest` compares them.
 */
final class LocationList
{
    /**
     * The collection the list reads.
     */
    private const string COLLECTION = 'clinical_locations';

    /**
     * The collection a location's facility is in.
     */
    private const string FACILITIES = 'points_of_interest';

    /**
     * The blueprint whose entries inherit from the location they are inside.
     */
    private const string BLUEPRINT = 'location';

    /**
     * The locations as the values the filters read, every one whatever its status unless
     * narrowed, in the query's order.
     *
     * @param  (\Closure(EntryQueryBuilder): void)|null  $narrow  Further constraints on the query.
     * @return list<array{id: string, title: string, types: list<string>, regions: list<string>, expertise: list<string>}>
     */
    public function rows(?\Closure $narrow = null): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);
        if ($narrow instanceof \Closure) {
            $narrow($query);
        }

        // The id is read as a column too, because a numeric id does not survive as an array key
        $ids = $this->column($query, 'id');
        $titles = $this->column($query, 'data->title');
        $types = $this->column($query, 'data->location_types');
        $expertise = $this->column($query, 'data->expertise');
        $regions = $this->regions();

        $rows = [];
        foreach ($ids as $key => $id) {
            if (! \is_string($id)) {
                continue;
            }

            $title = $titles->get($key);
            $rows[] = [
                'id' => $id,
                'title' => \is_string($title) ? $title : '',
                'types' => LocationListFilter::slugs($types->get($key)),
                'regions' => $regions[$id] ?? [],
                'expertise' => LocationListFilter::strings($expertise->get($key)),
            ];
        }

        return $rows;
    }

    /**
     * The ids of the locations in any of the given regions, by the regions that apply to each
     * one and not by the ones it stores.
     *
     * @param  list<string>  $regions  Slugs, or `regions::slug` references.
     * @return list<string>
     */
    public function idsInRegions(array $regions): array
    {
        $wanted = LocationListFilter::slugs($regions);

        $ids = [];
        foreach ($this->regions() as $id => $slugs) {
            if (\array_intersect($slugs, $wanted) !== []) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    /**
     * Each location's region slugs, its own or the ones it takes from the facility or the
     * location it is inside.
     *
     * @return array<array-key, list<string>> Keyed by location id.
     */
    private function regions(): array
    {
        // Every location, because a listed one can take its regions from one that is not listed
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);

        $columns = [];
        foreach ([
            'blueprint' => 'blueprint',
            'regions' => 'data->regions',
            'override' => 'data->parent_address_override_query',
            'street' => 'data->'.LocationInheritedAddressService::GROUP_OVERRIDE[LocationInheritedAddressService::GROUP_STREET],
            'own_facility' => 'data->'.LocationInheritedAddressService::GROUP_OVERRIDE[LocationInheritedAddressService::GROUP_FACILITY],
            'in_facility' => 'data->facility_query',
            'facility' => 'data->facility',
        ] as $name => $column) {
            $columns[$name] = $this->column($query, $column);
        }

        $locations = [];
        foreach ($this->column($query, 'id') as $key => $id) {
            if (\is_string($id)) {
                $locations[$id] = \array_map(static fn (Collection $values): mixed => $values->get($key), $columns);
            }
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::FACILITIES);

        $facilityRegions = $this->column($query, 'data->regions');
        $facilities = [];
        foreach ($this->column($query, 'id') as $key => $id) {
            if (\is_string($id)) {
                $facilities[$id] = $facilityRegions->get($key);
            }
        }

        $parents = TreeParents::of(self::COLLECTION);

        $regions = [];
        foreach (\array_keys($locations) as $id) {
            $regions[$id] = $this->regionSlugs((string) $id, $locations, $facilities, $parents);
        }

        return $regions;
    }

    /**
     * One location's region slugs, found by going up from it to the location that owns them.
     *
     * @param  array<array-key, array<string, mixed>>  $locations  Every location's stored values, keyed by id.
     * @param  array<array-key, mixed>  $facilities  Every facility's stored regions, keyed by id.
     * @param  array<array-key, string>  $parents  The result of `TreeParents::of()`.
     * @return list<string>
     */
    private function regionSlugs(
        string $id,
        array $locations,
        array $facilities,
        array $parents
    ): array {
        // A tree has no cycle, so going up always ends
        while (true) {
            $location = $locations[$id];
            $parent = $parents[$id] ?? null;
            // Only a location inherits, and only from another one
            $inherits = $parent !== null
                && $location['blueprint'] === self::BLUEPRINT
                && ($locations[$parent]['blueprint'] ?? null) === self::BLUEPRINT;

            if ((! $inherits || ($location['override'] && $location['own_facility'])) && $location['in_facility']) {
                $facility = \is_array($location['facility']) ? ($location['facility'][0] ?? null) : $location['facility'];

                $slugs = $this->unique(\is_string($facility) ? ($facilities[$facility] ?? null) : null);

                // A facility with no region leaves the question to the location
                if ($slugs !== []) {
                    return $slugs;
                }
            }

            if (! $inherits || ($location['override'] && $location['street'])) {
                return $this->unique($location['regions']);
            }

            $id = $parent;
        }
    }

    /**
     * The slugs in a stored regions value, each once.
     *
     * @return list<string>
     */
    private function unique(mixed $regions): array
    {
        return \array_values(\array_unique(LocationListFilter::slugs($regions)));
    }

    /**
     * One column of a query's entries, read from its index and keyed by entry id.
     *
     * @return Collection<array-key, mixed>
     */
    private function column(
        EntryQueryBuilder $query,
        string $column
    ): Collection {
        /** @var Collection<array-key, mixed> $values */
        $values = $query->pluck($column, 'id');

        return $values;
    }
}
