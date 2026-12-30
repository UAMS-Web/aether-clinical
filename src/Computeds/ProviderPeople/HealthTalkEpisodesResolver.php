<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\ProviderPeople;

use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;
use Statamic\Stache\Repositories\EntryRepository as StacheEntryRepository;
use UAMSWeb\Aether\People\Support\ListNormalizer;

/**
 * The UAMS Health Talk episodes a provider is credited on, newest first (UAMS-Web/aether-clinical#370).
 *
 * The site registers `credited_content` on `people`: the published entries that credit the person in
 * any role. This narrows it to the episodes the podcast section of the clinical provider lens lists.
 *
 * A template cannot read `credited_content` itself. The computed returns an `EntryCollection`, and the
 * `entries` fieldtype takes that collection for a single id when it augments the value. The value is
 * read here instead, and `health_talk_episodes` has no blueprint field, so it reaches the template as
 * the plain list this returns.
 */
final readonly class HealthTalkEpisodesResolver
{
    /**
     * The computed the site registers on `people`.
     */
    private const string CREDITED_CONTENT = 'credited_content';

    /**
     * The blueprint of a podcast episode, in `clinical_resources` and in `posts`.
     */
    private const string EPISODE_BLUEPRINT = 'audio';

    /**
     * The `audio_series` term of the podcast.
     */
    private const string SERIES = 'uams-health-talk';

    /**
     * @param  StacheEntryRepository  $entries  Statamic Stache entry repository (`find`).
     */
    public function __construct(
        private StacheEntryRepository $entries
    ) {}

    /**
     * The episodes to list for one provider.
     *
     * Statamic hands a computed callback a copy of the entry with its computeds turned off, on which
     * `credited_content` is always null. The provider is therefore read again from the Stache.
     *
     * @return list<Entry>
     */
    public function resolve(Entry $entry): array
    {
        $id = $entry->id();
        $provider = \is_string($id) ? $this->entries->find($id) : null;

        if (! $provider instanceof Entry) {
            return [];
        }

        $episodes = [];

        foreach (new ListNormalizer()->normalize($provider->value(self::CREDITED_CONTENT)) as $credited) {
            if ($credited instanceof Entry && $this->isListedEpisode($credited)) {
                $episodes[] = $credited;
            }
        }

        usort($episodes, fn (Entry $a, Entry $b): int => $this->timestamp($b) <=> $this->timestamp($a));

        return $episodes;
    }

    /**
     * Whether an entry is a published episode of the series with a page to link to.
     */
    private function isListedEpisode(Entry $entry): bool
    {
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint
            && $blueprint->handle() === self::EPISODE_BLUEPRINT
            && $this->isInSeries($entry->value('series'))
            && $entry->status() === 'published'
            && \is_string($entry->url());
    }

    /**
     * Whether a stored `series` value names the podcast.
     *
     * The field takes one term, which the Control Panel stores as a string and an import may store as
     * a one-item list.
     */
    private function isInSeries(mixed $series): bool
    {
        return $series === self::SERIES || $series === [self::SERIES];
    }

    /**
     * An episode's date as a timestamp, or 0 when it has none.
     */
    private function timestamp(Entry $entry): int
    {
        $date = $entry->date();

        return $date instanceof \DateTimeInterface ? $date->getTimestamp() : 0;
    }
}
