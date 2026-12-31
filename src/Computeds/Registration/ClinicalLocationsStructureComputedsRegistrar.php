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
 * `mobile-unit` term of `location_types` is named, so every view that hides a mobile unit's
 * address, map pin and Get Directions button reads the same flag.
 */
final class ClinicalLocationsStructureComputedsRegistrar
{
    /**
     * The slug of the `location_types` term that marks a mobile unit.
     */
    public const string MOBILE_UNIT_TERM = 'mobile-unit';

    /**
     * Register the parent-location name, URL and article computeds and the mobile-unit flag on `clinical_locations`.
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

        // Whether "the" goes before the parent's name in a phrase, as the parent's own `prepend_the` says
        // (UAMS-Web/aether-clinical#486).
        Collection::computed(
            'clinical_locations',
            'parent_location_prepend_the',
            static fn (Entry $entry, mixed $_stored): bool => self::parentEntry($entry)?->get('prepend_the') === true
        );

        // Whether the location carries the `mobile-unit` term, which hides its address, map pin and
        // Get Directions button (UAMS-Web/aether-clinical#231). A terms field stores a slug, or
        // `location_types::<slug>` on a field spanning taxonomies, so both forms count.
        Collection::computed(
            'clinical_locations',
            'is_mobile_unit',
            static fn (Entry $entry, mixed $_stored): bool => self::isMobileUnit($entry->get('location_types'))
        );
    }

    /**
     * Whether a stored `location_types` value includes the mobile-unit term.
     */
    private static function isMobileUnit(mixed $types): bool
    {
        return array_any(is_array($types) ? $types : [$types], fn ($type): bool => is_string($type) && in_array($type, [self::MOBILE_UNIT_TERM, 'location_types::'.self::MOBILE_UNIT_TERM], true));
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
