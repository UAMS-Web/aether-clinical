<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Locations;

use Illuminate\Support\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * The filters of the locations list: a title search, location types, Arkansas regions and an
 * area of expertise (UAMS-Web/aether-clinical#457).
 *
 * The list's query scope and its option counts both match through this class, so a count and
 * the list it leads to cannot disagree. Types and regions take several values, any of which
 * matches; the given filters must all match.
 */
final class LocationListFilter
{
    /**
     * @param  string  $term  The lower-cased search term, or ''.
     * @param  list<string>  $types  Location type slugs.
     * @param  list<string>  $regions  Region slugs.
     * @param  string  $expertise  An area of expertise slug, or ''.
     * @param  list<string>  $areaIds  The ids of the entries with that slug.
     * @param  list<string>  $areaLocationIds  The ids of the locations those entries list.
     */
    private function __construct(
        public readonly string $term,
        public readonly array $types,
        public readonly array $regions,
        public readonly string $expertise,
        private readonly array $areaIds,
        private readonly array $areaLocationIds
    ) {}

    /**
     * Read the filters from the `q`, `type`, `region` and `expertise` parameters. A blank or
     * unreadable parameter is no constraint; `type` and `region` take one value or a list.
     *
     * @param  mixed  $term  The search term.
     * @param  mixed  $types  One location type or a list.
     * @param  mixed  $regions  One region or a list.
     * @param  mixed  $expertise  An area of expertise.
     */
    public static function from(
        mixed $term,
        mixed $types,
        mixed $regions,
        mixed $expertise
    ): self {
        $expertise = \is_string($expertise) ? self::slug(\trim($expertise)) : '';

        // The areas with the slug, and the locations they list.
        $areaIds = [];
        $areaLocationIds = [];
        if ($expertise !== '') {
            /** @var EntryQueryBuilder $query */
            $query = EntryFacade::query();
            $query->where('collection', 'clinical_expertise');
            $query->where('slug', $expertise);

            // Read from the indexes, so no area is loaded
            /** @var Collection<array-key, mixed> $ids */
            $ids = $query->pluck('id');
            $areaIds = self::strings($ids->all());
            /** @var Collection<array-key, mixed> $lists */
            $lists = $query->pluck('data->clinical_locations');
            foreach ($lists as $locations) {
                $areaLocationIds = [...$areaLocationIds, ...self::strings($locations)];
            }
        }

        return new self(
            \is_string($term) ? \mb_strtolower(\trim($term)) : '',
            self::slugs($types),
            self::slugs($regions),
            $expertise,
            $areaIds,
            $areaLocationIds
        );
    }

    /**
     * Whether no filter is given.
     */
    public function isEmpty(): bool
    {
        return $this->term === '' && $this->types === [] && $this->regions === [] && $this->expertise === '';
    }

    /**
     * Whether a location matches the filters.
     *
     * @param  array{id: string, title: string, types: list<string>, regions: list<string>, expertise: list<string>}  $row  One of `LocationList::rows()`.
     * @param  string  $ignore  A facet to leave out, `type` or `region`, as its own counts do.
     */
    public function matches(
        array $row,
        string $ignore = ''
    ): bool {
        if ($this->term !== '' && ! \str_contains(\mb_strtolower($row['title']), $this->term)) {
            return false;
        }

        if ($ignore !== 'region' && $this->regions !== [] && \array_intersect($this->regions, $row['regions']) === []) {
            return false;
        }

        if ($ignore !== 'type' && $this->types !== [] && \array_intersect($this->types, $row['types']) === []) {
            return false;
        }

        // Either side of the relationship places a location in an area
        return $this->expertise === ''
            || \in_array($row['id'], $this->areaLocationIds, true)
            || \array_intersect($this->areaIds, $row['expertise']) !== [];
    }

    /**
     * The term slugs in one value or a list, without any `taxonomy::` prefix or blanks.
     *
     * @param  mixed  $value  The value.
     * @return list<string>
     */
    public static function slugs(mixed $value): array
    {
        $slugs = [];
        foreach (self::strings($value) as $item) {
            $slug = self::slug(\trim($item));
            if ($slug !== '') {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * The strings in one value or a list.
     *
     * @param  mixed  $value  The value.
     * @return list<string>
     */
    public static function strings(mixed $value): array
    {
        return \array_values(\array_filter(\is_array($value) ? $value : [$value], \is_string(...)));
    }

    /**
     * A term slug without any `taxonomy::` prefix.
     *
     * @param  string  $value  A slug or a `taxonomy::slug` reference.
     */
    private static function slug(string $value): string
    {
        $position = \strrpos($value, '::');

        return $position === false ? $value : \substr($value, $position + 2);
    }
}
