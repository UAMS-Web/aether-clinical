<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Assets\Asset;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Value;
use Statamic\Structures\Page;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedAddressService;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedGalleryService;

uses(MockeryPHPUnitIntegration::class);

/**
 * Unit tests for `LocationInheritedGalleryService`: which location's `gallery_image`
 * (UAMS-Web/uams-statamic#1578) and `wayfinding_image` (UAMS-Web/aether-clinical#483) a profile
 * shows. Mocked, as the sibling
 * `LocationInheritedAddressServiceTest` is, with the parent resolved through the real
 * address service over a mocked tree.
 *
 * @command  vendor/bin/pest tests/Integration/Services/Locations/LocationInheritedGalleryServiceTest.php
 */

/**
 * A mocked location with a gallery, parent page and override toggles.
 *
 * @param  int|string  $id  The entry id; an integer stands in for a numeric id a repository may return.
 * @param  list<mixed>|Asset|null  $gallery  The augmented gallery value.
 * @param  Asset|null  $wayfinding  The augmented wayfinding photo.
 * @param  bool  $wrapInValue  Whether `augmentedValue()` wraps the gallery in a `Value`, as Statamic does, or returns it bare.
 */
function makeGalleryLocation(
    int|string $id,
    ?string $parentId = null,
    array|Asset|null $gallery = null,
    bool $imageOverride = false,
    bool $galleryOverride = false,
    bool $wrapInValue = true,
    ?Asset $wayfinding = null,
    bool $wayfindingOverride = false
): Entry&MockInterface {
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn('location');

    $page = null;
    if ($parentId !== null) {
        $page = Mockery::mock(Page::class);
        $page->shouldReceive('id')->andReturn($parentId);
    }

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('parent')->andReturn($page);
    $entry->shouldReceive('get')->with('image_parent_override_query')->andReturn($imageOverride);
    $entry->shouldReceive('get')->with('gallery_image_parent_override_query')->andReturn($galleryOverride);
    $entry->shouldReceive('get')->with('wayfinding_image_parent_override_query')->andReturn($wayfindingOverride);
    $entry->shouldReceive('augmentedValue')->with('wayfinding_image')->andReturn(new Value($wayfinding));
    $entry->shouldReceive('augmentedValue')->with('gallery_image')->andReturn(
        $wrapInValue ? new Value(is_array($gallery) ? new Collection($gallery) : $gallery) : $gallery
    );

    return $entry;
}

/**
 * A mocked gallery asset.
 */
function makeGalleryAsset(): Asset&MockInterface
{
    return Mockery::mock(Asset::class);
}

function galleryResolver(): LocationInheritedGalleryService
{
    return new LocationInheritedGalleryService(new LocationInheritedAddressService(new FacilityInheritedAddressService));
}

it('returns a standalone location own gallery, in stored order', function (): void {
    $first = makeGalleryAsset();
    $second = makeGalleryAsset();

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('loc1', null, [$first, $second])))->toBe([$first, $second]);
});

it('returns a single-asset gallery as a list', function (): void {
    $only = makeGalleryAsset();

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('loc1', null, $only)))->toBe([$only]);
});

it('returns an empty list for a location with no gallery', function (): void {
    expect(galleryResolver()->resolveGallery(makeGalleryLocation('loc1')))->toBe([]);
});

it('inherits the parent gallery, walking up the tree', function (): void {
    $photo = makeGalleryAsset();
    EntryFacade::shouldReceive('find')->with('gp')->andReturn(makeGalleryLocation('gp', null, [$photo]));
    EntryFacade::shouldReceive('find')->with('p')->andReturn(makeGalleryLocation('p', 'gp'));

    // The child's own stored gallery is ignored: the blueprint hides the field from it.
    expect(galleryResolver()->resolveGallery(makeGalleryLocation('child', 'p', [makeGalleryAsset()])))->toBe([$photo]);
});

it('shows a child own gallery only when it overrides both the images and the gallery', function (bool $imageOverride, bool $galleryOverride, string $expected): void {
    $parentPhoto = makeGalleryAsset();
    $ownPhoto = makeGalleryAsset();
    EntryFacade::shouldReceive('find')->with('p')->andReturn(makeGalleryLocation('p', null, [$parentPhoto]));

    $resolved = galleryResolver()->resolveGallery(makeGalleryLocation('child', 'p', [$ownPhoto], $imageOverride, $galleryOverride));

    expect($resolved)->toBe($expected === 'own' ? [$ownPhoto] : [$parentPhoto]);
})->with([
    'both overrides' => [true, true, 'own'],
    'image override only' => [true, false, 'parent'],
    'gallery override only' => [false, true, 'parent'],
]);

it('lets an overriding child with no gallery remove the parent gallery', function (): void {
    EntryFacade::shouldReceive('find')->with('p')->andReturn(makeGalleryLocation('p', null, [makeGalleryAsset()]));

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('child', 'p', null, true, true)))->toBe([]);
});

