<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Collection;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Value;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Modifiers\EntrySlugs;

/**
 * The slugs of the entries a card's field holds, space separated, as `{{ fad_slugs:expertise }}`
 * (UAMS-Web/aether-clinical#560).
 *
 * It prints what `{{ expertise | pluck:'slug' | join:' ' }}` prints for a field that selects across
 * sites, from the stored ids and one slug list a collection for a request. Asking for the field's
 * value looks the entries up card by card, and each lookup filters every entry of every collection.
 */
final class FadSlugs extends Tags
{
    public function wildcard(string $handle): string
    {
        $field = $this->context->get($handle);
        $fieldtype = $field instanceof Value ? $field->fieldtype() : null;
        $collections = $fieldtype instanceof Fieldtype && $fieldtype->config('select_across_sites', false)
            ? $this->strings($fieldtype->config('collections'))
            : [];

        // Any other field is read as the card read it before: through its value
        if (! $field instanceof Value || $collections === []) {
            return $this->fromItems($field instanceof Value ? $field->value() : $field);
        }

        $published = $this->published($collections);
        $slugs = [];

        foreach ($this->strings($field->raw()) as $id) {
            if (isset($published[$id])) {
                $slugs[] = $published[$id];
            }
        }

        return \implode(' ', $slugs);
    }

    /**
     * The slugs of items that are already loaded.
     */
    private function fromItems(mixed $items): string
    {
        // A field that reaches the card raw holds ids or slugs (UAMS-Web/aether-clinical#585)
        if (\is_string($items) || (\is_array($items) && \array_any($items, static fn (mixed $item): bool => \is_string($item)))) {
            return \implode(' ', (new EntrySlugs)->index($items));
        }

        if (\is_object($items) && \method_exists($items, 'get')) {
            $items = $items->get();
        }

        if (! \is_iterable($items)) {
            return '';
        }

        $slugs = [];

        foreach ($items as $item) {
            $slug = \is_object($item) && \method_exists($item, 'slug') ? $item->slug() : \data_get($item, 'slug');

            if ($slug instanceof Value) {
                $slug = $slug->value();
            }

            $slugs[] = \is_scalar($slug) ? (string) $slug : '';
        }

        return \implode(' ', $slugs);
    }

    /**
     * The slug of each published entry of the collections, by id, read once for a request.
     *
     * @param  non-empty-list<string>  $collections
     * @return array<array-key, string>
     */
    private function published(array $collections): array
    {
        /** @var array<array-key, string> */
        return Blink::once('aether-clinical::fad-slugs::'.\implode(',', $collections), function () use ($collections): array {
            /** @var EntryQueryBuilder $query */
            $query = Entry::query();
            $query->whereIn('collection', $collections);
            $query->whereStatus('published');

            /** @var Collection<array-key, mixed> $slugs */
            $slugs = $query->pluck('slug', 'id');

            return \array_filter($slugs->all(), \is_string(...));
        });
    }

    /**
     * The strings of a stored value, which is one string or a list.
     *
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        $strings = [];

        foreach (\is_array($value) ? $value : [$value] as $item) {
            if (\is_string($item) && $item !== '') {
                $strings[] = $item;
            }
        }

        return $strings;
    }
}
