<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\ProviderPeople;

use Statamic\Entries\Entry;
use Statamic\Stache\Repositories\EntryRepository as StacheEntryRepository;
use UAMSWeb\Aether\Clinical\Support\Resources\HealthTalkEpisodes;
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

        return HealthTalkEpisodes::listed(new ListNormalizer()->normalize($provider->value(self::CREDITED_CONTENT)));
    }
}
