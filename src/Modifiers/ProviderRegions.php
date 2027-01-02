<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Entries\Entry;
use Statamic\Modifiers\Modifier;

/**
 * The region slugs the listed provider cards carry, for the "Any Region" filter.
 *
 * It reads two values of each person. A template loop over the people would build every field of
 * every one of them to read the same two (UAMS-Web/aether-clinical#609).
 */
class ProviderRegions extends Modifier
{
    /**
     * The distinct region slugs of the people who have a card.
     *
     * @param  mixed  $value  The provider entries a section lists
     * @param  array<int|string, mixed>  $params  Unused
     * @param  array<string, mixed>  $context  Unused
     * @return string The slugs with spaces between them, in first-seen order
     */
    public function index($value, array $params = [], array $context = []): string
    {
        $slugs = [];
        $reader = new RegionSlugs;

        foreach (is_iterable($value) ? $value : [] as $person) {
            // A person with no display name has no card
            if (in_array(data_get($this->read($person, 'display_name_full_with_clinical_credentials'), 'text'), [null, ''], true)) {
                continue;
            }

            array_push($slugs, ...$reader->index($this->read($person, 'regions')));
        }

        return implode(' ', array_unique($slugs));
    }

    /**
     * One value of a person, from an entry or from an augmented array.
     */
    private function read(mixed $person, string $handle): mixed
    {
        if ($person instanceof Entry) {
            return $person->value($handle);
        }

        return is_array($person) ? ($person[$handle] ?? null) : null;
    }
}
