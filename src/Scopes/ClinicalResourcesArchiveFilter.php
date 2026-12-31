<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * Entry query scope narrowing the `clinical_resources` archive by a text search,
 * a location and an area of expertise, read from the `q`, `location` and
 * `expertise` query parameters (UAMS-Web/uams-statamic#1583).
 *
 * Each parameter is optional and a blank one is no constraint, so the archive with
 * no parameters lists every resource, as `clinical_resource_type` does for `?type=`.
 * Given parameters combine with each other and with the type and provider scopes
 * piped beside this one: a resource must match all of them.
 *
 * - `q` matches the resource's title, case-insensitively.
 * - `location` is a `clinical_locations` entry slug, matched against the
 *   resource's `clinical_locations` field.
 * - `expertise` is a `clinical_expertise` entry slug, matched against the
 *   resource's `clinical_expertise` field.
 *
 * A slug that names no entry matches nothing, so a stale facet link shows the
 * filtered empty state and its reset link rather than the unfiltered archive.
 *
 * The matching runs in PHP over values read from the Stache indexes, so no resource
 * is built (UAMS-Web/aether-clinical#383), and constrains the query to the
 * matching ids. A filter that matches
 * nothing constrains to an id no entry has, so it empties the listing rather than
 * widening it.
 *
 * Example usage on the archive listing tag:
 * ```
 * {{ collection:clinical_resources
 *      query_scope="clinical_resources_archive_filter"
 *      q="{{ get:q }}" location="{{ get:location }}" expertise="{{ get:expertise }}" }}
 * ```
 */
class ClinicalResourcesArchiveFilter extends Scope
{
    /**
     * The collection the scope reads.
     */
    private const string COLLECTION = 'clinical_resources';

    /**
     * An id no entry has, used to empty the result when nothing matches.
     */
    private const string NO_MATCH_SENTINEL = '__no_matching_clinical_resource__';

    /**
     * Apply the search, location and expertise filters to the query.
     *
     * @param  Builder  $query  Entry query builder (modified in place).
     * @param  array<string, mixed>|\ArrayAccess<string, mixed>  $values  Parameters from the collection tag; reads `q`, `location` and `expertise`.
     */
    public function apply(
        $query,
        $values
    ): void {
        // Normalize each parameter; a blank (or non-string) value is no constraint.
        $term = \mb_strtolower($this->stringParameter($values, 'q'));
        $location = $this->stringParameter($values, 'location');
        $expertise = $this->stringParameter($values, 'expertise');
        if ($term === '' && $location === '' && $expertise === '') {
            return;
        }

        // Resolve each facet slug to the entry id a resource stores.
        $locationId = $location === '' ? '' : $this->entryId('clinical_locations', $location);
        $expertiseId = $expertise === '' ? '' : $this->entryId('clinical_expertise', $expertise);

        // Collect the ids of the resources matching every given filter.
        $ids = [];
        if ($locationId !== null && $expertiseId !== null) {
            // Read each column from its index, so no resource is built. The collection tag
            // applies status itself. The id is read as a column too, because a numeric id
            // does not survive as an array key: the builder renumbers those.
            /** @var EntryQueryBuilder $resources */
            $resources = EntryFacade::query();
            $resources->where('collection', self::COLLECTION);

            /** @var Collection<array-key, mixed> $found */
            $found = $resources->pluck('id', 'id');
            /** @var Collection<array-key, mixed> $titles */
            $titles = $resources->pluck('data->title', 'id');
            /** @var Collection<array-key, mixed> $locations */
            $locations = $resources->pluck('data->clinical_locations', 'id');
            /** @var Collection<array-key, mixed> $areas */
            $areas = $resources->pluck('data->clinical_expertise', 'id');

            foreach ($titles as $key => $title) {
                // The title must contain the search term; a title that is not a string contains nothing.
                if ($term !== '' && (! \is_string($title) || ! \str_contains(\mb_strtolower($title), $term))) {
                    continue;
                }

                // The related locations must include the location.
                if ($locationId !== '' && ! \in_array($locationId, $this->ids($locations->get($key)), true)) {
                    continue;
                }

                // The related areas of expertise must include the area.
                if ($expertiseId !== '' && ! \in_array($expertiseId, $this->ids($areas->get($key)), true)) {
                    continue;
                }

                $id = $found->get($key);
                if (\is_string($id) || \is_int($id)) {
                    // A Stache entry id is a string, so the cast changes nothing a test can observe
                    // @pest-mutate-ignore: RemoveStringCast
                    $ids[] = (string) $id;
                }
            }
        }

        // Constrain to the matches, or to no entry when nothing matched.
        $query->whereIn('id', $ids === [] ? [self::NO_MATCH_SENTINEL] : $ids);
    }

    /**
     * The id of the entry with the given slug in a collection, or null when none has it.
     *
     * @param  string  $collection  The collection handle.
     * @param  string  $slug  The entry slug.
     */
    private function entryId(
        string $collection,
        string $slug
    ): ?string {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->where('slug', $slug);

        $entry = $query->first();
        $id = $entry instanceof Entry ? $entry->id() : null;

        // A Stache entry id is a string, so the cast changes nothing a test can observe
        // @pest-mutate-ignore: RemoveStringCast
        return \is_string($id) || \is_int($id) ? (string) $id : null;
    }

    /**
     * A trimmed string parameter, or '' when it is absent or not a string.
     *
     * @param  array<string, mixed>|\ArrayAccess<string, mixed>  $values  Parameters from the collection tag (a `Statamic\Tags\Parameters` at runtime).
     * @param  string  $key  The parameter to read.
     */
    private function stringParameter(
        array|\ArrayAccess $values,
        string $key
    ): string {
        // Antlers coerces a bare `?key` to a bool, which is no value.
        $raw = $values[$key] ?? '';

        return \is_string($raw) ? \trim($raw) : '';
    }

    /**
     * The entry ids in a stored entries value, which is a bare id or a list.
     *
     * @param  mixed  $value  The stored value.
     * @return list<string>
     */
    private function ids(mixed $value): array
    {
        // Wrap a bare id as a one-item list.
        $values = \is_array($value) ? $value : [$value];

        // Keep each non-empty scalar id as a string.
        $ids = [];
        foreach ($values as $item) {
            if (! \is_string($item) && ! \is_int($item)) {
                continue;
            }

            $trimmed = \trim((string) $item);
            // Keeping a blank item instead would add an empty id, which no resolved facet id
            // matches, because a blank facet parameter is no constraint
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            if ($trimmed === '') {
                continue;
            }

            $ids[] = $trimmed;
        }

        return $ids;
    }
}
