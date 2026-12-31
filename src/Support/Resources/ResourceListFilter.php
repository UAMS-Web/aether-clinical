<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Resources;

use UAMSWeb\Aether\Clinical\Locations\LocationListFilter;

/**
 * The filters chosen on the clinical resources list, as read from its query string
 * (UAMS-Web/aether-clinical#459). A blank or malformed value is no filter.
 */
final readonly class ResourceListFilter
{
    /**
     * @param  string  $term  The lower-cased search term, or ''.
     * @param  list<string>  $types  The chosen blueprint handles.
     * @param  string  $provider  The chosen provider's slug, or ''.
     * @param  string  $location  The chosen location's slug, or ''.
     * @param  string  $expertise  The chosen area of expertise's slug, or ''.
     * @param  string  $condition  The chosen condition's slug, or ''.
     * @param  string  $treatment  The chosen treatment's slug, or ''.
     */
    private function __construct(
        public string $term,
        public array $types,
        public string $provider,
        public string $location,
        public string $expertise,
        public string $condition,
        public string $treatment
    ) {}

    /**
     * @param  array<string, mixed>|\ArrayAccess<string, mixed>  $values  The query string, or a collection tag's parameters.
     */
    public static function from(array|\ArrayAccess $values): self
    {
        // A value that is not a string, such as a bare `?q` read as true, is no filter
        $string = static function (string $key) use ($values): string {
            $value = $values[$key] ?? null;

            return \is_string($value) ? \trim($value) : '';
        };

        return new self(
            \mb_strtolower($string('q')),
            LocationListFilter::slugs($values['type'] ?? null),
            $string('provider'),
            $string('location'),
            $string('expertise'),
            $string('condition'),
            $string('treatment')
        );
    }

    public function isEmpty(): bool
    {
        return $this->term === '' && $this->types === [] && $this->provider === '' && $this->location === ''
            && $this->expertise === '' && $this->condition === '' && $this->treatment === '';
    }
}
