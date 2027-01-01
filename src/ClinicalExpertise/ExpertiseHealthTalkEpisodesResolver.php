<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\ClinicalExpertise;

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Support\Resources\HealthTalkEpisodes;

/**
 * The UAMS Health Talk episodes linked to an area of expertise, newest first (UAMS-Web/aether-clinical#487).
 *
 * An episode belongs to an area when its own `clinical_expertise` field links the area. The area's
 * `podcast_topic_name_uams_health_talk` is not read: it is a label of the RadioMD player, and the
 * episodes the site holds do not store their topics.
 */
final readonly class ExpertiseHealthTalkEpisodesResolver
{
    /**
     * The collection the podcast sync writes episodes to.
     */
    private const string COLLECTION = 'clinical_resources';

    /**
     * The episodes to list for one area of expertise.
     *
     * @return list<Entry>
     */
    public function resolve(Entry $area): array
    {
        $id = $area->id();

        if (! \is_string($id)) {
            return [];
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);
        $query->where('blueprint', HealthTalkEpisodes::BLUEPRINT);
        // The stored list, by the index name the resource lists use, so a Stache warm builds it
        $query->whereJsonContains('data->clinical_expertise', $id);

        /** @var EntryCollection<int, Entry> $entries */
        $entries = $query->get();

        return HealthTalkEpisodes::listed($entries);
    }
}
