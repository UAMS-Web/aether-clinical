<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Facades\Blink;
use Statamic\Facades\Entry;

/**
 * Antlers modifier: the slugs of the entries or terms a field holds, as one flat list.
 *
 * Use:
 *   {{ expertise | entry_slugs | join:' ' }}
 *
 * Inside a loop a relation field can reach the page as stored ids, which Statamic's `pluck` cannot
 * read. An id of a published entry gives its slug, an id of an unpublished entry gives nothing, and
 * any other string is a term's slug already. Every other shape reads as `region_slugs` reads it.
 */
class EntrySlugs extends RegionSlugs
{
    /**
     * The slug one plain string stands for.
     *
     * @return list<string>
     */
    protected function slugsOfString(string $value): array
    {
        // A string that is no id costs a search of every collection, so ask once a request
        /** @var list<string> */
        return Blink::once('aether-clinical::entry-slugs::'.$value, function () use ($value): array {
            $entry = Entry::find($value);

            if (! $entry instanceof \Statamic\Entries\Entry) {
                return [$value];
            }

            $slug = $entry->slug();

            return $entry->published() && is_string($slug) ? [$slug] : [];
        });
    }
}
