<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Statamic\Assets\Asset;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Entry;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint as BlueprintInstance;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedGalleryService;

/**
 * The photo gallery resolved from a real assets field holding several files, which augments to a
 * query rather than to the assets (UAMS-Web/aether-clinical#471), and the wayfinding photo resolved
 * from one holding a single file (UAMS-Web/aether-clinical#483).
 *
 * @command  vendor/bin/pest tests/Integration/Services/Locations/LocationGalleryFieldTest.php
 */
covers(LocationInheritedGalleryService::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('gallery-field');
    config()->set('filesystems.disks.gallery-field', ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-gallery-field-'.getmypid(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('gallery-field');
    $container->save();

    Collection::make('clinical_locations')->save();
    $blueprint = mustBe(BlueprintInstance::class, Blueprint::make('location'), 'a blueprint');
    $blueprint->setNamespace('collections.clinical_locations');
    $blueprint->setContents(['fields' => [
        ['handle' => 'wayfinding_image', 'field' => ['type' => 'assets', 'container' => 'images', 'max_files' => 1]],
        ['handle' => 'gallery_image', 'field' => ['type' => 'assets', 'container' => 'images', 'max_files' => 4]],
    ]]);
    $blueprint->save();
});

it('resolves every saved photo of a location, in stored order', function (): void {
    $container = mustBe(AssetContainerInstance::class, AssetContainer::findByHandle('images'), 'the asset container');
    foreach (['second.jpg', 'first.jpg', 'road.jpg'] as $name) {
        $asset = mustBe(Asset::class, $container->makeAsset($name), 'an asset');
        $asset->upload(UploadedFile::fake()->image($name, 20, 10));
    }

    $location = mustBe(Entry::class, EntryFacade::make(), 'an entry');
    $location->collection('clinical_locations');
    $location->blueprint('location');
    $location->slug('clinic');
    $location->data(['wayfinding_image' => 'road.jpg', 'gallery_image' => ['second.jpg', 'first.jpg']]);
    $location->save();

    $paths = static fn (array $photos): array => array_map(
        static fn (mixed $asset): mixed => mustBe(Asset::class, $asset, 'an asset')->path(),
        $photos
    );
    $service = app(LocationInheritedGalleryService::class);

    expect($paths($service->resolveGallery($location)))->toBe(['second.jpg', 'first.jpg'])
        ->and($paths($service->resolveWayfinding($location)))->toBe(['road.jpg']);
});
