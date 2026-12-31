<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderList;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;

/**
 * Entry query scope narrowing the provider list by the values of its query string
 * (UAMS-Web/aether-clinical#458). Which providers are listed at all, and what each filter
 * matches, is `ProviderList`'s.
 *
 * ```
 * {{ collection:people query_scope="clinical_providers_archive_filter" :chosen="get" }}
 * ```
 */
class ClinicalProvidersArchiveFilter extends Scope
{
    /**
     * An id no entry has, used to empty the result when nothing matches.
     */
    private const string NO_MATCH_SENTINEL = '__no_matching_clinical_provider__';

    public function __construct(
        private readonly ProviderList $list
    ) {}

    /**
     * @param  Builder  $query  Entry query builder (modified in place).
     * @param  array<string, mixed>  $values  The tag's parameters; `chosen` is the query string.
     */
    public function apply(
        $query,
        $values
    ): void {
        /** @var array<string, mixed> $chosen */
        $chosen = \is_array($values['chosen'] ?? null) ? $values['chosen'] : [];
        $filter = ProviderListFilter::from($chosen);
        $wanted = $this->list->wanted($filter);

        $ids = [];
        foreach ($this->list->rows() as $id => $row) {
            if ($this->list->matches($row, $filter, $wanted)) {
                $ids[] = (string) $id;
            }
        }

        $query->whereIn('id', $ids === [] ? [self::NO_MATCH_SENTINEL] : $ids);
    }
}
