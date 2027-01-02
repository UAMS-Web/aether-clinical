<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Value;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;
use UAMSWeb\Aether\Clinical\Modifiers\ClinicalTitlesCarried;
use UAMSWeb\Aether\Clinical\Support\Providers\NameOrder;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderList;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * One page of the provider cards on a location profile, and the clinical titles to filter them by
 * (UAMS-Web/aether-clinical#486).
 *
 * A location can list hundreds of providers, and building one person is slow. Who is listed, their
 * order and their titles are read from the Stache indexes, and only the people on the page shown are
 * built (UAMS-Web/aether-clinical#533).
 *
 * ```
 * {{ clinical_location_providers :providers="physician_locations | raw" :url="url" }} ... {{ /clinical_location_providers }}
 * ```
 *
 * `providers` is the stored value of the location's provider field, a list of `people` ids, and
 * `url` the profile's address. The chosen title and the page come from the query string, as
 * `provider_title` and `provider_page`. A person who is not on the provider list, or has no display
 * name, is left out; `total` is 0 when nobody is left.
 */
final class ClinicalLocationProviders extends Tags
{
    /**
     * The cards on one page. A list no longer than this has no filter.
     */
    public const int PER_PAGE = 12;

    /**
     * The page's providers in title order, which is by last name, and what the filter and pager show.
     * A list of nobody has a `total` of 0.
     *
     * @return array<string, mixed>
     */
    public function index(): array
    {
        $providers = $this->providers();

        // The titles are offered only where the list is long enough to filter
        $titles = \count($providers) > self::PER_PAGE ? $this->titles($providers) : [];

        // The query string, from the `get` variable of the page; a title nobody here has is no filter
        $get = $this->context->raw('get');
        $get = \is_array($get) ? $get : [];

        $chosen = LocationListFilter::slugs($get['provider_title'] ?? null)[0] ?? '';
        $titleId = \array_search($chosen, \array_column($titles, 'slug', 'id'), true);

        $matching = $titleId === false ? $providers : \array_values(\array_filter(
            $providers,
            fn (array $provider): bool => \in_array((string) $titleId, $this->titleIds([$provider]), true)
        ));

        // A page past either end is the nearest one
        $pages = \max(1, (int) \ceil(\count($matching) / self::PER_PAGE));
        $page = \is_numeric($get['provider_page'] ?? null) ? (int) $get['provider_page'] : 1;
        $page = \min(\max(1, $page), $pages);

        $offset = ($page - 1) * self::PER_PAGE;
        $shown = \array_slice($matching, $offset, self::PER_PAGE);

        $slug = $titleId === false ? '' : $chosen;

        return [
            'providers' => $this->entries(\array_column($shown, 'id')),
            'clinical_titles' => \array_map(
                static fn (array $title): array => [...$title, 'chosen' => $title['slug'] === $slug],
                $titles
            ),
            'filtering' => $slug !== '',
            'total' => \count($matching),
            'first_shown' => $offset + 1,
            'last_shown' => $offset + \count($shown),
            'current_page' => $page,
            'total_pages' => $pages,
            'previous_url' => $page > 1 ? $this->address($slug, $page - 1) : '',
            'next_url' => $page < $pages ? $this->address($slug, $page + 1) : '',
        ];
    }

    /**
     * The listed providers in order of last name, read from the indexes.
     *
     * @return list<array{id: string, order: array{string, string, string}, clinical_specializations: mixed}>
     */
    private function providers(): array
    {
        $ids = $this->linkedIds();
        if ($ids === []) {
            return [];
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        $query->whereIn('id', $ids);
        ProviderList::listed($query);

        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('title', 'id');
        /** @var Collection<array-key, mixed> $personNames */
        $personNames = $query->pluck('data->person_name', 'id');
        /** @var Collection<array-key, mixed> $names */
        $names = $query->pluck('display_name_full_with_clinical_credentials', 'id');
        /** @var Collection<array-key, mixed> $specializations */
        $specializations = $query->pluck('data->clinical_specializations', 'id');

        // From the linked ids, so two people with one name and title keep the order an editor gave them
        $providers = [];
        foreach ($ids as $id) {
            // A person the query left out has no name here either
            $name = data_get($names->get($id), 'text');
            if (! \is_string($name) || \trim($name) === '') {
                continue;
            }

            $title = $titles->get($id);
            $providers[] = [
                'id' => $id,
                'order' => NameOrder::parts($personNames->get($id), \is_scalar($title) ? (string) $title : ''),
                'clinical_specializations' => $specializations->get($id),
            ];
        }

        \usort($providers, static fn (array $a, array $b): int => NameOrder::compare($a['order'], $b['order']));

        return $providers;
    }

    /**
     * The people ids the location's field holds, each once.
     *
     * @return list<string>
     */
    private function linkedIds(): array
    {
        $linked = $this->params->get('providers');
        $linked = $linked instanceof Value ? $linked->raw() : $linked;

        return \array_values(\array_unique(\array_filter(\is_array($linked) ? $linked : [$linked], \is_string(...))));
    }

    /**
     * Build the people with these ids, in this order.
     *
     * @param  list<string>  $ids
     * @return list<Entry>
     */
    private function entries(array $ids): array
    {
        return \array_values(\array_filter(
            \array_map(EntryFacade::find(...), $ids),
            static fn (mixed $entry): bool => $entry instanceof Entry
        ));
    }

    /**
     * The published clinical titles the providers carry, in title order.
     *
     * @param  list<array<string, mixed>>  $providers
     * @return list<array{id: string, slug: string, title: string}>
     */
    private function titles(array $providers): array
    {
        $titles = [];
        foreach ($this->titleIds($providers) as $id) {
            $entry = EntryFacade::find($id);
            if (! $entry instanceof Entry || ! $entry->published()) {
                continue;
            }

            $title = $entry->value('title');
            $slug = $entry->slug();
            if (\is_string($title) && \is_string($slug)) {
                $titles[] = ['id' => $id, 'slug' => $slug, 'title' => $title];
            }
        }

        \usort($titles, static fn (array $a, array $b): int => \strnatcasecmp($a['title'], $b['title']));

        return $titles;
    }

    /**
     * The ids of the clinical titles the providers carry.
     *
     * @param  list<array<string, mixed>>  $providers
     * @return list<string>
     */
    private function titleIds(array $providers): array
    {
        return (new ClinicalTitlesCarried)->index($providers, [], []);
    }

    /**
     * The profile's address at one page of its providers.
     */
    private function address(string $title, int $page): string
    {
        $url = $this->params->get('url');
        $query = \array_filter(['provider_title' => $title, 'provider_page' => $page > 1 ? (string) $page : '']);

        return (\is_string($url) ? $url : '').($query === [] ? '' : '?'.\http_build_query($query)).'#providers';
    }
}
