<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteObject;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\People\Support\ListNormalizer;

/**
 * The ids an editor chose in a field of a Find-a-Doc block, comma separated, as
 * `{{ fad_chosen:providers }}` (UAMS-Web/aether-clinical#548).
 *
 * The field's own value holds only the entries that can be shown, so a block whose choices are all
 * unpublished or deleted reads the same as one with no choice, and would list everything. This tag
 * reads the stored ids too, so it is empty only when the editor chose nothing.
 */
final class FadChosen extends Tags
{
    /**
     * The chosen ids of the named field: the stored ones, and those of their copies on this site.
     *
     * The field's value is not asked for: a relationship field answers it with a query that looks each
     * entry up in turn, which adds up on a page of many blocks (UAMS-Web/aether-clinical#549).
     */
    public function wildcard(string $handle): string
    {
        $field = $this->context->get($handle);
        $stored = $field instanceof Value ? $field->raw() : $field;
        $ids = [];

        foreach ((new ListNormalizer)->normalize($stored) as $choice) {
            $id = $this->id($choice);

            // Key by the id, so one choice is named once
            if ($id !== '') {
                $ids[$id] = $id;
            }
        }

        if ($field instanceof Value && $ids !== []) {
            foreach ($this->copiesOnThisSite(array_values($ids)) as $id) {
                $ids[$id] = $id;
            }
        }

        return implode(',', $ids);
    }

    /**
     * The ids of the current site's copies of these entries, found in one query. A stored id that is
     * no entry, such as a term's slug, has none.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function copiesOnThisSite(array $ids): array
    {
        $copies = [];

        /** @var SiteObject $current */
        $current = Site::current();

        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        $query->where('site', $current->handle());
        $query->whereIn('origin', $ids);

        /** @var iterable<int, mixed> $found */
        $found = $query->get();

        foreach ($found as $entry) {
            if ($entry instanceof EntryContract) {
                $copies[] = $this->id($entry);
            }
        }

        return $copies;
    }

    /**
     * The id of one choice: an id as stored, an entry, a term, or an item with an `id`.
     */
    private function id(mixed $choice): string
    {
        if (\is_object($choice)) {
            $choice = method_exists($choice, 'id') ? $choice->id() : null;
        } elseif (\is_array($choice)) {
            $choice = $choice['id'] ?? null;
        }

        return \is_string($choice) || \is_int($choice) ? (string) $choice : '';
    }
}
