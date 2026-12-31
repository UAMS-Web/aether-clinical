<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\ProviderPeople;

use Spatie\Blink\Blink as SpatieBlink;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Blink;
use Statamic\Stache\Repositories\EntryRepository as StacheEntryRepository;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Support\ClinicalProviderProfileEligibility;

/**
 * The clinical half of the providers listing computeds: what a person's linked locations, expertise,
 * conditions and services contribute, and whether the profile is clinically eligible.
 *
 * The person-name, separation and searchability computeds stay with the people add-on.
 */
class ProviderLayerListingComputedValues
{
    /**
     * The `Blink` store of each location's regions, forgotten when an entry is saved or deleted.
     */
    public const string LOCATION_REGIONS = 'aether-clinical:location-regions';

    /**
     * @param  ClinicalProviderProfileEligibility  $clinicalProviderProfileEligibility  Eligibility evaluator for clinical profile computeds
     * @param  StacheEntryRepository  $entries  Statamic Stache entry repository (`whereInId`, `find`, etc.)
     * @param  LocationInheritedAddressService  $locationAddress  Resolves a location's regions through its ancestors
     */
    public function __construct(
        private readonly ClinicalProviderProfileEligibility $clinicalProviderProfileEligibility,
        private readonly StacheEntryRepository $entries,
        private readonly LocationInheritedAddressService $locationAddress
    ) {}

