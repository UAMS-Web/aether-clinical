<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;
use UAMSWeb\Aether\Clinical\Support\Locations\LocationList;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;

/**
 * What the filter column of the locations list shows (UAMS-Web/aether-clinical#457).
 *
 * ```
 * {{ clinical_location_facets url="/location" }} ... {{ /clinical_location_facets }}
 * ```
 *
 * Inside the pair: `type_counts` and `region_counts` give, per slug, how many listed locations
 * the value has among those matching the other filters; `checked_types` and `checked_regions`
 * mark the chosen slugs; `areas` are the areas of expertise a listed location belongs to; and
 * `selections` are the chosen filters, each with the address that removes it alone. The filters
 * are read from the query string.
 */
final class ClinicalLocationFacets extends Tags
{
    /**
     * @return array<string, mixed>
     */
    public function index(): array
    {
        // The query string, from the `get` variable the list's own tag is handed.
        $get = $this->context->raw('get');
        /** @var array<string, mixed> $query */
        $query = \is_array($get) ? $get : [];
        // `get` arrives HTML-encoded; the filters and the removal addresses need what was typed
        \array_walk_recursive($query, static function (mixed &$value): void {
            if (\is_string($value)) {
                $value = ProviderListFilter::decode($value);
            }
        });
        $filter = LocationListFilter::from($query['q'] ?? null, $query['type'] ?? null, $query['region'] ?? null, $query['expertise'] ?? null);

        $typeCounts = [];
        $regionCounts = [];
        $listedIds = [];
        $listedAreaIds = [];
        // The list also leaves out a location kept out of it by its own setting
        $listed = function (EntryQueryBuilder $query): void {
            $this->listed($query);
            $query->where('hidden_query', '!=', true);
        };
        foreach (app(LocationList::class)->rows($listed) as $row) {
            $listedIds[] = $row['id'];
            $listedAreaIds = [...$listedAreaIds, ...$row['expertise']];

            // A value's count ignores its own facet, so a second value can still be added.
            if ($filter->matches($row, 'type')) {
                foreach (\array_unique($row['types']) as $slug) {
                    $typeCounts[$slug] = ($typeCounts[$slug] ?? 0) + 1;
                }
            }

            if ($filter->matches($row, 'region')) {
                foreach ($row['regions'] as $slug) {
                    $regionCounts[$slug] = ($regionCounts[$slug] ?? 0) + 1;
                }
            }
        }

        $areas = $this->areas($listedIds, $listedAreaIds, $filter->expertise);

        return [
            'type_counts' => $typeCounts,
            'region_counts' => $regionCounts,
            'checked_types' => \array_fill_keys($filter->types, true),
            'checked_regions' => \array_fill_keys($filter->regions, true),
            'areas' => $areas,
            'selections' => $this->selections($query, $filter, $areas),
            'filtering' => ! $filter->isEmpty(),
        ];
    }

    /**
     * Keep a query to the entries a list on this site shows: published, no redirect, not
     * "Editors Only".
     */
    private function listed(EntryQueryBuilder $query): void
    {
        $query->where('published', true);
        $query->whereNull('redirect');
        $query->where('editors_only', '!=', true);
        if (Site::hasMultiple()) {
            /** @var SiteObject $site */
            $site = Site::current();
            $query->where('site', $site->handle());
        }
    }

    /**
     * The areas of expertise with a listed location, from either side of the relationship, and
     * the chosen one.
     *
     * @param  list<string>  $locationIds  The ids of the listed locations.
     * @param  list<string>  $areaIds  The area ids those locations name.
     * @param  string  $chosen  The chosen area's slug, or ''.
     * @return list<array{slug: string, title: string, chosen: bool}>
     */
    private function areas(
        array $locationIds,
        array $areaIds,
        string $chosen
    ): array {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', 'clinical_expertise');
        // Content pages nested under an area are not areas.
        $query->where('blueprint', 'clinical_expertise');
        $this->listed($query);
        $query->orderBy('title', 'asc');

        // Read each column from its index, so no area is loaded. The id is read as a column
        // too, because a numeric id does not survive as an array key.
        /** @var Collection<array-key, mixed> $ids */
        $ids = $query->pluck('id', 'id');
        /** @var Collection<array-key, mixed> $slugs */
        $slugs = $query->pluck('slug', 'id');
        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('data->title', 'id');
        /** @var Collection<array-key, mixed> $locations */
        $locations = $query->pluck('data->clinical_locations', 'id');

        $areas = [];
        foreach ($ids as $key => $id) {
            $slug = $slugs->get($key);
            $title = $titles->get($key);
            if (! \is_string($slug) || ! \is_string($title)) {
                continue;
            }

            if ($slug === $chosen
                || \in_array($id, $areaIds, true)
                || \array_intersect(LocationListFilter::strings($locations->get($key)), $locationIds) !== []) {
                $areas[] = ['slug' => $slug, 'title' => $title, 'chosen' => $slug === $chosen];
            }
        }

        return $areas;
    }

    /**
     * The chosen filters, each with the address of the list without it.
     *
     * @param  array<string, mixed>  $query  The query string.
     * @param  LocationListFilter  $filter  The chosen filters.
     * @param  list<array{slug: string, title: string, chosen: bool}>  $areas  The area options.
     * @return list<array{kind: string, value: string, remove_url: string}>
     */
    private function selections(
        array $query,
        LocationListFilter $filter,
        array $areas
    ): array {
        $url = $this->params->get('url');
        $url = \is_string($url) ? $url : '';

        // The query string without one value, and back on the first page.
        $without = function (string $key, ?string $value = null) use ($query, $url): string {
            $remaining = $query;
            unset($remaining['page']);
            if ($value === null) {
                unset($remaining[$key]);
            } else {
                $remaining[$key] = \array_values(\array_diff(LocationListFilter::slugs($remaining[$key] ?? null), [$value]));
            }

            $string = \http_build_query($remaining);

            return $string === '' ? $url : $url.'?'.$string;
        };

        $selections = [];
        if ($filter->term !== '' && \is_string($query['q'] ?? null)) {
            $selections[] = ['kind' => 'search', 'value' => \trim($query['q']), 'remove_url' => $without('q')];
        }

        foreach ($filter->types as $slug) {
            $selections[] = ['kind' => 'type', 'value' => $slug, 'remove_url' => $without('type', $slug)];
        }

        foreach ($filter->regions as $slug) {
            $selections[] = ['kind' => 'region', 'value' => $slug, 'remove_url' => $without('region', $slug)];
        }

        if ($filter->expertise !== '') {
            $titles = \array_column($areas, 'title', 'slug');
            $selections[] = ['kind' => 'expertise', 'value' => $titles[$filter->expertise] ?? $filter->expertise, 'remove_url' => $without('expertise')];
        }

        return $selections;
    }
}
