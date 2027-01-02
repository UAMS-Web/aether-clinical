<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Lists;

use Closure;

/**
 * Translates the query string of a Find-a-Doc list, as WordPress wrote it, into the names and
 * values the same list reads here (UAMS-Web/aether-clinical#621).
 *
 * WordPress named a filter `_location_type`, joined several values with commas, and named a
 * related page by its post id or by a slug of its own. It reads nothing from Statamic: the two
 * lookups it needs are passed in.
 */
final readonly class WordPressListQuery
{
    /**
     * For each list, by the last segment of its address: the WordPress name, then the name here,
     * the kind of value, and whether the list reads several. A null name is a setting with no
     * equivalent, which is dropped.
     *
     * @var array<string, array<string, array{0: string|null, 1: string, 2?: bool}>>
     */
    private const array LISTS = [
        'provider' => [
            '_alpha' => ['alpha', 'text'],
            '_primary_care' => ['primary_care', 'toggle'],
            '_physician_areas_of_expertise' => ['expertise', 'clinical_expertise', true],
            '_conditions' => ['conditions', 'clinical_conditions', true],
            '_treatments_procedures' => ['treatments', 'clinical_services', true],
            '_patient_types' => ['patient_types', 'slug', true],
            '_physician_gender' => ['gender', 'slug', true],
            '_physician_language' => ['language', 'slug', true],
            '_locations' => ['location', 'clinical_locations', true],
            '_provider_region' => ['region', 'slug', true],
        ],
        'location' => [
            '_location_type' => ['type', 'slug', true],
            '_location_region' => ['region', 'slug', true],
            '_location_aoe' => ['expertise', 'clinical_expertise'],
        ],
        'clinical-resource' => [
            '_resource_provider' => ['provider', 'provider'],
            '_resource_locations' => ['location', 'slug'],
            '_resource_type' => ['type', 'resource_type', true],
            '_resource_aoe' => ['expertise', 'slug'],
            '_resource_conditions' => ['condition', 'slug'],
            '_resource_treatments' => ['treatment', 'slug'],
        ],
    ];

    /**
     * The names every list had.
     *
     * @var array<string, array{0: string|null, 1: string}>
     */
    private const array SHARED = [
        '_paged' => ['page', 'page'],
        '_sort' => [null, 'text'],
        '_per_page' => [null, 'text'],
    ];

    /**
     * WordPress's resource types, to the handles of the blueprints here.
     *
     * @var array<string, string>
     */
    private const array RESOURCE_TYPES = [
        'text' => 'article',
        'video' => 'video',
        'doc' => 'document',
        'provider_spotlight' => 'provider_spotlight',
    ];

    /**
     * @param  Closure(string, list<int>): list<string>  $slugsForIds  The slugs of the entries of a collection that hold these WordPress ids.
     * @param  Closure(string): ?string  $providerSlug  The slug of the person WordPress listed under this value, or null.
     */
    public function __construct(
        private Closure $slugsForIds,
        private Closure $providerSlug
    ) {}

    /**
     * The query string to use instead, or null when the address has no WordPress name to replace.
     *
     * A value that names nothing here is left out, so the list shows more rather than failing.
     * Any other parameter is kept, and none of the result's names is a WordPress one, so the
     * address it leads to is never translated again.
     *
     * @param  string  $list  The last segment of the list's address.
     * @param  array<array-key, mixed>  $query  The request's query string.
     * @return array<array-key, mixed>|null
     */
    public function translate(string $list, array $query): ?array
    {
        $names = $this->names($list);

        if ($names === null) {
            return null;
        }

        $old = array_intersect_key($query, $names);

        if ($old === []) {
            return null;
        }

        $translated = array_diff_key($query, $old);

        foreach ($old as $key => $value) {
            $rule = $names[$key];
            [$name, $kind] = $rule;

            if ($name === null || ! \is_string($value)) {
                continue;
            }

            $values = $this->values($kind, $value);

            if ($values === []) {
                continue;
            }

            $translated[$name] = ($rule[2] ?? false) && \count($values) > 1 ? $values : $values[0];
        }

        return $translated;
    }

    /**
     * The WordPress names one list had, or null when the address is not a list's.
     *
     * @return array<string, array{0: string|null, 1: string, 2?: bool}>|null
     */
    private function names(string $list): ?array
    {
        return isset(self::LISTS[$list]) ? [...self::LISTS[$list], ...self::SHARED] : null;
    }

    /**
     * The values here for one WordPress value, which may hold several joined by commas.
     *
     * @return list<string>
     */
    private function values(string $kind, string $value): array
    {
        $given = array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => $item !== ''));

        if ($given === []) {
            return [];
        }

        return match ($kind) {
            'text' => [$given[0]],
            // Page 1 is the list's own address
            'page' => ctype_digit($given[0]) && (int) $given[0] > 1 ? [(string) (int) $given[0]] : [],
            'toggle' => $given[0] === '1' ? ['yes'] : [],
            'slug' => array_values(array_filter($given, $this->isSlug(...))),
            'resource_type' => array_values(array_filter(array_map(static fn (string $type): ?string => self::RESOURCE_TYPES[$type] ?? null, $given))),
            'provider' => $this->person($given[0]),
            default => ($this->slugsForIds)($kind, array_values(array_map(intval(...), array_filter($given, ctype_digit(...))))),
        };
    }

    /**
     * The slug here of the person WordPress listed under a value, as a list.
     *
     * @return list<string>
     */
    private function person(string $value): array
    {
        $slug = ($this->providerSlug)($value);

        return $slug === null ? [] : [$slug];
    }

    /**
     * Whether a value has the form of a slug.
     */
    private function isSlug(string $value): bool
    {
        return preg_match('/^[\p{L}\p{N}_-]+$/u', $value) === 1;
    }
}
