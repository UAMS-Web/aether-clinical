<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Sites\Site as StatamicSite;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Statamic;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\Clinical\Support\Lists\WordPressListQuery;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Answers a Find-a-Doc list address that names its filters as WordPress did with a `301` to the
 * same list under the names it reads here (UAMS-Web/aether-clinical#621), so that a saved or
 * shared address keeps its selection and one address stands for one selection.
 */
final class RedirectWordPressListFilters
{
    /**
     * Redirect a list address with a WordPress filter name; pass every other request on.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $query = $request->query->all();

        // Cheap first: only an address with a parameter that starts with `_` is looked at
        if ($query === [] || ! array_any(array_keys($query), static fn (int|string $key): bool => str_starts_with((string) $key, '_'))
            || ! $request->isMethodSafe() || Statamic::isCpRoute() || Statamic::isApiRoute()) {
            /** @var Response */
            return $next($request);
        }

        $translated = $this->translator()->translate(basename($request->getPathInfo()), $query);

        if ($translated === null) {
            /** @var Response */
            return $next($request);
        }

        $string = http_build_query($translated);

        return redirect()->to($request->url().($string === '' ? '' : '?'.$string), 301);
    }

    /**
     * The translator, reading the current site's entries.
     */
    private function translator(): WordPressListQuery
    {
        return new WordPressListQuery($this->slugsForIds(...), $this->providerSlug(...));
    }

    /**
     * The slugs of the entries of a collection that hold these WordPress ids.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function slugsForIds(string $collection, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->whereIn('wordpress_source->id', $ids);

        /** @var Collection<array-key, mixed> $slugs */
        $slugs = $query->pluck('slug');

        return array_values(array_unique(array_filter($slugs->all(), \is_string(...))));
    }

    /**
     * The slug of the person WordPress listed as `last-first-middle`, which is the slug of the
     * title here, or null.
     */
    private function providerSlug(string $value): ?string
    {
        /** @var StatamicSite $site */
        $site = Site::current();

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        /** @var StatamicSite $default */
        $default = Site::default();
        $query->whereIn('site', [$site->handle(), $default->handle()]);

        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('title', 'slug');

        foreach ($titles as $slug => $title) {
            if (\is_string($title) && Str::slug($title) === $value) {
                return (string) $slug;
            }
        }

        return null;
    }
}
