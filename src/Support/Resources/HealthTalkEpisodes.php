<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Resources;

use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;

/**
 * Which entries are UAMS Health Talk episodes a page may list, and in what order.
 *
 * Provider profiles (UAMS-Web/aether-clinical#370) and area of expertise pages
 * (UAMS-Web/aether-clinical#487) find their entries differently and list them by the same rules.
 */
final class HealthTalkEpisodes
{
    /**
     * The blueprint of a podcast episode, in `clinical_resources` and in `posts`.
     */
    public const string BLUEPRINT = 'audio';

    /**
     * The `audio_series` term of the podcast.
     */
    private const string SERIES = 'uams-health-talk';

    /**
     * The listed episodes among the given values, newest first.
     *
     * @param  iterable<mixed>  $candidates  Anything a relationship or a query may hold.
     * @return list<Entry>
     */
    public static function listed(iterable $candidates): array
    {
        $episodes = [];

        foreach ($candidates as $candidate) {
            if ($candidate instanceof Entry && self::isListed($candidate)) {
                $episodes[] = $candidate;
            }
        }

        usort($episodes, static fn (Entry $a, Entry $b): int => self::timestamp($b) <=> self::timestamp($a));

        return $episodes;
    }

    /**
     * Whether an entry is a published episode of the series with a page to link to.
     */
    private static function isListed(Entry $entry): bool
    {
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint
            && $blueprint->handle() === self::BLUEPRINT
            && self::isInSeries($entry->value('series'))
            && $entry->status() === 'published'
            && \is_string($entry->url());
    }

    /**
     * Whether a stored `series` value names the podcast.
     *
     * The field takes one term, which the Control Panel stores as a string and an import may store as
     * a one-item list.
     */
    private static function isInSeries(mixed $series): bool
    {
        return $series === self::SERIES || $series === [self::SERIES];
    }

    /**
     * An episode's date as a timestamp, or 0 when it has none.
     */
    private static function timestamp(Entry $entry): int
    {
        $date = $entry->date();

        return $date instanceof \DateTimeInterface ? $date->getTimestamp() : 0;
    }
}
