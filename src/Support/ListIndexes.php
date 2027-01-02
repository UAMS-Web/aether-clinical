<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support;

use Statamic\Facades\Collection;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\CollectionEntriesStore;
use Statamic\Stache\Stores\EntriesStore;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The Stache indexes the provider, location, area of expertise and clinical resource lists read.
 *
 * Statamic builds an index the first time a query needs it, from every entry of the collection. A
 * warm builds the indexes a query has used before, so on a new server, or after a release adds a
 * filter, the first visitor waits instead: 374 s for the provider list of 4,395 people
 * (UAMS-Web/aether-clinical#498). Naming the indexes before a warm puts them in it.
 */
final class ListIndexes
{
    /**
     * The index names, by collection handle. The people collection's handle is the people add-on's.
     *
     * @var array<string, list<string>>
     */
    private const array CLINICAL = [
        'clinical_conditions' => [
            'alternate_name', 'data->alternate_name', 'data->searchable', 'data->title',
            'editors_only', 'published', 'redirect', 'title',
        ],
        'clinical_expertise' => [
            'alternate_name', 'blueprint', 'clinical_conditions',
            'clinical_expertise_related', 'clinical_locations', 'clinical_services',
            'data->alternate_name', 'data->clinical_locations', 'data->searchable', 'data->title',
            'editors_only', 'published', 'redirect', 'title',
        ],
        'clinical_locations' => [
            'alternate_name', 'blueprint', 'data->expertise', 'data->facility',
            'data->facility_query', 'data->location_types',
            'data->parent_address_override_facility_query', 'data->parent_address_override_query',
            'data->parent_address_override_street_query', 'data->regions', 'data->title', 'date',
            'editors_only', 'hidden_query', 'published', 'redirect', 'title',
        ],
        'clinical_resources' => [
            'blueprint', 'data->clinical_conditions', 'data->clinical_expertise',
            'data->clinical_locations', 'data->clinical_providers', 'data->clinical_services',
            'data->title', 'date', 'featured_provider', 'publish_depends_on', 'published', 'redirect',
        ],
        'clinical_services' => [
            'alternate_name', 'data->alternate_name', 'data->searchable', 'data->title',
            'editors_only', 'published', 'redirect', 'title',
        ],
        'patient_types' => ['alternate_name', 'published', 'redirect', 'title'],
        'points_of_interest' => ['data->regions'],
    ];

    /**
     * The people indexes. The eligibility, region and full-name ones hold computed values, which
     * are most of the wait.
     *
     * @var list<string>
     */
    private const array PEOPLE = [
        'clinical_locations', 'clinical_provider_profile_eligible_query', 'data->accepting_patients_query',
        'data->appointment_mode',
        'data->clinical_locations', 'data->clinical_resources', 'data->clinical_specializations', 'data->conditions',
        'data->expertise', 'data->gender', 'data->language', 'data->patient_types',
        'data->person_name', 'data->primary_care_query', 'data->title', 'data->treatments',
        'data->visibility_level', 'display_name_full_with_clinical_credentials', 'editors_only',
        'language', 'password_protected', 'person_name->first_name->text',
        'person_name->last_name->text', 'published',
        'redirect', 'regions', 'searchable',
    ];

    /**
     * The index names of every collection the lists read, by collection handle.
     *
     * @return array<string, list<string>>
     */
    public static function names(): array
    {
        return [...self::CLINICAL, PeopleCollection::handle() => self::PEOPLE];
    }

    /**
     * Record the indexes as used, so the next Stache warm builds them.
     */
    public function remember(): void
    {
        /** @var EntriesStore $entries */
        $entries = Stache::store('entries');

        foreach (self::names() as $handle => $names) {
            // A site need not carry every clinical collection
            if (! Collection::handleExists($handle)) {
                continue;
            }

            /** @var CollectionEntriesStore $store */
            $store = $entries->store($handle);
            foreach ($names as $name) {
                $store->cacheIndexUsage($name);
            }
        }
    }
}
