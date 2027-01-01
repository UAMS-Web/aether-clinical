<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;
use UAMSWeb\Aether\Clinical\Support\Resources\ResourceList;
use UAMSWeb\Aether\Clinical\Support\Resources\ResourceListFilter;

/**
 * Entry query scope narrowing the `clinical_resources` archive by the values of its query
 * string (UAMS-Web/uams-statamic#1583, UAMS-Web/aether-clinical#459).
 *
 * Each parameter is optional and a blank one is no constraint. Given parameters combine: a
 * resource must match all of them.
 *
 * - `q` matches the resource's title, case-insensitively.
 * - `type` is a blueprint handle, or a list of them.
 * - `location`, `expertise`, `condition` and `treatment` are entry slugs, matched against the
 *   resource's related entries. A slug that names no entry matches nothing, so a stale link
 *   shows the filtered empty state rather than the unfiltered archive.
 * - `provider` is a person slug. A slug naming nobody with a public page is no constraint.
 *
 * The matching runs in PHP over values read from the Stache indexes, so no resource is built
 * (UAMS-Web/aether-clinical#383). A filter that matches nothing constrains to an id no entry
 * has, so it empties the listing rather than widening it.
 *
 * Example usage on the archive listing tag:
 * ```
 * {{ collection:clinical_resources query_scope="clinical_resources_archive_filter" :q="get:q" :type="get:type" }}
 * ```
 */
class ClinicalResourcesArchiveFilter extends Scope
{
    /**
     * An id no entry has, used to empty the result when nothing matches.
     */
    private const string NO_MATCH_SENTINEL = '__no_matching_clinical_resource__';

    public function __construct(
        private readonly ResourceList $list
    ) {}

    /**
     * Apply the filters to the query.
     *
     * @param  Builder  $query  Entry query builder (modified in place).
     * @param  array<string, mixed>|\ArrayAccess<string, mixed>  $values  Parameters from the collection tag.
     */
    public function apply(
        $query,
        $values
    ): void {
        // `q` arrives from the `get` variable, HTML-encoded
        $values['q'] = ProviderListFilter::decode($values['q'] ?? null);
        $filter = ResourceListFilter::from($values);

        // Nothing chosen, or only a provider slug naming nobody, leaves nothing to constrain
        $wanted = $this->list->wanted($filter);
        if ($wanted === [] && $filter->term === '' && $filter->types === []) {
            return;
        }

        $ids = [];
        foreach ($this->list->rows() as $id => $row) {
            if ($this->list->matches($row, $filter, $wanted)) {
                $ids[] = (string) $id;
            }
        }

        $query->whereIn('id', $ids === [] ? [self::NO_MATCH_SENTINEL] : $ids);
    }
}
