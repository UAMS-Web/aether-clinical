<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Collection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Scope;
use Statamic\Facades\Site;
use Statamic\Query\Scopes\Scope as QueryScope;
use Statamic\Sites\Site as SiteObject;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;
use UAMSWeb\Aether\Clinical\Support\Resources\ResourceList;
use UAMSWeb\Aether\Clinical\Support\Resources\ResourceListFilter;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The option lists for the `clinical_resources` archive's location and area of
 * expertise facets (UAMS-Web/uams-statamic#1583).
 *
 * ```
 * {{ clinical_resource_facets url="/resources" }} ... {{ /clinical_resource_facets }}
 * {{ clinical_resource_facets:locations }}{{ slug }} {{ title }}{{ /clinical_resource_facets:locations }}
 * {{ clinical_resource_facets:expertise }}{{ slug }} {{ title }}{{ /clinical_resource_facets:expertise }}
 * ```
 *
 * The first is what the list's filter column shows (UAMS-Web/aether-clinical#459): `type_options` with
 * how many listed resources each has among those matching the other filters; `provider_options`,
 * `location_options`, `area_options`, `condition_options` and `treatment_options`, the values a listed resource has; and
 * `selections`, the chosen filters, each with the address that removes it alone. The filters
 * are read from the query string.
 *
 * Each other pair returns the published entries of its collection as `slug` and `title`,
 * in title order: every `clinical_locations` entry, and the `clinical_expertise`
 * entries on the `clinical_expertise` blueprint (content pages nested under an area
 * are not areas). The slug is the value the `clinical_resources_archive_filter`
 * scope reads.
 *
 * A tag rather than a `collection:` tag in the template because that tag throws
 * when its collection does not exist, which would take the whole archive down
 * with it; a query over a missing collection here returns no options.
 */
final class ClinicalResourceFacets extends Tags
{
    /**
     * The resource types, by blueprint handle, in the order the filter lists them.
     *
     * @var array<string, string>
     */
    private const array TYPES = [
        'article' => 'Article',
        'audio' => 'Audio',
        'document' => 'Document',
        'infographic' => 'Infographic',
        'provider_spotlight' => 'Provider Spotlight',
        'video' => 'Video',
    ];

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
        $filter = ResourceListFilter::from($query);

        $list = app(ResourceList::class);
        $wanted = $list->wanted($filter);
        $rows = $list->rows($this->listed(...));

        $typeCounts = [];
        $used = ['provider' => [], 'location' => [], 'expertise' => [], 'condition' => [], 'treatment' => []];
        foreach ($rows as $row) {
            // A type's count ignores the chosen types, so a second one can still be added.
            if ($list->matches($row, $filter, $wanted, 'type')) {
                $typeCounts[$row['type']] = ($typeCounts[$row['type']] ?? 0) + 1;
            }

            foreach (\array_keys($used) as $key) {
                foreach ($row[$key] as $id) {
                    $used[$key][$id] = $id;
                }
            }
        }

        $types = [];
        foreach (self::TYPES as $handle => $title) {
            $count = $typeCounts[$handle] ?? 0;
            $checked = \array_intersect($filter->types, [$handle]) !== [];
            if ($count > 0 || $checked) {
                $types[] = ['slug' => $handle, 'title' => $title, 'total' => $count, 'chosen' => $checked];
            }
        }

        $choices = [
            'provider' => $this->related(PeopleCollection::handle(), $used['provider'], $filter->provider),
            'location' => $this->related(ResourceList::RELATIONS['location'], $used['location'], $filter->location),
            'expertise' => $this->related(ResourceList::RELATIONS['expertise'], $used['expertise'], $filter->expertise),
            'condition' => $this->related(ResourceList::RELATIONS['condition'], $used['condition'], $filter->condition),
            'treatment' => $this->related(ResourceList::RELATIONS['treatment'], $used['treatment'], $filter->treatment),
        ];

        return [
            'type_options' => $types,
            'provider_options' => $choices['provider'],
            'location_options' => $choices['location'],
            'area_options' => $choices['expertise'],
            'condition_options' => $choices['condition'],
            'treatment_options' => $choices['treatment'],
            // A provider slug naming nobody is no filter, so it shows no chip
            'selections' => $this->selections($query, $filter, $choices, isset($wanted['provider'])),
            'filtering' => $filter->term !== '' || $filter->types !== [] || $wanted !== [],
        ];
    }

    /**
     * The location facet's options.
     *
     * @return list<array{slug: string, title: string}>
     */
    public function locations(): array
    {
        return $this->options('clinical_locations', null);
    }

    /**
     * The area of expertise facet's options.
     *
     * @return list<array{slug: string, title: string}>
     */
    public function expertise(): array
    {
        return $this->options('clinical_expertise', 'clinical_expertise');
    }

    /**
     * Keep a resources query to what the list can show: published, on this site, and left in by
     * the scopes the listing applies.
     */
    private function listed(EntryQueryBuilder $query): void
    {
        $query->where('published', true);
        $this->onThisSite($query, 'clinical_resources');
        // The second is a site's own scope, applied only where the site has it
        foreach (['hide_editors_only_spotlights', 'exclude_suppressed_dependents'] as $handle) {
            $scope = Scope::find($handle);
            if ($scope instanceof QueryScope) {
                $scope->apply($query, []);
            }
        }
    }

    /**
     * The entries of a collection that a listed resource relates to, and the chosen one, as slug
     * and title in title order.
     *
     * @param  string  $collection  The collection handle.
     * @param  array<string, string>  $used  The ids the listed resources relate to.
     * @param  string  $chosen  The chosen slug, or ''.
     * @return list<array{slug: string, title: string, chosen: bool}>
     */
    private function related(
        string $collection,
        array $used,
        string $chosen
    ): array {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->where('published', true);
        $query->where('editors_only', '!=', true);
        $this->onThisSite($query, $collection);

        /** @var Collection<array-key, mixed> $ids */
        $ids = $query->pluck('id', 'id');
        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('data->title', 'id');
        /** @var Collection<array-key, mixed> $slugs */
        $slugs = $query->pluck('slug', 'id');
        // A person's title is a sorting name: it orders the list, and the display name labels it
        /** @var Collection<array-key, mixed> $names */
        $names = $collection === PeopleCollection::handle()
            ? $query->pluck('display_name_full_with_clinical_credentials', 'id')
            : new Collection;

        $options = [];
        $order = [];
        foreach ($ids as $key => $id) {
            $title = $titles->get($key);
            $slug = $slugs->get($key);
            if (\is_string($id) && \is_string($slug) && \is_string($title) && $title !== '' && (isset($used[$id]) || $slug === $chosen)) {
                $name = $names->get($key);
                $name = \is_array($name) ? ($name['text'] ?? null) : null;
                $order[$slug] = $title;
                $options[] = ['slug' => $slug, 'title' => \is_string($name) && $name !== '' ? $name : $title, 'chosen' => $slug === $chosen];
            }
        }

        \usort($options, static fn (array $a, array $b): int => \strcasecmp($order[$a['slug']], $order[$b['slug']]));

        return $options;
    }

    /**
     * Keep to the current site, unless the collection is not on it, as when people are kept on
     * one shared site.
     */
    private function onThisSite(
        EntryQueryBuilder $query,
        string $collection
    ): void {
        if (! Site::hasMultiple()) {
            return;
        }

        /** @var SiteObject $site */
        $site = Site::current();
        $handle = $site->handle();
        $sites = CollectionFacade::findByHandle($collection)?->sites();
        if (! $sites instanceof Collection || $sites->contains($handle)) {
            $query->where('site', $handle);
        }
    }

    /**
     * The chosen filters, each with the address of the list without it.
     *
     * @param  array<string, mixed>  $query  The query string.
     * @param  ResourceListFilter  $filter  The chosen filters.
     * @param  array<string, list<array{slug: string, title: string, chosen: bool}>>  $choices  The options of each relation.
     * @param  bool  $provider  Whether the provider filter is in force.
     * @return list<array{kind: string, text: string, remove_url: string}>
     */
    private function selections(
        array $query,
        ResourceListFilter $filter,
        array $choices,
        bool $provider
    ): array {
        $url = $this->params->get('url');
        $url = \is_string($url) ? $url : '';

        // The query string without one value, and back on the first page.
        $without = static function (string $key, ?string $value = null) use ($query, $url): string {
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
            $selections[] = ['kind' => 'search', 'text' => \trim($query['q']), 'remove_url' => $without('q')];
        }

        foreach ($filter->types as $type) {
            $selections[] = ['kind' => 'type', 'text' => self::TYPES[$type] ?? $type, 'remove_url' => $without('type', $type)];
        }

        foreach (['provider', 'location', 'expertise', 'condition', 'treatment'] as $key) {
            $slug = match ($key) {
                'provider' => $provider ? $filter->provider : '',
                'location' => $filter->location,
                'expertise' => $filter->expertise,
                'condition' => $filter->condition,
                default => $filter->treatment,
            };
            if ($slug === '') {
                continue;
            }

            $titles = \array_column($choices[$key], 'title', 'slug');
            $selections[] = ['kind' => $key, 'text' => $titles[$slug] ?? $slug, 'remove_url' => $without($key)];
        }

        return $selections;
    }

    /**
     * The published entries of a collection as slug and title, in title order, "Editors Only" ones left out.
     *
     * @param  string  $collection  The collection handle.
     * @param  string|null  $blueprint  The blueprint to keep, or null for every blueprint.
     * @return list<array{slug: string, title: string}>
     */
    private function options(
        string $collection,
        ?string $blueprint
    ): array {
        // Published entries of the collection, optionally of one blueprint.
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->where('published', true);
        $query->where('editors_only', '!=', true);
        if ($blueprint !== null) {
            $query->where('blueprint', $blueprint);
        }

        // Read each column from its index, keyed by entry id, so no entry is built
        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('data->title', 'id');
        /** @var Collection<array-key, mixed> $slugs */
        $slugs = $query->pluck('slug', 'id');

        // Keep each entry with a slug and a title.
        $options = [];
        foreach ($titles as $id => $title) {
            $slug = $slugs->get($id);
            if (\is_string($slug) && $slug !== '' && \is_string($title) && $title !== '') {
                $options[] = ['slug' => $slug, 'title' => $title];
            }
        }

        // Order by title, ignoring case.
        \usort($options, static fn (array $a, array $b): int => \strcasecmp($a['title'], $b['title']));

        return $options;
    }
}
