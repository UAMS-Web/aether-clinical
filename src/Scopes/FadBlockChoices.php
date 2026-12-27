<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Parameters;

/**
 * A query scope that narrows a Find-a-Doc list block to what its editor chose
 * (UAMS-Web/aether-clinical#276).
 *
 * The WordPress Find-a-Doc blocks combine their choices one way, and this scope does the same:
 *
 * - The entries the editor picked by name (`fad_ids`) are always in the list.
 * - The other choices are filters. A filter holds any of its values, and an entry must pass every
 *   filter that is set, so a block that names two regions and a location type lists the locations of
 *   that type in either region. Their entries are added to the picked ones.
 * - A block with no choice at all is not narrowed, which is how a block saved before it had these
 *   choices keeps listing everything. A block with a choice that selects nothing lists nothing.
 *
 * The caller names the collection and passes each choice as a comma-separated list of ids or as an array:
 *
 * | Collection          | Picked entries | Filters                                                        |
 * | ------------------- | -------------- | -------------------------------------------------------------- |
 * | `clinical_locations`| `fad_ids`      | `fad_types`, `fad_regions`, `fad_expertise`                    |
 * | `people`            | `fad_ids`      | `fad_locations`, `fad_regions`, `fad_expertise`, `fad_groups`  |
 *
 * Example usage in a template:
 * ```
 * {{ collection:people query_scope="fad_block_choices" fad_collection="people" fad_ids="{{ providers | pluck:'id' | implode:',' }}" }}
 * ```
 *
 * The scope resolves the ids that qualify with one lookup on the collection and constrains the caller's
 * query to them. The caller's other conditions (published, not Editors Only, eligible) still apply on top,
 * so a picked entry that fails one of them stays out.
 */
class FadBlockChoices extends Scope
{
    /**
     * Apply the scope to the query.
     *
     * @param  Builder  $query  The block's collection query builder.
     * @param  array<string, mixed>|Parameters  $values  The tag parameters, including `fad_collection` and the choices.
     * @return Builder The modified query.
     */
    public function apply(
        $query,
        $values
    ) {
        // The collection tag hands the scope its parameters as an object that is not an array
        $values = $values instanceof Parameters ? $values->all() : $values;

        // The collection decides which filters exist and which fields they read
        $collection = $values['fad_collection'] ?? null;

        if ($collection !== 'clinical_locations' && $collection !== 'people') {
            return $query;
        }

        // The entries picked by name, and each filter that has a value
        $picked = $this->idsFrom($values['fad_ids'] ?? []);
        $filters = $this->filtersFor($collection, $values);

        // No choice at all: the block keeps listing what it listed before it had these choices
        if ($picked === [] && $filters === []) {
            return $query;
        }

        // The picked entries, plus the ones that pass every filter that is set
        $ids = $filters === [] ? $picked : array_merge($picked, $this->idsPassing($collection, $filters));

        // An empty list overlaps nothing, so a choice that selects nothing lists nothing
        $query->whereIn('id', array_values(array_unique($ids)));

        return $query;
    }

    /**
     * The filters that carry a value, keyed by the parameter that held it.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, list<string>>
     */
    private function filtersFor(string $collection, array $values): array
    {
        // Each collection has its own filters
        $parameters = $collection === 'people'
            ? ['fad_locations', 'fad_regions', 'fad_expertise', 'fad_groups']
            : ['fad_types', 'fad_regions', 'fad_expertise'];

        $filters = [];

        foreach ($parameters as $parameter) {
            $ids = $this->idsFrom($values[$parameter] ?? []);

            if ($ids !== []) {
                $filters[$parameter] = $ids;
            }
        }

        return $filters;
    }

    /**
     * The ids of the collection's entries that pass every filter.
     *
     * @param  array<string, list<string>>  $filters
     * @return list<string>
     */
    private function idsPassing(string $collection, array $filters): array
    {
        /** @var EntryQueryBuilder $lookup */
        $lookup = EntryFacade::query();
        $lookup->where('collection', $collection);

        foreach ($filters as $parameter => $ids) {
            match ($parameter) {
                // A person's regions are computed from their locations, so the regions scope resolves them
                'fad_regions' => $collection === 'people'
                    ? (new OntologyOverlapRegions)->apply($lookup, ['regions' => $ids])
                    : $lookup->whereJsonOverlaps('regions', $this->termCandidates($ids, 'regions')),
                'fad_types' => $lookup->whereJsonOverlaps('location_types', $this->termCandidates($ids, 'location_types')),
                'fad_locations' => $lookup->whereJsonOverlaps('clinical_locations', $ids),
                'fad_groups' => $lookup->whereJsonOverlaps('people_groups', $ids),
                default => $lookup->whereJsonOverlaps('expertise', $ids),
            };
        }

        /** @var iterable<int, mixed> $entries */
        $entries = $lookup->get();

        $found = [];

        foreach ($entries as $entry) {
            $id = $entry instanceof Entry ? $entry->id() : null;

            if (is_string($id) || is_int($id)) {
                $found[] = (string) $id;
            }
        }

        return $found;
    }

    /**
     * Both forms a term can be stored in: the bare slug and the `taxonomy::slug` reference.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function termCandidates(array $ids, string $taxonomy): array
    {
        $prefix = $taxonomy.'::';
        $candidates = [];

        foreach ($ids as $id) {
            // Drop the taxonomy prefix to reach the slug
            $slug = str_starts_with($id, $prefix) ? substr($id, strlen($prefix)) : $id;

            $candidates[] = $slug;
            $candidates[] = $prefix.$slug;
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Normalize a choice to a list of ids, dropping empty segments.
     *
     * @return list<string>
     */
    private function idsFrom(mixed $value): array
    {
        // A `implode` from the template arrives as a comma-separated string
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        $ids = [];

        foreach ($value as $id) {
            if (is_scalar($id) && (string) $id !== '') {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }
}
