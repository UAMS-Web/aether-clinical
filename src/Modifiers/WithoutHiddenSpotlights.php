<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Modifiers;

use DateTimeInterface;
use Statamic\Entries\Entry;
use Statamic\Modifiers\Modifier;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;
use UAMSWeb\Aether\People\Support\ListNormalizer;

/**
 * Antlers modifier: a list of related resources without the spotlights of providers without a public profile page.
 *
 * Use it where a hand-picked or related list of clinical resources is rendered, and gate the
 * list's heading on the result:
 *   {{ $listed = clinical_resources | without_hidden_spotlights }}
 * `without_hidden_spotlights:newest` also puts them newest first by date, for a list cut to its
 * latest few.
 */
class WithoutHiddenSpotlights extends Modifier
{
    /**
     * The entries that are not hidden spotlights, in their stored order unless `newest` is asked for.
     *
     * @param  mixed  $value  A list-like value of entries (augmented `entries` field, collection, lazy query, or array)
     * @param  array<int|string, mixed>  $params  `newest` to sort by date, latest first
     * @param  array<string, mixed>  $context  Unused
     * @return list<mixed> The entries to list
     */
    public function index(
        $value,
        array $params,
        array $context
    ): array {
        $spotlights = app(HiddenSpotlights::class);

        $listed = array_values(array_filter(
            (new ListNormalizer)->normalize($value),
            static fn (mixed $item): bool => ! $item instanceof Entry || ! $spotlights->isHidden($item),
        ));

        if (($params[0] ?? null) === 'newest') {
            usort($listed, fn (mixed $a, mixed $b): int => $this->timestamp($b) <=> $this->timestamp($a));
        }

        return $listed;
    }

    /**
     * A listed entry's date as a timestamp, or 0 when it has none.
     */
    private function timestamp(mixed $item): int
    {
        $date = $item instanceof Entry ? $item->date() : null;

        return $date instanceof DateTimeInterface ? $date->getTimestamp() : 0;
    }
}
