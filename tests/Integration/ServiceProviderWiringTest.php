<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Events\CollectionTreeSaving;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection;
use Statamic\Stache\Repositories\CollectionRepository;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseCollectionComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseStructureComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalLocationsStructureComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalResourcesProviderSpotlightComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ConditionTreatmentComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ImpliedOntologyCollectionComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationOntologyListsComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsAlertWindowComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedAddressComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedGalleryComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedParkingComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ProviderLayerComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\SpecialInterestInverseComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Listeners\AddProviderFieldsToPersonBlueprint;
use UAMSWeb\Aether\Clinical\Listeners\DeriveSpotlightTitleAndSlug;
use UAMSWeb\Aether\Clinical\Listeners\MirrorSpotlightFeaturedProviderRelationships;
use UAMSWeb\Aether\Clinical\Listeners\SyncAreaOfExpertiseSectionSearchIndex;
use UAMSWeb\Aether\Clinical\Listeners\ValidateClinicalExpertiseTree;
use UAMSWeb\Aether\Clinical\Listeners\ValidateClinicalLocationsEntry;
use UAMSWeb\Aether\Clinical\Listeners\ValidateClinicalLocationsTree;
use UAMSWeb\Aether\Clinical\Listeners\ValidateSpecialInterestsScope;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

covers(ServiceProvider::class);

/**
 * What the provider wires up while the application boots: the computed values each registrar
 * adds, the Find-a-Doc API routes and their rate limit, the page-builder blocks, the listeners,
 * and where the add-on's search views sit among a namespace's hints (UAMS-Web/aether-clinical#95).
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderWiringTest.php
 */

/**
 * Read the computed callbacks the collection repository holds, keyed by `<collection>.<handle>`.
 *
 * @return array<string, mixed> The callbacks by scoped key.
 */
function wiringComputedCallbacks(): array
{
    $repository = mustBe(CollectionRepository::class, Collection::getFacadeRoot(), 'the collection repository');
    $held = new ReflectionProperty($repository, 'computedFieldCallbacks')->getValue($repository);

    return $held === null ? [] : mustBeStringKeyed($held, 'the computed callbacks');
}

/**
 * Replace the computed callbacks the collection repository holds.
 *
 * @param  array<string, mixed>  $callbacks  The callbacks by scoped key.
 */
function wiringSetComputedCallbacks(array $callbacks): void
{
    $repository = mustBe(CollectionRepository::class, Collection::getFacadeRoot(), 'the collection repository');
    new ReflectionProperty($repository, 'computedFieldCallbacks')->setValue($repository, $callbacks);
}

/**
 * The Find-a-Doc index route the provider registered.
 */
function wiringFindADocIndexRoute(): RoutingRoute
{
    return Route::getRoutes()->match(Request::create('/api/v1/find-a-doc/providers'));
}

/**
 * Register the Find-a-Doc API routes again, as the provider does on boot, with the config as it now stands.
 */
function wiringRegisterFindADocRoutes(): void
{
    new ReflectionMethod(ServiceProvider::class, 'registerFindADocApiRoutes')->invoke(new ServiceProvider(app()));
}

it('registers every computed each clinical registrar adds while the application boots', function (string $registrar): void {
    // Read what booting registered, then what this registrar registers on its own
    $booted = wiringComputedCallbacks();
    wiringSetComputedCallbacks([]);
    if (! class_exists($registrar)) {
        throw new LogicException("No class {$registrar}.");
    }
    $instance = mustBe($registrar, app($registrar), $registrar);
    if (! method_exists($instance, 'register')) {
        throw new LogicException("{$registrar} has no register() method.");
    }
    $instance->register();
    $own = array_keys(wiringComputedCallbacks());
    wiringSetComputedCallbacks($booted);

    expect($own)->not->toBeEmpty()
        ->and(array_diff($own, array_keys($booted)))->toBe([]);
})->with([
    ClinicalExpertiseCollectionComputedsRegistrar::class,
    ClinicalExpertiseStructureComputedsRegistrar::class,
    ClinicalLocationsStructureComputedsRegistrar::class,
    ClinicalResourcesProviderSpotlightComputedsRegistrar::class,
    ConditionTreatmentComputedsRegistrar::class,
    ImpliedOntologyCollectionComputedsRegistrar::class,
    LocationOntologyListsComputedsRegistrar::class,
    LocationsAlertWindowComputedsRegistrar::class,
    LocationsInheritedAddressComputedsRegistrar::class,
    LocationsInheritedGalleryComputedsRegistrar::class,
    LocationsInheritedParkingComputedsRegistrar::class,
    ProviderLayerComputedsRegistrar::class,
    SpecialInterestInverseComputedsRegistrar::class,
]);

it('merges the Find-a-Doc API config under its own key', function (): void {
    // Only the add-on's config file sets the payload version
    expect(config('find_a_doc_api.version'))->toBe('v1')
        ->and(config('find_a_doc_api.rate_limit_per_minute'))->toBe(60);
});

it('throttles the Find-a-Doc API at the configured rate', function (): void {
    config()->set('find_a_doc_api.rate_limit_per_minute', 30);

    wiringRegisterFindADocRoutes();

    expect(wiringFindADocIndexRoute()->middleware())->toBe(['api', 'throttle:30,1']);
});

it('throttles the Find-a-Doc API at 60 a minute when the rate is not configured', function (): void {
    config()->set('find_a_doc_api', ['version' => 'v1']);

    wiringRegisterFindADocRoutes();

    expect(wiringFindADocIndexRoute()->middleware())->toBe(['api', 'throttle:60,1']);
});

