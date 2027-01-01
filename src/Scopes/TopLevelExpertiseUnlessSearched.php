<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\Clinical\Support\Trees\TreeParents;

/**
 * With no search term, narrows the Areas of Expertise list to the top-level areas, as the
 * Find-a-Doc archive lists them (UAMS-Web/aether-clinical#460). A search, which
 * {@see ExpertiseByAssociatedOntologySearch} applies, also finds areas inside another area.
 *
 * ```
 * {{ collection:clinical_expertise query_scope="top_level_expertise_unless_searched" q="{get:q}" }}
 * ```
 */
class TopLevelExpertiseUnlessSearched extends Scope
{
    /**
     * Leave out the areas inside another area, unless a search is active.
     *
     * @param  Builder  $query  The query builder instance.
     * @param  array<string, mixed>  $values  Parameters from the collection tag; reads `q`.
     * @return Builder The modified query.
     */
    public function apply(
        $query,
        $values
    ) {
        $raw = $values['q'] ?? '';
        if (\is_string($raw) && \trim($raw) !== '') {
            return $query;
        }

        // An area with a parent in the collection's tree is inside another area
        $query->whereNotIn('id', \array_map(\strval(...), \array_keys(TreeParents::of('clinical_expertise'))));

        return $query;
    }
}
