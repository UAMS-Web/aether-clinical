<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Events\CollectionTreeSaving;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Search;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Statamic;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseCollectionComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseStructureComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalLocationsStructureComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalResourcesProviderSpotlightComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ImpliedOntologyCollectionComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedAddressComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedGalleryComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsInheritedParkingComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Computeds\Registration\SpecialInterestInverseComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Http\Controllers\ClinicalExpertiseSectionController;
use UAMSWeb\Aether\Clinical\Listeners\AddProviderFieldsToPersonBlueprint;
use UAMSWeb\Aether\Clinical\Listeners\DeriveSpotlightTitleAndSlug;
use UAMSWeb\Aether\Clinical\Listeners\MirrorSpotlightFeaturedProviderRelationships;
use UAMSWeb\Aether\Clinical\Listeners\SyncAreaOfExpertiseSectionSearchIndex;
use UAMSWeb\Aether\Clinical\Listeners\ValidateClinicalExpertiseTree;
use UAMSWeb\Aether\Clinical\Listeners\ValidateClinicalLocationsEntry;
use UAMSWeb\Aether\Clinical\Listeners\ValidateClinicalLocationsTree;
use UAMSWeb\Aether\Clinical\Listeners\ValidateSpecialInterestsScope;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionProvider;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSuggestionPresenter;
use UAMSWeb\Aether\Search\Contracts\SuggestionPresenter;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The collections whose blueprints this add-on serves, each from its own
     * directory under `resources/collection-blueprints/`.
     *
     * The add-on's fieldsets need no registration: Statamic serves its
     * `resources/fieldsets/` as `aether-clinical::<handle>`.
     *
     * @var list<string>
     */
    // PCOV attributes no coverage to a constant's initializer, so Pest selects no test for its
    // mutants and reports them uncovered. Removing any entry, applied by hand, fails that
    // collection's case of "serves each collection blueprint under the collection's own namespace".
    // @pest-mutate-ignore: RemoveArrayItem
    public const array COLLECTION_BLUEPRINT_DIRECTORIES = [
        'clinical_conditions',
        'clinical_expertise',
        'clinical_locations',
        'clinical_resources',
        'clinical_services',
        'clinical_specializations',
        'patient_types',
    ];

    /**
     * The classes that register the clinical computed values, each with a `register()` method.
     *
     * @var list<class-string<object>>
     */
    private const array COMPUTED_REGISTRARS = [
        ClinicalExpertiseCollectionComputedsRegistrar::class,
        ClinicalExpertiseStructureComputedsRegistrar::class,
        ClinicalLocationsStructureComputedsRegistrar::class,
        ClinicalResourcesProviderSpotlightComputedsRegistrar::class,
        ImpliedOntologyCollectionComputedsRegistrar::class,
        LocationsInheritedAddressComputedsRegistrar::class,
        LocationsInheritedGalleryComputedsRegistrar::class,
        LocationsInheritedParkingComputedsRegistrar::class,
        SpecialInterestInverseComputedsRegistrar::class,
    ];

    /**
     * The listeners Statamic registers for this add-on.
     *
     * @var array<class-string, list<class-string>>
     */
    protected $listen = [
        EntryBlueprintFound::class => [AddProviderFieldsToPersonBlueprint::class],
        EntrySaving::class => [
            ValidateClinicalLocationsEntry::class,
            ValidateSpecialInterestsScope::class,
            MirrorSpotlightFeaturedProviderRelationships::class,
            DeriveSpotlightTitleAndSlug::class,
        ],
        CollectionTreeSaving::class => [
            ValidateClinicalExpertiseTree::class,
            ValidateClinicalLocationsTree::class,
        ],
        EntrySaved::class => [SyncAreaOfExpertiseSectionSearchIndex::class],
        EntryDeleted::class => [SyncAreaOfExpertiseSectionSearchIndex::class],
    ];

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Bind the Area of Expertise suggestion presenter, unless the host has bound its own.
     */
    public function register(): void
    {
        parent::register();

        $this->app->bindIf(SuggestionPresenter::class, AreaOfExpertiseSuggestionPresenter::class);
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the clinical blueprints as the collections' own, with their handles unchanged
        foreach (self::COLLECTION_BLUEPRINT_DIRECTORIES as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::collectionBlueprintPath($collection));
        }

        // Serve the clinical templates under their own names, after the host's views: a host that
        // still carries a copy of one keeps its copy
        View::addLocation(__DIR__.'/../resources/views');

        // Serve the clinical search cards, after a host's override of them
        $this->addViewsAfterHostOverrides(__DIR__.'/../resources/search-views', 'aether-search');

        // Index the Area of Expertise sections in search
        Search::registerSearchableProvider(AreaOfExpertiseSectionProvider::class);

        // Register the clinical computed values
        foreach (self::COMPUTED_REGISTRARS as $registrar) {
            $this->app->make($registrar)->register();
        }

        // Route the expertise sections ahead of Statamic's catch-all
        Statamic::pushWebRoutes(static fn () => self::registerSectionRoute());
    }

    /**
     * Route `/{entry}/{section}` to the Area of Expertise section controller.
     *
     * One wildcard route renders each relationship-derived section of a `clinical_expertise`
     * entry at its own URL, at any nesting depth. `{section}` is held to the sections the
     * resolver knows, so only a URL ending in one reaches the controller, which delegates
     * any other entry to the front end. `{entry}` never starts with `api/`, because the
     * Find a Doc read API's `/api/v1/find-a-doc/providers` ends in the section token
     * `providers`.
     */
    private static function registerSectionRoute(): void
    {
        Route::get('{entry}/{section}', ClinicalExpertiseSectionController::class)
            ->middleware('statamic.web')
            ->where('entry', '(?!api/).*')
            ->where('section', ClinicalExpertiseSectionResolver::routeConstraint());
    }

    /**
     * Add a path to a view namespace, after a host's overrides of it.
     *
     * Laravel lists a host's own `resources/views/vendor/<namespace>` ahead of a package's
     * views, which is how a host overrides a package view. The add-on's views go between
     * the host's overrides and the rest, so they supply the view and a host's copy still wins.
     * The same helper is in `uams-web/aether-people`.
     *
     * @param  string  $path  The add-on's view directory.
     * @param  string  $namespace  The view namespace to add it to.
     */
    private function addViewsAfterHostOverrides(string $path, string $namespace): void
    {
        // Read the namespace's current paths
        $finder = View::getFinder();
        // Laravel's view factory always holds a FileViewFinder, so the guard is for PHPStan and the
        // other branch cannot be reached from a test.
        // @pest-mutate-ignore: InstanceOfToTrue
        $hints = $finder instanceof FileViewFinder ? $finder->getHints()[$namespace] ?? [] : [];

        // The override directories Laravel looks for under each of the host's view paths, resolved as the
        // finder resolves a hint
        $viewPaths = config('view.paths');
        $overrides = array_map(
            // A view path that is not a string names no directory, so any text in its place matches no hint.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            static fn (mixed $viewPath): string => self::resolveViewPath((\is_string($viewPath) ? $viewPath : '')."/vendor/{$namespace}"),
            \is_array($viewPaths) ? $viewPaths : [],
        );

        // Keep the host's overrides first, then the add-on's views, then the rest
        $first = [];
        $rest = [];
        foreach ($hints as $hint) {
            // Resolve the hint too, for a Laravel release that stores hints as given
            $resolved = \is_string($hint) ? self::resolveViewPath($hint) : $hint;

            // Hints and overrides are both directory paths, which compare the same loosely or strictly.
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($resolved, $overrides, true)) {
                $first[] = $hint;
            } else {
                $rest[] = $hint;
            }
        }

        View::replaceNamespace($namespace, [...$first, $path, ...$rest]);
    }

    /**
     * Resolve a view directory the way Laravel's view finder resolves a namespace hint.
     *
     * @param  string  $path  The directory as configured.
     * @return string The directory with its symlinks resolved, or as given when it does not exist.
     */
    private static function resolveViewPath(string $path): string
    {
        return realpath($path) ?: $path;
    }

    /**
     * The directory holding a collection's blueprints in this add-on.
     *
     * A collection's blueprints are read from here in place of the host's
     * `resources/blueprints/collections/<collection>/`, which Statamic then no
     * longer reads. Saving one in the Control Panel writes an override to the
     * host's `resources/blueprints/vendor/collections/<collection>/`, which wins.
     *
     * Listing them needs the `statamic/cms` patch `statamic-blueprint-namespace-slash`
     * from `uams-web/patches-statamic-cms`: unpatched, a collection listing its
     * blueprints from an added namespace fails with "Undefined array key 0".
     *
     * @param  string  $collection  The collection handle.
     */
    public static function collectionBlueprintPath(string $collection): string
    {
        return \dirname(__DIR__)."/resources/collection-blueprints/{$collection}";
    }
}