    /**
     * Distinct `brand_organization` values from linked location entries.
     *
     * @param  Entry  $entry  Provider or people entry with `clinical_locations` IDs
     * @return array<array-key, mixed> Non-empty brand organization values
     */
    public function computeBrandOrganizations(
        Entry $entry
    ): array {
        // Get the location IDs from the entry
        $locationIds = $entry->get(
            'clinical_locations',
            []
        );

        // Return early if the location IDs are empty
        if (empty($locationIds)) {
            return [];
        }

        // Get the locations from the location IDs
        /** @var EntryCollection<int, Entry> $locations */
        $locations = $this->entries->whereInId($locationIds);

        // Return the brand organization values from the locations
        return $locations
            ->map(fn (mixed $location) => $location instanceof Entry ? $location->get('brand_organization') : null)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Distinct region values from linked location entries.
     *
     * @param  Entry  $entry  Provider or people entry with `clinical_locations` IDs
     * @return array<array-key, mixed> Non-empty region values
     */
    public function computeRegions(
        Entry $entry
    ): array {
        // Get the location IDs from the entry
        $locationIds = $entry->get(
            'clinical_locations',
            []
        );

        // Return early if the location IDs are empty
        if (empty($locationIds)) {
            return [];
        }

        // Keep the ids, a single stored one included
        $locationIds = array_values(array_filter((array) $locationIds, is_string(...)));

        // Keep each location's answer, so providers who share one do not work it out again
        /** @var SpatieBlink $known */
        $known = Blink::store(self::LOCATION_REGIONS);

        // Load only the locations not yet answered
        $unknown = array_values(array_filter($locationIds, static fn (string $id): bool => ! $known->has($id)));
        if ($unknown !== []) {
            $locations = $this->entries->whereInId($unknown);

            // A child location that inherits its street group takes its parent's region
            // (UAMS-Web/uams-statamic-archive#2608)
            foreach ($locations as $location) {
                $id = $location instanceof Entry ? $location->id() : null;
                if (is_string($id)) {
                    $known->put($id, $this->locationAddress->resolveRegions($location));
                }
            }
        }

        // Return each region once, in the order of the linked locations
        $regions = array_map(static fn (string $id): mixed => $known->get($id), $locationIds);

        return array_values(array_unique(array_filter($regions), SORT_REGULAR));
    }

    /**
     * Portal value from the first linked location entry, if any.
     *
     * @param  Entry  $entry  Provider or people entry with `clinical_locations` IDs
     * @return mixed Stored `portal` field value from the first location, or null
     */
    public function computePortal(
        Entry $entry
    ): mixed {
        // Get the location IDs from the entry
        /** @var array<array-key, mixed> $locationIds */
        $locationIds = $entry->get(
            'clinical_locations',
            []
        );

        // Return early if the location IDs are empty
        if (empty($locationIds)) {
            return null;
        }

        // Get the first location from the location IDs
        $firstLocation = $this->entries->find($locationIds[0]);

        // Return early if the first location is not an entry
        if (! $firstLocation instanceof Entry) {
            return null;
        }

        // Return the portal value from the first location
        return $firstLocation->get('portals');
    }

    /**
     * Semicolon-delimited ASP filter string from expertise, conditions, and treatments
     * titles.
     *
     * @param  Entry  $entry  Provider or people entry with taxonomy relation IDs
     * @return string Unique related entry titles joined with `; `
     */
    public function computeAspFilter(
        Entry $entry
    ): string {
        // Initialize an empty array for the titles
        $titles = [];

        // Get the expertise IDs from the entry
        $expertiseIds = $entry->get(
            'expertise',
            []
        );

        // Check if the expertise IDs are not empty
        if (! empty($expertiseIds)) {
            // Get the expertise titles from the expertise IDs
            /** @var EntryCollection<int, Entry> $expertiseEntries */
            $expertiseEntries = $this->entries->whereInId($expertiseIds);
            $expertiseTitles = $expertiseEntries
                ->filter(
                    fn (mixed $e): bool => $e instanceof Entry && $e->collectionHandle() === 'clinical_expertise'
                )
                ->pluck('title')
                ->filter()
                ->all();

            // Start the titles with the expertise titles (the list is still empty here)
            $titles = $expertiseTitles;
        }

        // Get the condition IDs from the entry
        $conditionIds = $entry->get(
            'conditions',
            []
        );

        // Check if the condition IDs are not empty
        if (! empty($conditionIds)) {
            // Get the condition titles from the condition IDs
            /** @var EntryCollection<int, Entry> $conditionEntries */
            $conditionEntries = $this->entries->whereInId($conditionIds);
            $conditionTitles = $conditionEntries
                ->filter(
                    fn (mixed $e): bool => $e instanceof Entry && $e->collectionHandle() === 'clinical_conditions'
                )
                ->pluck('title')
                ->filter()
                ->all();

            // Merge the condition titles into the titles array
            $titles = [
                ...$titles,
                ...$conditionTitles,
            ];
        }

        // Get the treatment IDs from the entry
        $treatmentIds = $entry->get(
            'treatments',
            []
        );

        // Check if the treatment IDs are not empty
        if (! empty($treatmentIds)) {
            // Get the treatment titles from the treatment IDs
            /** @var EntryCollection<int, Entry> $treatmentEntries */
            $treatmentEntries = $this->entries->whereInId($treatmentIds);
            $treatmentTitles = $treatmentEntries
                ->filter(
                    fn (mixed $e): bool => $e instanceof Entry && $e->collectionHandle() === 'clinical_services'
                )
                ->pluck('title')
                ->filter()
                ->all();

            // Merge the treatment titles into the titles array
            $titles = [
                ...$titles,
                ...$treatmentTitles,
            ];
        }

        // Get the unique titles from the titles array
        /** @var array<int, string> $uniqueTitles */
        $uniqueTitles = collect($titles)
            ->unique()
            ->filter()
            ->values()
            ->all();

        // Return the unique titles joined with `; `
        return \implode(
            '; ',
            $uniqueTitles
        );
    }

    /**
     * Whether the entry qualifies for the clinical provider profile eligibility
     * query computed.
     *
     * @param  Entry  $entry  People entry (or providers when applicable)
     * @return bool True when the entry passes clinical provider profile eligibility rules
     */
    public function computeClinicalProviderProfileEligibleQuery(
        Entry $entry
    ): bool {
        // ---
        // Return true if the entry qualifies for the clinical provider profile
        // eligibility query
        // ---
        return $this->clinicalProviderProfileEligibility->qualifies($entry);
    }
}
