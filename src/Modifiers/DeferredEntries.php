<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Contracts\Entries\Entry;
use Statamic\Modifiers\Modifier;

/**
 * Antlers modifier: a list of entries whose fields are worked out only when a template reads them.
 *
 * Use, where the entries are looped:
 *   {{ $locations = clinical_locations | deferred_entries }}
 *
 * A loop over the entries themselves can work out every field of every one, computed fields included,
 * whether or not the loop prints anything (UAMS-Web/aether-clinical#609).
 */
class DeferredEntries extends Modifier
{
    /**
     * @param  mixed  $value  A list of entries.
     * @param  array<int|string, mixed>  $params  Unused
     * @param  array<string, mixed>  $context  Unused
     * @return list<mixed> The items, in order; anything that is not an entry is kept as it is.
     */
    public function index($value, array $params = [], array $context = []): array
    {
        $items = [];

        foreach (is_iterable($value) ? $value : [] as $item) {
            $items[] = $item instanceof Entry && method_exists($item, 'toDeferredAugmentedArray')
                ? $item->toDeferredAugmentedArray()
                : $item;
        }

        return $items;
    }
}