it('throttles the Find-a-Doc API at 60 a minute when the rate is not a whole number', function (): void {
    config()->set('find_a_doc_api.rate_limit_per_minute', '30');

    wiringRegisterFindADocRoutes();

    expect(wiringFindADocIndexRoute()->middleware())->toBe(['api', 'throttle:60,1']);
});

it('registers the four Find-a-Doc blocks with the page builder while the application boots', function (): void {
    // The people add-on registers its own block too, so only the four are checked
    expect(app(BlockRegistry::class)->handles(BlockRegistry::BLOCK))->toContain(
        'uamsweb_block_fad_expertise',
        'uamsweb_block_fad_clinical_resources',
        'uamsweb_block_fad_locations',
        'uamsweb_block_fad_providers',
    );
});

it('registers each block with the display, instructions, icon, group and order the host gave it', function (): void {
    $registry = new BlockRegistry;
    new ServiceProvider(app())->registerBlocksWith($registry);

    $entries = new ReflectionProperty($registry, 'entries')->getValue($registry);

    expect(is_array($entries) ? $entries[BlockRegistry::BLOCK] ?? null : null)->toBe([
        'uamsweb_block_fad_expertise' => ['fieldset' => 'aether-clinical::uamsweb_block_fad_expertise', 'display' => 'Areas of Expertise', 'instructions' => 'Filtered list of areas of expertise', 'icon' => 'favorite-award-prize', 'group' => 'uams_health', 'order' => 10],
        'uamsweb_block_fad_clinical_resources' => ['fieldset' => 'aether-clinical::uamsweb_block_fad_clinical_resources', 'display' => 'Clinical Resources', 'instructions' => 'Filtered list of clinical resources', 'icon' => 'movie-video-clip', 'group' => 'uams_health', 'order' => 20],
        'uamsweb_block_fad_locations' => ['fieldset' => 'aether-clinical::uamsweb_block_fad_locations', 'display' => 'Locations', 'instructions' => 'Filtered list of locations', 'icon' => 'home-house', 'group' => 'uams_health', 'order' => 30],
        'uamsweb_block_fad_providers' => ['fieldset' => 'aether-clinical::uamsweb_block_fad_providers', 'display' => 'Providers', 'instructions' => 'Filtered list of providers', 'icon' => 'user-avatar', 'group' => 'uams_health', 'order' => 40],
    ]);
});

it('registers the blocks after one another add-on holds ahead of them', function (): void {
    // Another add-on registers the first block, so the loop passes over it before the other three
    $registry = new BlockRegistry;
    $registry->registerBlock('uamsweb_block_fad_expertise', 'aether-people::uamsweb_block_fad_expertise', ['group' => 'uams_health']);

    new ServiceProvider(app())->registerBlocksWith($registry);

    expect($registry->handles(BlockRegistry::BLOCK))->toBe([
        'uamsweb_block_fad_expertise',
        'uamsweb_block_fad_clinical_resources',
        'uamsweb_block_fad_locations',
        'uamsweb_block_fad_providers',
    ]);
});

it('registers each clinical listener for its event', function (string $event, string $listener): void {
    // Statamic discovers the listeners in src/Listeners from the event each handle() takes
    expect(Event::getRawListeners()[$event] ?? [])->toContain($listener);
})->with([
    [EntryBlueprintFound::class, AddProviderFieldsToPersonBlueprint::class],
    [EntrySaving::class, ValidateClinicalLocationsEntry::class],
    [EntrySaving::class, ValidateSpecialInterestsScope::class],
    [EntrySaving::class, MirrorSpotlightFeaturedProviderRelationships::class],
    [EntrySaving::class, DeriveSpotlightTitleAndSlug::class],
    [CollectionTreeSaving::class, ValidateClinicalExpertiseTree::class],
    [CollectionTreeSaving::class, ValidateClinicalLocationsTree::class],
    [EntrySaved::class, SyncAreaOfExpertiseSectionSearchIndex::class],
    [EntryDeleted::class, SyncAreaOfExpertiseSectionSearchIndex::class],
]);

it("puts the add-on's views after a host's override of the namespace and ahead of its other paths", function (): void {
    // A host view path with an override directory for the namespace, and another path the namespace already has
    $root = sys_get_temp_dir().'/'.uniqid('clinical-views-', true);
    mkdir($root.'/host/vendor/probe-views', 0777, true);
    mkdir($root.'/addon', 0777, true);
    mkdir($root.'/other', 0777, true);

    try {
        config()->set('view.paths', [$root.'/host']);

        // Store the hints unresolved, as a Laravel release that keeps hints as given does
        $finder = View::getFinder();
        if (! $finder instanceof FileViewFinder) {
            throw new LogicException('The view factory holds no FileViewFinder.');
        }
        $hints = new ReflectionProperty($finder, 'hints');
        $hints->setValue($finder, [...(array) $hints->getValue($finder), 'probe-views' => [$root.'/other', $root.'/host/vendor/../vendor/probe-views']]);

        new ReflectionMethod(ServiceProvider::class, 'addViewsAfterHostOverrides')->invoke(new ServiceProvider(app()), $root.'/addon', 'probe-views');

        expect($finder->getHints()['probe-views'] ?? null)->toBe([
            realpath($root.'/host/vendor/probe-views'),
            realpath($root.'/addon'),
            realpath($root.'/other'),
        ]);
    } finally {
        foreach (['/host/vendor/probe-views', '/host/vendor', '/host', '/addon', '/other', ''] as $directory) {
            @rmdir($root.$directory);
        }
    }
});
