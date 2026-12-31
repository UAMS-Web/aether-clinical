<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Structures\Page;

/**
 * Registers `clinical_locations` structural computeds: the patient-facing name and
 * profile URL of a location's structure-tree parent.
 *
 * The directory card renders a "Part of {parent}" subtitle for a child location
 * (UAMS-Web/uams-statamic-archive#1465). The parent is a structural (tree) relationship, not a stored field, so
 * `{{ parent }}` is not exposed in the collection-tag listing augmentation: these
 * computeds surface it as ordinary augmented keys the card can read in the loop. A
 * top-level location has no tree parent, so both resolve to `null`.
 *
 * It also registers `is_mobile_unit` (UAMS-Web/aether-clinical#231): the one place the
 * `mobile-unit` term of `location_types` is named. `hides_address` (UAMS-Web/aether-clinical#367)
 * is true for a mobile unit, a virtual location and an in-home service, and every view that hides
 * an address, map pin and Get Directions button reads it.
 */
final class ClinicalLocationsStructureComputedsRegistrar
{
    /**
     * The slug of the `location_types` term that marks a mobile unit.
     */
    public const string MOBILE_UNIT_TERM = 'mobile-unit';

    /**
     * The slug of the `location_types` term that marks care given by video or phone only.
     */
    public const string VIRTUAL_CARE_TERM = 'virtual-care';

    /**
     * The slug of the `location_types` term that marks care given in the patient's home.
     */
    public const string IN_HOME_CARE_TERM = 'in-home-care';

    /**
     * Register the parent-location name and URL computeds and the location type flags on `clinical_locations`.
     */
    public function register(): void
    {
        // The parent location's patient-facing name (the clean `generic_name` over
        // the disambiguated `title`), or null for a top-level location.
        Collection::computed(
            'clinical_locations',
            'parent_location_name',
            static fn (Entry $entry, mixed $_stored): ?string => self::parentName($entry)
        );

        // The parent location's profile URL, or null when it has no parent (or the
        // parent is not routable). Entry::url() is typed loosely, so narrow to a string.
        Collection::computed(
            'clinical_locations',
            'parent_location_url',
            static function (Entry $entry, mixed $_stored): ?string {
                $url = self::parentEntry($entry)?->url();

                return is_string($url) ? $url : null;
            }
        );

        // Whether the location carries the `mobile-unit` term (UAMS-Web/aether-clinical#231)
        Collection::computed(
            'clinical_locations',
            'is_mobile_unit',
            static fn (Entry $entry, mixed $_stored): bool => self::hasType($entry->get('location_types'), [self::MOBILE_UNIT_TERM])
        );

        // Whether the location has no address for a patient to go to, which hides its address,
        // map pin and Get Directions button (UAMS-Web/aether-clinical#367)
        Collection::computed(
            'clinical_locations',
            'hides_address',
            static fn (Entry $entry, mixed $_stored): bool => self::hasType($entry->get('location_types'), [self::MOBILE_UNIT_TERM, self::VIRTUAL_CARE_TERM, self::IN_HOME_CARE_TERM])
        );
    }

    /**
     * Whether a stored `location_types` value includes one of the terms. A terms field stores a
     * slug, or `location_types::<slug>` on a field spanning taxonomies, so both forms count.
     *
     * @param  mixed  $types  The stored value.
     * @param  list<string>  $terms  The term slugs looked for.
     */
    private static function hasType(mixed $types, array $terms): bool
    {
        return array_any(is_array($types) ? $types : [$types], static fn (mixed $type): bool => is_string($type) && in_array(str_replace('location_types::', '', $type), $terms, true));
    }

    /**
     * Resolve the parent location's patient-facing name, or null when there is no parent.
     */
    private static function parentName(Entry $entry): ?string
    {
        $parent = self::parentEntry($entry);

        if (! $parent instanceof Entry) {
            return null;
        }

        $name = $parent->get('generic_name') ?: $parent->get('title');

        return is_string($name) ? $name : null;
    }

    /**
     * Resolve the structure-tree parent entry, unwrapping the `Page` the structure
     * returns; null for a top-level location (or when the parent has no entry).
     */
    private static function parentEntry(Entry $entry): ?Entry
    {
        $parent = $entry->parent();

        if ($parent instanceof Page) {
            $parent = $parent->entry();
        }

        return $parent instanceof Entry ? $parent : null;
    }
}
