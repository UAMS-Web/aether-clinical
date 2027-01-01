<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Providers;

use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;

/**
 * The provider list's filters, read from its query string (UAMS-Web/aether-clinical#458).
 *
 * The parameter names are the ones the list has always written to its address, so an address
 * saved earlier still filters.
 */
final readonly class ProviderListFilter
{
    /**
     * The filters that match a related entry's slug, and the collection each names.
     *
     * @var array<string, string>
     */
    public const array RELATIONS = [
        'expertise' => 'clinical_expertise',
        'conditions' => 'clinical_conditions',
        'treatments' => 'clinical_services',
        'patient_types' => 'patient_types',
        'location' => 'clinical_locations',
    ];

    /**
     * The filters in the order the list shows them.
     *
     * @var list<string>
     */
    public const array KEYS = ['primary_care', 'accepting_patients', 'expertise', 'conditions', 'treatments', 'patient_types', 'gender', 'language', 'location', 'region'];

    /**
     * @param  string  $term  The name searched for, in lower case, or ''.
     * @param  string  $alpha  The letter last names start with, in upper case, or ''.
     * @param  array<string, list<string>>  $chosen  The chosen values of each filter that has one.
     */
    public function __construct(
        public string $term = '',
        public string $alpha = '',
        public array $chosen = []
    ) {}

    /**
     * The text of a value of Statamic's `get` variable, which arrives HTML-encoded.
     */
    public static function decode(mixed $value): string
    {
        return \is_string($value) ? \html_entity_decode($value, ENT_QUOTES | ENT_HTML5) : '';
    }

    /**
     * Read the filters from the query string; a blank value is no filter.
     *
     * @param  array<string, mixed>  $query
     */
    public static function from(array $query): self
    {
        $term = \mb_strtolower(\trim(self::decode($query['q'] ?? null)));
        $alpha = \is_string($query['alpha'] ?? null) ? \mb_strtoupper(\trim($query['alpha'])) : '';

        $chosen = [];
        foreach (self::KEYS as $key) {
            $values = LocationListFilter::slugs($query[$key] ?? null);
            if ($values !== []) {
                $chosen[$key] = $values;
            }
        }

        return new self($term, $alpha, $chosen);
    }

    /**
     * Whether anything is chosen.
     */
    public function filtering(): bool
    {
        return $this->term !== '' || $this->alpha !== '' || $this->chosen !== [];
    }
}
