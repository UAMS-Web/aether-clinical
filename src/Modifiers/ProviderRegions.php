<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use Statamic\Entries\Entry;
use Statamic\Modifiers\Modifier;
use UAMSWeb\Aether\Clinical\Support\ProviderCardMark;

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
        $days = ProviderCardMark::days();

        foreach (is_iterable($value) ? $value : [] as $person) {
            if ($days === null || ! $person instanceof Entry) {
                array_push($slugs, ...$this->regionsOf($person));

                continue;
            }

            // Kept beside the stored card, under the same mark, so the person is not built again
            /** @var list<string> $stored */
            $stored = cache()->remember(
                'aether-clinical::provider-regions::'.hash('sha256', serialize(ProviderCardMark::of($person))),
                now()->addDays($days),
                fn (): array => $this->regionsOf($person),
            );
            array_push($slugs, ...$stored);
        }

        return implode(' ', array_unique($slugs));
    }

    /**
     * The region slugs of one person's card: none for a person with no display name, who has none.
     *
     * @return list<string>
     */
    private function regionsOf(mixed $person): array
    {
        if (in_array(data_get($this->read($person, 'display_name_full_with_clinical_credentials'), 'text'), [null, ''], true)) {
            return [];
        }

        return (new RegionSlugs)->index($this->read($person, 'regions'));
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
