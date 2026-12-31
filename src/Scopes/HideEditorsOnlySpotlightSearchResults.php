<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;

/**
 * Leaves the spotlights of providers without a public profile page out of search results for a reader who may
 * not open them. The add-on appends it to `aether-search.always_scope`.
 */
final class HideEditorsOnlySpotlightSearchResults extends Scope
{
    /**
     * Scope handle the search results listing passes as `query_scope`.
     *
     * @var string
     */
    protected static $handle = 'hide_editors_only_spotlight_search_results';

    /**
     * Leave the hidden spotlights out of the results a reader may not open.
     *
     * @param  mixed  $query  The search query, or any value when the scope is not bound to one
     * @param  mixed  $values  The tag parameters (unused)
     */
    public function apply(mixed $query, mixed $values): void
    {
        if (! $query instanceof Builder) {
            return;
        }

        $spotlights = app(HiddenSpotlights::class);

        if ($spotlights->mayOpen()) {
            return;
        }

        $ids = $spotlights->ids();

        if ($ids !== []) {
            $query->whereNotIn('id', $ids);
        }
    }
}
