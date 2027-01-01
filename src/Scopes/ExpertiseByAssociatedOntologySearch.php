<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Scopes;

use Illuminate\Support\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;
use UAMSWeb\Aether\Clinical\Support\ReplicatorSetFlattener;

/**
 * A query scope powering the faceted search on the Areas of Expertise collection
 * index (`/expertise`, UAMS-Web/uams-statamic-archive#1440). Given a visitor's free-text `q`, it narrows the
 * `clinical_expertise` listing to the entries that match the term by their own
 * `title` or `alternate_name` (UAMS-Web/aether-clinical#360), or whose associated
 * conditions or services do.
 *
 * The term is resolved to the ids of matching `clinical_conditions` /
 * `clinical_services` entries: a case-insensitive substring match on `title` OR
 * on any `alternate_name` replicator row (flattened by the same
 * {@see ReplicatorSetFlattener}, copied from the one the site's search transformers use,): then the listing
 * is filtered to the Areas of Expertise whose `clinical_conditions` OR
 * `clinical_services` field overlaps those ids, or whose own name matches. The
 * legs are OR-ed inside a single nested `where` group so the disjunction cannot
 * leak into an outer conjunction, mirroring {@see OntologyOverlapSpecialInterests}.
 *
 * Filter semantics:
 * - A blank `q` leaves the listing unfiltered (no active search).
 * - A non-blank `q` that matches no name, condition or service surfaces NO Areas of
 *   Expertise (an empty listing) rather than silently widening to all: a
 *   sentinel id that overlaps nothing forces the empty set.
 *
 * The per-entry `searchable` gate (UAMS-Web/uams-statamic-archive#1060, UAMS-Web/uams-statamic-archive#1489) excludes a condition/service
 * whose `searchable` toggle is explicitly `false` from this facet index: it never
 * surfaces an Area of Expertise through the search. An Area of Expertise with the
 * toggle off is likewise not matched by its own name. A missing/null `searchable`
 * keeps the established default (participating), so existing conditions/services
 * are unaffected.
 *
 * Example usage on the index listing tag:
 * ```
 * {{ collection:clinical_expertise
 *      query_scope="expertise_by_associated_ontology_search"
 *      q="{{ get:q }}" }}
 * ```
 */
class ExpertiseByAssociatedOntologySearch extends Scope
{
    /**
     * The ontology collections whose matching entries drive the filter, mapped to
     * the Areas-of-Expertise relationship field that stores their ids. An Area of
     * Expertise matches when either field overlaps its collection's matches.
     *
     * @var array<string, string>
     */
    private const array ONTOLOGY_FIELDS = [
        'clinical_conditions' => 'clinical_conditions',
        'clinical_services' => 'clinical_services',
    ];

    /**
     * A sentinel id no entry carries, used to force an empty result set when a
     * non-blank search term matches no name, condition or service.
     */
    private const string NO_MATCH_SENTINEL = '__no_matching_ontology_term__';

    /**
     * Apply the scope to the query.
     *
     * @param  Builder  $query  The query builder instance.
     * @param  array<string, mixed>  $values  Parameters from the collection tag; reads `q`, the visitor's search term.
     * @return Builder The modified query.
     */
    public function apply(
        $query,
        $values
    ) {
        // Normalize the search term; a blank (or non-string) term is not an active search.
        // The term arrives from the `get` variable, HTML-encoded.
        $term = \trim(ProviderListFilter::decode($values['q'] ?? null));
        if ($term === '') {
            return $query;
        }

        // Resolve the term to the Areas of Expertise it names.
        $needle = \mb_strtolower($term);
        $namedIds = $this->matchingOntologyIds(
            'clinical_expertise',
            $needle
        );

        // Resolve the term to the ids of matching conditions and services.
        $idsByField = [];
        foreach (self::ONTOLOGY_FIELDS as $collection => $field) {
            $ids = $this->matchingOntologyIds(
                $collection,
                $needle
            );
            if ($ids !== []) {
                $idsByField[$field] = $ids;
            }
        }

        // A non-blank term that matches nothing must not widen the listing: a
        // sentinel that overlaps no entry forces an empty result set.
        if ($namedIds === [] && $idsByField === []) {
            $idsByField['clinical_conditions'] = [self::NO_MATCH_SENTINEL];
        }

        // Match an Area of Expertise the term names, or whose conditions field OR
        // services field overlaps the resolved ids, grouped so the OR cannot merge into an outer
        // conjunction.
        //
        // Typed natively, as LiveClassifieds is: on the file entries driver,
        // `whereNested()` passes a `Statamic\Query\Builder`. The eloquent driver's
        // does not, so moving entries to it means revisiting this closure.
        $query->where(function (Builder $query) use ($idsByField, $namedIds): void {
            if ($namedIds !== []) {
                $query->orWhereIn(
                    'id',
                    $namedIds
                );
            }

            foreach ($idsByField as $field => $ids) {
                $query->orWhereJsonOverlaps(
                    $field,
                    $ids
                );
            }
        });

        return $query;
    }

    /**
     * Resolve the ids of published, searchable entries in the given collection
     * whose `title` or flattened `alternate_name` contains the search
     * needle.
     *
     * @param  string  $collection  The collection handle.
     * @param  string  $needle  The lower-cased search term.
     * @return list<string> The matching entry ids.
     */
    private function matchingOntologyIds(
        string $collection,
        string $needle
    ): array {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where(
            'collection',
            $collection
        );
        $query->where('published', true);

        // Read each column from its index, keyed by entry id, so no entry is loaded. The
        // `data->` names index the stored value: the plain `searchable` index turns a missing toggle into false.
        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('data->title', 'id');
        /** @var Collection<array-key, mixed> $alternateNames */
        $alternateNames = $query->pluck('data->alternate_name', 'id');
        /** @var Collection<array-key, mixed> $searchable */
        $searchable = $query->pluck('data->searchable', 'id');

        // Collect the ids of searchable entries whose title or alternate name matches.
        $ids = [];
        foreach ($titles as $id => $title) {
            if (
                $this->isSearchable($searchable->get($id))
                && $this->entryMatches(
                    $title,
                    $alternateNames->get($id),
                    $needle
                )
            ) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    /**
     * Whether an entry participates in interactive search.
     *
     * An entry is searchable unless its per-entry `searchable` toggle (UAMS-Web/uams-statamic-archive#1060) is
     * explicitly `false`; a missing/null value keeps the established default
     * (searchable), so existing entries are unaffected.
     *
     * @param  mixed  $toggle  The entry's indexed `searchable` value.
     * @return bool True when the entry may surface an Area of Expertise.
     */
    private function isSearchable(mixed $toggle): bool
    {
        return $toggle !== false;
    }

    /**
     * Whether an entry's title or any alternate-name row contains the needle.
     *
     * @param  mixed  $title  The entry's indexed title.
     * @param  mixed  $alternateName  The entry's indexed `alternate_name` rows.
     * @param  string  $needle  The lower-cased search term.
     * @return bool True when the entry matches.
     */
    private function entryMatches(
        mixed $title,
        mixed $alternateName,
        string $needle
    ): bool {
        // Title match (case-insensitive substring).
        if (
            \is_string($title)
            && \str_contains(
                \mb_strtolower($title),
                $needle
            )
        ) {
            return true;
        }

        // Alternate-name match over the flattened replicator rows.
        $alternateNames = ReplicatorSetFlattener::flatten(
            $alternateName,
            ['text']
        );

        return $alternateNames !== null
            && \str_contains(
                \mb_strtolower($alternateNames),
                $needle
            );
    }
}
