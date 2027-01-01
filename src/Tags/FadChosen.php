<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Collection;
use Statamic\Contracts\Data\Localization;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Fields\Fieldtype;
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
 * reads the stored ids, so it is empty only when the editor chose nothing, and adds the published
 * versions the value would show for an entry stored on another site. The value itself is not asked
 * for: it looks each entry up in turn (UAMS-Web/aether-clinical#549).
 */
final class FadChosen extends Tags
{
    /**
     * The chosen ids of the named field: the stored ones, and those of their copies on this site.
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
            foreach ($this->versionsOnItsSite($field, \array_values($ids)) as $id) {
                $ids[$id] = $id;
            }
        }

        return \implode(',', $ids);
    }

    /**
     * The published versions, on the field's site, of the stored entries that belong to another one.
     *
     * These are the ids the field's value adds to the stored ones, read from the Stache indexes: the
     * original and every copy of an entry count as one. A field that selects across sites adds none.
     *
     * @param  non-empty-list<string>  $ids
     * @return list<string>
     */
    private function versionsOnItsSite(Value $field, array $ids): array
    {
        $fieldtype = $field->fieldtype();

        if (! Site::hasMultiple() || ($fieldtype instanceof Fieldtype && $fieldtype->config('select_across_sites', false))) {
            return [];
        }

        $site = $this->siteOf($fieldtype);
        $foreign = [];

        foreach ($this->column('id', $ids, 'site') as $id => $on) {
            if ($on !== $site) {
                $foreign[] = (string) $id;
            }
        }

        // Up from each foreign entry to its original
        $originals = [];

        while ($foreign !== []) {
            $parents = [];

            foreach ($this->column('id', $foreign, 'origin') as $id => $origin) {
                if (\is_string($origin) && $origin !== '') {
                    $parents[] = $origin;
                } else {
                    $originals[] = (string) $id;
                }
            }

            $foreign = $parents;
        }

        // Down from each original to its versions on the site
        $versions = [];
        $level = [];

        foreach ($originals === [] ? [] : $this->column('id', $originals, 'site') as $id => $on) {
            if ($on === $site) {
                $versions[] = (string) $id;
            } else {
                $level[] = (string) $id;
            }
        }

        while ($level !== []) {
            $next = [];

            foreach ($this->column('origin', $level, 'site') as $id => $on) {
                if ($on === $site) {
                    $versions[] = (string) $id;
                }

                $next[] = (string) $id;
            }

            $level = $next;
        }

        if ($versions === []) {
            return [];
        }

        $query = $this->entries('id', $versions);
        $query->whereStatus('published');

        /** @var Collection<int, mixed> $published */
        $published = $query->pluck('id');
        $shown = [];

        foreach ($published as $id) {
            if (\is_string($id)) {
                $shown[] = $id;
            }
        }

        return $shown;
    }

    /**
     * The site a field's entries are shown for: that of the entry holding it, otherwise the current one.
     */
    private function siteOf(mixed $fieldtype): string
    {
        $parent = $fieldtype instanceof Fieldtype ? $fieldtype->field()?->parent() : null;

        if ($parent instanceof Localization) {
            $locale = $parent->locale();

            if (\is_string($locale)) {
                return $locale;
            }
        }

        /** @var SiteObject $current */
        $current = Site::current();

        $handle = $current->handle();

        return \is_string($handle) ? $handle : '';
    }

    /**
     * One stored column of the matching entries, keyed by entry id.
     *
     * @param  non-empty-list<string>  $values
     * @return array<array-key, mixed>
     */
    private function column(string $where, array $values, string $column): array
    {
        /** @var Collection<array-key, mixed> $stored */
        $stored = $this->entries($where, $values)->pluck($column, 'id');

        return $stored->all();
    }

    /**
     * A query for the entries whose column is one of the values.
     *
     * @param  non-empty-list<string>  $values
     */
    private function entries(string $where, array $values): EntryQueryBuilder
    {
        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        $query->whereIn($where, $values);

        return $query;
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
