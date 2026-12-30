<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Fields\Blueprint;
use Statamic\Sites\Site as StatamicSite;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Statamic;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the address WordPress had for a condition or treatment, `/condition/{slug}` or
 * `/treatment/{slug}`, with a `301` to the entry's first published area of expertise
 * (UAMS-Web/aether-clinical#441).
 *
 * It acts only on a response that is already a 404, so a live page at the address and a
 * redirect rule an editor has written for it both win. Nothing is stored: the target is
 * worked out on each request, so changing an entry's areas changes where its address leads.
 */
final class RedirectRetiredClinicalAddresses
{
    /**
     * The first segment of an old address, which is the WordPress post type, to the collection
     * its entries are in now.
     *
     * @var array<string, string>
     */
    private const array COLLECTIONS = [
        'condition' => 'clinical_conditions',
        'treatment' => 'clinical_services',
    ];

    /**
     * The collection, and the blueprint in it, of an area of expertise. A content page below an
     * area shares the collection and is not a target.
     */
    private const string EXPERTISE = 'clinical_expertise';

    /**
     * The host the old addresses were on, named in `utm_source`.
     */
    private const string WORDPRESS_HOST = 'uamshealth.com';

    /**
     * Replace a 404 for an old address with its redirect.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() !== 404 || ! $request->isMethodSafe() || Statamic::isCpRoute() || Statamic::isApiRoute()) {
            return $response;
        }

        return $this->redirectFor($request) ?? $response;
    }

    /**
     * The redirect for the request's address, or null when it is not an old address of this
     * site or there is no list page to fall back to.
     */
    private function redirectFor(Request $request): ?RedirectResponse
    {
        /** @var StatamicSite $site */
        $site = Site::current();

        /** @var string $handle */
        $handle = $site->handle();
        /** @var string $home */
        $home = $site->absoluteUrl();

        // The path below the site's own prefix
        $base = trim((string) parse_url($home, PHP_URL_PATH), '/');
        $path = trim($request->getPathInfo(), '/');

        if ($base !== '') {
            if (! str_starts_with($path.'/', $base.'/')) {
                return null;
            }

            $path = trim(substr($path, \strlen($base)), '/');
        }

        if (preg_match('~^(condition|treatment)(?:/([^/]+))?$~D', $path, $matches) !== 1) {
            return null;
        }

        $postType = $matches[1];
        $slug = $matches[2] ?? null;
        $collection = CollectionFacade::findByHandle(self::COLLECTIONS[$postType]);

        if (! $collection instanceof Collection) {
            return null;
        }

        /** @var SupportCollection<int, string> $sites */
        $sites = $collection->sites();

        // Only the sites the clinical entries are on have old addresses
        if (! $sites->contains($handle)) {
            return null;
        }

        $entry = null;

        if ($slug !== null) {
            $entry = $this->entry(self::COLLECTIONS[$postType], $postType, rawurldecode($slug), $handle);

            if (! $entry instanceof Entry) {
                return null;
            }
        }

        $target = $this->areaUrl($entry, $handle) ?? $this->listUrl($handle);

        if ($target === null) {
            return null;
        }

        $parameters = [
            'utm_source' => self::WORDPRESS_HOST."/{$path}",
            'utm_medium' => 'redirects',
            'utm_campaign' => 'redirects_404',
            'utm_content' => ($slug === null ? 'archive-' : 'single-').$postType,
        ];

        if ($slug !== null) {
            $parameters['utm_specs'] = $slug;
        }

        return redirect()->to($target.(str_contains($target, '?') ? '&' : '?').http_build_query($parameters), 301);
    }

    /**
     * The entry an old slug names: the one whose stored WordPress address has it, or else the
     * one with no such address that has it as its own slug.
     */
    private function entry(string $collection, string $postType, string $slug, string $site): ?Entry
    {
        $like = addcslashes($slug, '%_\\');

        foreach ($this->entries($collection, $site, 'original_wordpress_url', 'like', "%/{$postType}/{$like}%") as $entry) {
            if ($this->wordPressSlug($entry, $postType) === $slug) {
                return $entry;
            }
        }

        foreach ($this->entries($collection, $site, 'slug', '=', $slug) as $entry) {
            if ($this->wordPressSlug($entry, $postType) === null) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A collection's entries on a site that match one condition.
     *
     * @return iterable<Entry>
     */
    private function entries(string $collection, string $site, string $field, string $operator, string $value): iterable
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->where('site', $site);
        $query->where($field, $operator, $value);

        /** @var iterable<Entry> $entries */
        $entries = $query->get();

        return $entries;
    }

    /**
     * The slug in an entry's stored WordPress address, or null when it has no address of the
     * expected shape, such as a `?p=` link.
     */
    private function wordPressSlug(Entry $entry, string $postType): ?string
    {
        $url = $entry->get('original_wordpress_url');
        $path = \is_string($url) ? parse_url($url, PHP_URL_PATH) : null;

        return \is_string($path) && preg_match("~^/{$postType}/([^/]+)/?$~D", $path, $matches) === 1
            ? rawurldecode($matches[1])
            : null;
    }

    /**
     * The URL of the first published area of expertise a published entry lists, in its stored
     * order, or null when there is none.
     */
    private function areaUrl(?Entry $entry, string $site): ?string
    {
        if (! $entry instanceof Entry || ! $entry->published()) {
            return null;
        }

        foreach ((array) $entry->value(self::EXPERTISE) as $id) {
            $area = \is_string($id) ? EntryFacade::find($id) : null;
            $area = $area instanceof Entry ? $area->in($site) : null;

            if (! $area instanceof Entry || ! $area->published()) {
                continue;
            }

            /** @var Blueprint $blueprint */
            $blueprint = $area->blueprint();
            $url = $area->url();

            if ($blueprint->handle() === self::EXPERTISE && \is_string($url)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * The URL of the page the areas of expertise are mounted on, or null when there is none or
     * it is unpublished.
     */
    private function listUrl(string $site): ?string
    {
        $collection = CollectionFacade::findByHandle(self::EXPERTISE);
        $mount = $collection instanceof Collection ? $collection->mount() : null;
        $mount = $mount instanceof Entry ? $mount->in($site) : null;

        $url = $mount instanceof Entry && $mount->published() ? $mount->url() : null;

        return \is_string($url) ? $url : null;
    }
}
