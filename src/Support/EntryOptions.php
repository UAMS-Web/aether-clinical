<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support;

use Illuminate\Support\Collection;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * The options of a filter list over one collection, read from the Stache indexes.
 *
 * A `collection:` tag loads every matching entry to print its slug and title. These
 * reads build no entry, and keep that tag's defaults: published entries only,
 * redirects left out, the given site where there is more than one, title order.
 * `published` stands for the tag's status rule, which differs only for a dated
 * collection; a status query also fails on a collection that does not exist.
 *
 * A list is read once for a request: every filtered Find-a-Doc block on a page prints the
 * same one (UAMS-Web/aether-clinical#549).
 */
final class EntryOptions
{
    /**
     * One option per entry, in title order.
     *
     * @param  string  $collection  The collection handle.
     * @param  string|null  $site  The site to keep, or null for the current one.
     * @param  bool  $hideEditorsOnly  Whether "Editors Only" entries are left out.
     * @return list<array{slug: string, title: string, alternate_name: mixed}> `alternate_name` as stored, without its disabled rows.
     */
    public static function for(
        string $collection,
        ?string $site = null,
        bool $hideEditorsOnly = false
    ): array {
        // The current site decides the list where none is named, so it is part of the key
        /** @var SiteObject $current */
        $current = Site::current();
        $key = 'aether-clinical::entry-options::'.\json_encode([$collection, $site, $current->handle(), $hideEditorsOnly]);

        /** @var list<array{slug: string, title: string, alternate_name: mixed}> */
        return Blink::once($key, fn (): array => self::read($collection, $site, $hideEditorsOnly));
    }

    /**
     * The options as the indexes hold them now.
     *
     * @return list<array{slug: string, title: string, alternate_name: mixed}>
     */
    private static function read(
        string $collection,
        ?string $site,
        bool $hideEditorsOnly
    ): array {
        // The query a collection tag would run for this list.
        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        $query->where('collection', $collection);
        $query->where('published', true);
        $query->whereNull('redirect');
        $query->orderBy('title', 'asc');

        if (Site::hasMultiple()) {
            /** @var SiteObject $current */
            $current = Site::current();

            $query->where('site', $site ?? $current->handle());
        }

        if ($hideEditorsOnly) {
            $query->where('editors_only', '!=', true);
        }

        // Read each column from its index, keyed by entry id; the titles carry the order.
        /** @var Collection<string, mixed> $titles */
        $titles = $query->pluck('title', 'id');
        /** @var Collection<string, mixed> $slugs */
        $slugs = $query->pluck('slug', 'id');
        /** @var Collection<string, mixed> $names */
        $names = $query->pluck('alternate_name', 'id');

        $options = [];
        foreach ($titles as $id => $title) {
            $slug = $slugs->get($id);
            $options[] = [
                'slug' => \is_string($slug) ? $slug : '',
                'title' => \is_scalar($title) ? (string) $title : '',
                'alternate_name' => self::enabledRows($names->get($id)),
            ];
        }

        return $options;
    }

    /**
     * A stored replicator value without its disabled rows, which augmentation would drop too.
     *
     * @param  mixed  $value  The indexed field value.
     * @return mixed The value, or its enabled rows where it is a list.
     */
    private static function enabledRows(mixed $value): mixed
    {
        if (! \is_array($value)) {
            return $value;
        }

        return \array_values(\array_filter(
            $value,
            static fn (mixed $row): bool => ! \is_array($row) || ($row['enabled'] ?? true) !== false,
        ));
    }
}
