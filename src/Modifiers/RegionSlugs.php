<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Illuminate\Contracts\Support\Arrayable;
use Statamic\Contracts\Query\Builder;
use Statamic\Entries\Entry;
use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;
use Statamic\Taxonomies\LocalizedTerm;
use Statamic\Taxonomies\Term;

/**
 * Antlers modifier: the region slugs a provider carries, as one flat list.
 *
 * Use:
 *   {{ regions | region_slugs | join:' ' }}
 *
 * A page receives a provider's `regions` as a query of terms when the person blueprint carries the
 * field, and as the computed value itself when it does not: plain slugs, which Statamic's `pluck`
 * cannot read (UAMS-Web/aether-clinical#585). Each item may be a term, a slug with or without a
 * `regions::` prefix, an array carrying a `slug`, or a list of any of these.
 */
class RegionSlugs extends Modifier
{
    /**
     * The distinct region slugs of the value.
     *
     * @param  mixed  $value  A provider's `regions`, augmented or not.
     * @param  array<int|string, mixed>  $params  Unused
     * @param  array<string, mixed>  $context  Unused
     * @return list<string> The slugs, in first-seen order.
     */
    public function index($value, array $params = [], array $context = []): array
    {
        return array_values(array_unique($this->slugsOf($value)));
    }

    /**
     * The slugs one plain string stands for. A region is stored as its slug.
     *
     * @return list<string>
     */
    protected function slugsOfString(string $value): array
    {
        return [$value];
    }

    /**
     * A slug read from a loaded item, which is never looked up again.
     *
     * @return list<string>
     */
    private function slugRead(mixed $slug): array
    {
        if ($slug instanceof Value) {
            $slug = $slug->value();
        }

        $slug = is_string($slug) ? $this->withoutPrefix($slug) : '';

        return $slug === '' ? [] : [$slug];
    }

    private function withoutPrefix(string $value): string
    {
        return trim(str_contains($value, '::') ? substr($value, strrpos($value, '::') + 2) : $value);
    }

    /**
     * The slugs one value holds.
     *
     * @return list<string>
     */
    private function slugsOf(mixed $value): array
    {
        if ($value instanceof Value) {
            $value = $value->value();
        }

        if ($value instanceof Builder && method_exists($value, 'get')) {
            $value = $value->get();
        }

        // A loaded term or entry states its own slug
        if ($value instanceof Term || $value instanceof LocalizedTerm || $value instanceof Entry) {
            return $this->slugRead($value->slug());
        }

        if (is_string($value)) {
            $slug = $this->withoutPrefix($value);

            return $slug === '' ? [] : $this->slugsOfString($slug);
        }

        if ($value instanceof Arrayable) {
            $value = $value instanceof \Traversable ? iterator_to_array($value) : $value->toArray();
        }

        if (! is_array($value)) {
            return [];
        }

        if (array_key_exists('slug', $value)) {
            return $this->slugRead($value['slug']);
        }

        $slugs = [];
        foreach ($value as $item) {
            array_push($slugs, ...$this->slugsOf($item));
        }

        return $slugs;
    }
}
