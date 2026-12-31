<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;

/**
 * Entry query scope narrowing the `clinical_locations` archive by a title search,
 * location types, Arkansas regions and an area of expertise, read from the `q`,
 * `type`, `region` and `expertise` parameters (UAMS-Web/uams-statamic#1579,
 * UAMS-Web/aether-clinical#457). {@see LocationListFilter} says what matches.
 *
 * A region is one of the location's resolved regions: a location contained within a
 * facility takes the facility's (`LocationInheritedAddressService`), so the stored
 * `regions` field alone would miss it.
 *
 * The matching runs in PHP over the collection and constrains the query to the
 * matching ids, because the resolved regions are not a stored field the query
 * builder can read. A filter that matches nothing constrains to an id no entry has,
 * so it empties the listing rather than widening it.
 *
 * Example usage on the archive listing tag:
 * ```
 * {{ collection:clinical_locations
 *      query_scope="clinical_locations_archive_filter"
 *      :q="get:q" :region="get:region" :type="get:type" :expertise="get:expertise" }}
 * ```
 */
class ClinicalLocationsArchiveFilter extends Scope
{
    /**
     * The collection the scope reads.
     */
    private const string COLLECTION = 'clinical_locations';

    /**
     * An id no entry has, used to empty the result when nothing matches.
     */
    private const string NO_MATCH_SENTINEL = '__no_matching_clinical_location__';

    /**
     * @param  LocationInheritedAddressService  $addresses  Resolves a location's regions, inherited ones included.
     */
    public function __construct(
        private readonly LocationInheritedAddressService $addresses
    ) {}

    /**
     * Apply the filters to the query.
     *
     * @param  Builder  $query  Entry query builder (modified in place).
     * @param  array<string, mixed>|\ArrayAccess<string, mixed>  $values  Parameters from the collection tag; reads `q`, `type`, `region` and `expertise`.
     */
    public function apply(
        $query,
        $values
    ): void {
        $filter = LocationListFilter::from(
            $values['q'] ?? null,
            $values['type'] ?? null,
            $values['region'] ?? null,
            $values['expertise'] ?? null
        );
        if ($filter->isEmpty()) {
            return;
        }

        // Collect the ids of the locations matching every given filter.
        $ids = [];
        foreach ($this->locations() as $location) {
            $id = $location->id();
            if ((\is_string($id) || \is_int($id)) && $filter->matches($location, $this->addresses->resolveRegionSlugs($location))) {
                // A Stache entry id is a string, so the cast changes nothing a test can observe
                // @pest-mutate-ignore: RemoveStringCast
                $ids[] = (string) $id;
            }
        }

        // Constrain to the matches, or to no entry when nothing matched.
        $query->whereIn('id', $ids === [] ? [self::NO_MATCH_SENTINEL] : $ids);
    }

    /**
     * Every entry in the locations collection.
     *
     * @return iterable<int, Entry>
     */
    private function locations(): iterable
    {
        // One query over the collection; the collection tag applies status itself.
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);

        /** @var iterable<int, Entry> $locations */
        $locations = $query->get();

        return $locations;
    }
}
