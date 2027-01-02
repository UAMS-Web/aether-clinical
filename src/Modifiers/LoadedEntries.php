<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Entry;
use Statamic\Modifiers\Modifier;

/**
 * Antlers modifier: a list with each entry id replaced by its entry.
 *
 * Use:
 *   {{ $carried | loaded_entries }}
 *
 * Inside a loop a relation field can reach the page as stored ids, which carry no title to show. An
 * id of an unpublished or missing entry is dropped; anything else in the list is kept.
 */
class LoadedEntries extends Modifier
{
    /**
     * The list with its ids loaded.
     *
     * @param  mixed  $value  A list of entries, ids or both.
     * @param  array<int|string, mixed>  $params  Unused
     * @param  array<string, mixed>  $context  Unused
     * @return list<mixed> The items, in order.
     */
    public function index($value, array $params = [], array $context = []): array
    {
        $items = [];

        foreach (is_iterable($value) ? $value : [] as $item) {
            if (! is_string($item)) {
                $items[] = $item;

                continue;
            }

            $entry = Entry::find($item);

            if ($entry instanceof EntryInstance && $entry->published()) {
                $items[] = $entry;
            }
        }

        return $items;
    }
}
