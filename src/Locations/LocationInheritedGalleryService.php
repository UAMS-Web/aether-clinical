<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Locations;

use Illuminate\Support\Collection;
use Statamic\Contracts\Assets\Asset;
use Statamic\Entries\Entry;
use Statamic\Fields\Value;
use Statamic\Query\OrderedQueryBuilder;

/**
 * Resolves the photos a `clinical_locations` profile shows: its wayfinding photo
 * (UAMS-Web/aether-clinical#483) and its gallery (UAMS-Web/uams-statamic#1578).
 *
 * A standalone location shows its own `wayfinding_image` and `gallery_image`. A child location
 * takes each from its parent, walking up the tree, unless it overrides its parent's images
 * (`image_parent_override_query`) and that one field (`wayfinding_image_parent_override_query`,
 * `gallery_image_parent_override_query`); an overriding child shows its own, and an empty one
 * removes the parent's, as the fields' instructions say. This mirrors Find-a-Doc's
 * `single-locations.php`, and the blueprint shows each field only to a location that owns it.
 */
final readonly class LocationInheritedGalleryService
{
    /**
     * The gallery field.
     */
    private const string GALLERY = 'gallery_image';

    /**
     * The toggle a child sets to override every parent image group.
     */
    private const string IMAGE_OVERRIDE = 'image_parent_override_query';

    /**
     * The toggle a child sets, within the image override, to override the parent gallery.
     */
    private const string GALLERY_OVERRIDE = 'gallery_image_parent_override_query';

    /**
     * The wayfinding photo field.
     */
    private const string WAYFINDING = 'wayfinding_image';

    /**
     * The toggle a child sets, within the image override, to override the parent wayfinding photo.
     */
    private const string WAYFINDING_OVERRIDE = 'wayfinding_image_parent_override_query';

    /**
     * @param  LocationInheritedAddressService  $addresses  Finds the parent location a child inherits from.
     */
    public function __construct(
        private LocationInheritedAddressService $addresses
    ) {}

    /**
     * The gallery assets a location shows, in their stored order.
     *
     * @param  Entry  $location  The location being shown.
     * @return list<Asset>
     */
    public function resolveGallery(
        Entry $location
    ): array {
        return $this->resolve($location, self::GALLERY, self::GALLERY_OVERRIDE);
    }

    /**
     * The wayfinding photo a location shows, as a list of one asset, or none.
     *
     * @param  Entry  $location  The location being shown.
     * @return list<Asset>
     */
    public function resolveWayfinding(
        Entry $location
    ): array {
        return $this->resolve($location, self::WAYFINDING, self::WAYFINDING_OVERRIDE);
    }

    /**
     * The assets of one photo field, from the location that owns it.
     *
     * @param  Entry  $location  The location being shown.
     * @param  string  $field  The photo field.
     * @param  string  $override  The toggle a child sets to override its parent's value of that field.
     * @return list<Asset>
     */
    private function resolve(Entry $location, string $field, string $override): array
    {
        // Walk to the location that owns the field, guarding against a cycle
        $owner = $location;
        $seen = [];
        while (! isset($seen[$this->key($owner)])) {
            // The loop reads the map with `isset()`, which is true for `false` as well,
            // so the stored value never matters.
            // @pest-mutate-ignore: TrueToFalse
            $seen[$this->key($owner)] = true;

            // A location with no parent location, or one overriding both toggles, owns the field
            $parent = $this->addresses->resolveParentLocation($owner);
            if (! $parent instanceof Entry || ($owner->get(self::IMAGE_OVERRIDE) && $owner->get($override))) {
                return $this->assets($owner, $field);
            }

            // Otherwise the photos come from further up the tree
            $owner = $parent;
        }

        // A cycle in the tree has no owner
        return [];
    }

    /**
     * The owner's augmented field, as a list of assets.
     *
     * @param  Entry  $owner  The location that owns the field.
     * @param  string  $field  The photo field.
     * @return list<Asset>
     */
    private function assets(Entry $owner, string $field): array
    {
        // Augment through the field, so a one-file field and a many-file field both resolve
        $value = $owner->augmentedValue($field);
        $value = $value instanceof Value ? $value->value() : $value;

        // A field holding several files augments to a query, not to the assets themselves
        $value = $value instanceof OrderedQueryBuilder ? $value->get() : $value;

        // Normalize one asset, a collection or a list to a list of assets
        $items = match (true) {
            $value instanceof Asset => [$value],
            $value instanceof Collection => $value->all(),
            \is_array($value) => $value,
            default => [],
        };

        return \array_values(\array_filter($items, static fn (mixed $item): bool => $item instanceof Asset));
    }

    /**
     * A key identifying a location on the walk.
     *
     * @param  Entry  $location  The location visited.
     */
    private function key(Entry $location): string
    {
        // Use the id, falling back to the object's identity for an unsaved entry
        $id = $location->id();

        return \is_string($id) || \is_int($id) ? (string) $id : \spl_object_hash($location);
    }
}
