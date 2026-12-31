<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Entries\Entry;
use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;

/**
 * Turns a list of provider `people` entries into `title` and `url` rows for a linked name list.
 *
 * The entry `title` is a Control Panel sorting name, which can hold a former or alternate name,
 * so a public list prints the display name with clinical credentials instead. A person with no
 * display name is left out rather than listed by their title.
 *
 * `provider_name_links:entries` returns the entries of those people instead of the rows, for a
 * list of cards that leaves out the same people.
 */
class ProviderNameLinks extends Modifier
{
    /**
     * @param  mixed  $value  A list of people entries, as `clinical_provider_eligible` returns it
     * @param  array<int|string, mixed>  $params  `entries` to return the entries
     * @return list<array{title: string, url: mixed, editors_only: false}|Entry>
     */
    public function index(
        mixed $value,
        array $params = []
    ): array {
        $rows = [];

        foreach (\is_iterable($value) ? $value : [] as $entry) {
            if (! $entry instanceof Entry) {
                continue;
            }

            $name = $this->displayName($entry);

            if ($name === '') {
                continue;
            }

            if (($params[0] ?? null) === 'entries') {
                $rows[] = $entry;
            } else {
                // Without its own `editors_only`, a row in Antlers takes the page's, and an
                // "Editors Only" page would list nobody
                $rows[] = ['title' => $name, 'url' => $entry->url(), 'editors_only' => false];
            }
        }

        return $rows;
    }

    private function displayName(Entry $entry): string
    {
        // A computed value: `value()` reads it, `get()` does not
        $name = $entry->value('display_name_full_with_clinical_credentials');

        if ($name instanceof Value) {
            $name = $name->value();
        }

        return \is_array($name) && \is_string($name['text'] ?? null) ? trim($name['text']) : '';
    }
}