it('returns an empty list rather than looping on a cycle in the tree', function (): void {
    EntryFacade::shouldReceive('find')->with('a')->andReturn(makeGalleryLocation('a', 'b', [makeGalleryAsset()]));
    EntryFacade::shouldReceive('find')->with('b')->andReturn(makeGalleryLocation('b', 'a', [makeGalleryAsset()]));

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('a', 'b')))->toBe([]);
});

it('stops at the first location whose id it has already seen, even when the repository returns a new object for it', function (): void {
    // The walk keys each location by id, so `a` loaded again ends the walk at once; keyed by
    // object identity it would walk on to `b` a second time.
    EntryFacade::shouldReceive('find')->once()->with('b')->andReturn(makeGalleryLocation('b', 'a', [makeGalleryAsset()]));
    EntryFacade::shouldReceive('find')->once()->with('a')->andReturn(makeGalleryLocation('a', 'b', [makeGalleryAsset()]));

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('a', 'b')))->toBe([]);
});

it('keys a location with a numeric id', function (): void {
    $photo = makeGalleryAsset();

    expect(galleryResolver()->resolveGallery(makeGalleryLocation(42, null, [$photo])))->toBe([$photo]);
});

it('drops a gallery item that is not an asset, keeping the rest as a list in stored order', function (): void {
    $first = makeGalleryAsset();
    $second = makeGalleryAsset();

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('loc1', null, [$first, 'stray', null, $second])))
        ->toBe([$first, $second]);
});

it('reads a gallery the entry returns without a Value wrapper', function (): void {
    $photo = makeGalleryAsset();

    expect(galleryResolver()->resolveGallery(makeGalleryLocation('loc1', null, [$photo], wrapInValue: false)))->toBe([$photo]);
});

it('returns a standalone location own wayfinding photo, or none', function (): void {
    $photo = makeGalleryAsset();

    expect(galleryResolver()->resolveWayfinding(makeGalleryLocation('loc1', null, [makeGalleryAsset()], wayfinding: $photo)))->toBe([$photo])
        ->and(galleryResolver()->resolveWayfinding(makeGalleryLocation('loc1', null, [makeGalleryAsset()])))->toBe([]);
});

it('takes each photo from the parent unless the child overrides that one', function (bool $images, bool $gallery, bool $wayfinding, string $expectedGallery, string $expectedWayfinding): void {
    $photos = ['parent gallery' => makeGalleryAsset(), 'own gallery' => makeGalleryAsset(), 'parent wayfinding' => makeGalleryAsset(), 'own wayfinding' => makeGalleryAsset()];
    EntryFacade::shouldReceive('find')->with('p')->andReturn(makeGalleryLocation('p', null, [$photos['parent gallery']], wayfinding: $photos['parent wayfinding']));
    $child = makeGalleryLocation('child', 'p', [$photos['own gallery']], $images, $gallery, wayfinding: $photos['own wayfinding'], wayfindingOverride: $wayfinding);

    expect(galleryResolver()->resolveGallery($child))->toBe([$photos[$expectedGallery]])
        ->and(galleryResolver()->resolveWayfinding($child))->toBe([$photos[$expectedWayfinding]]);
})->with([
    'nothing overridden' => [false, false, false, 'parent gallery', 'parent wayfinding'],
    'the images, and neither photo' => [true, false, false, 'parent gallery', 'parent wayfinding'],
    'the wayfinding photo' => [true, false, true, 'parent gallery', 'own wayfinding'],
    'the gallery' => [true, true, false, 'own gallery', 'parent wayfinding'],
    'both photos' => [true, true, true, 'own gallery', 'own wayfinding'],
    'the wayfinding photo without the images' => [false, false, true, 'parent gallery', 'parent wayfinding'],
]);

it('lets an overriding child with no wayfinding photo remove the parent one', function (): void {
    EntryFacade::shouldReceive('find')->with('p')->andReturn(makeGalleryLocation('p', wayfinding: makeGalleryAsset()));

    expect(galleryResolver()->resolveWayfinding(makeGalleryLocation('child', 'p', imageOverride: true, wayfindingOverride: true)))->toBe([]);
});

it('registers both photos as computeds on clinical_locations, each reading its own field', function (): void {
    $callbacks = Statamic\Facades\Collection::getComputedCallbacks('clinical_locations');
    $location = makeGalleryLocation('loc1', null, [$gallery = makeGalleryAsset()], wayfinding: $wayfinding = makeGalleryAsset());

    expect(mustBe(Closure::class, $callbacks->get('resolved_gallery_image'), 'the gallery computed')($location, null))->toBe([$gallery])
        ->and(mustBe(Closure::class, $callbacks->get('resolved_wayfinding_image'), 'the wayfinding computed')($location, null))->toBe([$wayfinding]);
});
