<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;
use UAMSWeb\Aether\Clinical\Modifiers\ClinicalTitlesCarried;
use UAMSWeb\Aether\Clinical\Modifiers\ProviderNameLinks;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;

/**
 * One page of the provider cards on a location profile, and the clinical titles to filter them by
 * (UAMS-Web/aether-clinical#486).
 *
 * A location can list hundreds of providers, so the server filters and pages them and only the
 * cards shown are rendered.
 *
 * ```
 * {{ clinical_location_providers :providers="eligible_providers" :url="url" }} ... {{ /clinical_location_providers }}
 * ```
 *
 * `providers` is a list of eligible `people` entries and `url` the profile's address. The chosen
 * title and the page come from the query string, as `provider_title` and `provider_page`.
 */
final class ClinicalLocationProviders extends Tags
{
    /**
     * The cards on one page. A list no longer than this has no filter.
     */
    public const int PER_PAGE = 12;

    /**
     * The page's providers in title order, which is by last name, and what the filter and pager show.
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
            fn (Entry $provider): bool => \in_array((string) $titleId, $this->titleIds([$provider]), true)
        ));

        // A page past either end is the nearest one
        $pages = \max(1, (int) \ceil(\count($matching) / self::PER_PAGE));
        $page = \is_numeric($get['provider_page'] ?? null) ? (int) $get['provider_page'] : 1;
        $page = \min(\max(1, $page), $pages);

        $offset = ($page - 1) * self::PER_PAGE;
        $shown = \array_slice($matching, $offset, self::PER_PAGE);

        $slug = $titleId === false ? '' : $chosen;

        return [
            'providers' => $shown,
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
     * The providers that have a display name, in title order.
     *
     * @return list<Entry>
     */
    private function providers(): array
    {
        $names = new ProviderNameLinks;

        return \array_values(\array_filter(
            (new WithoutEditorsOnly)->index($this->params->get('providers'), ['title'], []),
            static fn (mixed $provider): bool => $provider instanceof Entry && $names->index([$provider]) !== []
        ));
    }

    /**
     * The published clinical titles the providers carry, in title order.
     *
     * @param  list<Entry>  $providers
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
     * @param  list<Entry>  $providers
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
