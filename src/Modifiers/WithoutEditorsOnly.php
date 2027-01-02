<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Entries\Entry;
use Statamic\Facades\Compare;
use Statamic\Modifiers\Modifier;
use UAMSWeb\Aether\Clinical\Support\Providers\NameOrder;
use UAMSWeb\Aether\People\Support\ListNormalizer;

/**
 * Antlers modifier: a list of related entries without the "Editors Only" ones.
 *
 * A hand-picked `entries` relationship keeps every published entry, so a list rendered from one
 * would name an "Editors Only" entry to any reader. Use it where such a list is rendered, and gate
 * the list's heading on the result:
 *   {{ $listed = clinical_locations | without_editors_only }}
 * `without_editors_only:title` also puts them in title order, ignoring case, as a query's
 * `sort="title:asc"` does, and `without_editors_only:name` puts people in order of last name.
 */
class WithoutEditorsOnly extends Modifier
{
    /**
     * The entries that are not "Editors Only", in their stored order unless `title` or `name` is asked for.
     *
     * @param  mixed  $value  A list-like value of entries (augmented `entries` field, collection, lazy query, or array)
     * @param  array<int|string, mixed>  $params  `title` to sort by title, `name` to sort people by last name
     * @param  array<string, mixed>  $context  Unused
     * @return list<mixed> The entries to list
     */
    public function index(
        $value,
        array $params,
        array $context
    ): array {
        // Normalize the augmented entries value (collection / lazy query / array) to a flat list.
        $items = (new ListNormalizer)->normalize($value);

        $listed = \array_values(\array_filter($items, fn (mixed $item): bool => ! $this->isEditorsOnly($item)));

        if (($params[0] ?? null) === 'title') {
            \usort($listed, fn (mixed $a, mixed $b): int => Compare::values($this->title($a), $this->title($b)));
        }

        if (($params[0] ?? null) === 'name') {
            \usort($listed, fn (mixed $a, mixed $b): int => NameOrder::compare($this->name($a), $this->name($b)));
        }

        return $listed;
    }

    /**
     * What a listed person sorts by.
     *
     * @return array{string, string, string}
     */
    private function name(mixed $item): array
    {
        $name = $item instanceof Entry ? $item->value('person_name') : (\is_array($item) ? ($item['person_name'] ?? null) : null);

        return NameOrder::parts($name, $this->title($item));
    }

    /**
     * A listed item's title, or an empty string when it carries none.
     */
    private function title(mixed $item): string
    {
        $title = $item instanceof Entry ? $item->value('title') : (\is_array($item) ? ($item['title'] ?? null) : null);

        return \is_scalar($title) ? (string) $title : '';
    }

    /**
     * Whether a listed item carries the "Editors Only" switch turned on.
     */
    private function isEditorsOnly(mixed $item): bool
    {
        if ($item instanceof Entry) {
            return $item->value('editors_only') === true;
        }

        // An already augmented entry, as a plain array
        return \is_array($item) && ($item['editors_only'] ?? null) === true;
    }
}
