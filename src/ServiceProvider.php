<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Search;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Statamic;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceSources;
use UAMSWeb\Aether\CampusWayfinding\Places\SuppliedPlace;
use UAMSWeb\Aether\Clinical\Canonical\SyndicatedSourceResolver;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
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
use UAMSWeb\Aether\Clinical\Http\Controllers\Api\V1\FindADoc\ProviderIndexController;
use UAMSWeb\Aether\Clinical\Http\Controllers\Api\V1\FindADoc\ProviderShowController;
use UAMSWeb\Aether\Clinical\Http\Controllers\EntrySectionController;
use UAMSWeb\Aether\Clinical\Http\Middleware\RedirectRetiredClinicalAddresses;
use UAMSWeb\Aether\Clinical\Http\Middleware\RedirectWordPressListFilters;
use UAMSWeb\Aether\Clinical\Jobs\RefreshProviderEligibilityForDatedLocations;
use UAMSWeb\Aether\Clinical\Lenses\Gates\ClinicalProviderLensGate;
use UAMSWeb\Aether\Clinical\Listeners\SyncParentAreaSectionsOnTreeSave;
use UAMSWeb\Aether\Clinical\Locations\CountyRegionMap;
use UAMSWeb\Aether\Clinical\Mergers\CmsSpecialtyCodeMerger;
use UAMSWeb\Aether\Clinical\Mergers\HealthCareProviderTaxonomyCodeMerger;
use UAMSWeb\Aether\Clinical\Rules\CmsSpecialtyCode;
use UAMSWeb\Aether\Clinical\Rules\HealthCareProviderTaxonomyCode;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionProvider;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSuggestionPresenter;
use UAMSWeb\Aether\Clinical\Search\HidesEditorsOnlySpotlightSuggestions;
use UAMSWeb\Aether\Clinical\Sections\SectionStrategies;
use UAMSWeb\Aether\Clinical\Support\Locations\LocationBardAttributes;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;
use UAMSWeb\Aether\Clinical\Tags\ListUpdates;
use UAMSWeb\Aether\Clinical\Tags\LocationsDistance;
use UAMSWeb\Aether\Clinical\Wayfinding\ClinicalLocationPlaces;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\Schema\Mergers\IdentifierMergerRegistry;
use UAMSWeb\Aether\Search\Contracts\EntryVisibility;
use UAMSWeb\Aether\Search\Contracts\SuggestionPresenter;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;
use UAMSWeb\Aether\Shared\Validation\ValidationRuleRegistry;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 *
 * The listeners need no list here: Statamic registers each class in `src/Listeners`
 * for the event its `handle()` method takes.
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
     * The collections this add-on scopes to the editor's organizations (UAMS-Web/aether-clinical#126).
     *
     * Only `clinical_locations` is here: it links to organizations through its service line and brand
     * organization fields. `clinical_resources` has no field that links an entry to an organization, so
     * registering it would leave every resource outside every group's scope. The reference collections
     * stay unscoped until one is shown to have an owner.
     */
    public const array EDITING_SCOPED_COLLECTIONS = [
        'clinical_locations',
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
        ConditionTreatmentComputedsRegistrar::class,
        ImpliedOntologyCollectionComputedsRegistrar::class,
        LocationOntologyListsComputedsRegistrar::class,
        LocationsAlertWindowComputedsRegistrar::class,
        LocationsInheritedAddressComputedsRegistrar::class,
        LocationsInheritedGalleryComputedsRegistrar::class,
        LocationsInheritedParkingComputedsRegistrar::class,
        ProviderLayerComputedsRegistrar::class,
        SpecialInterestInverseComputedsRegistrar::class,
    ];

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js. One marker
    // removes all four, which tests/mutate-ignore-breadth.baseline.json records.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Merge the add-on's config and bind the Area of Expertise suggestion presenter, unless the host has bound its own.
     */
    public function register(): void
    {
        // AddonServiceProvider inherits Laravel's empty register(), so the call does nothing today;
        // it stays so a parent that starts registering something is not skipped.
        // @pest-mutate-ignore: RemoveMethodCall
        parent::register();

        // One instance carries what it notes while a tree saves to the event that follows
        $this->app->singleton(SyncParentAreaSectionsOnTreeSave::class);

        // Section pages of an area of expertise are a setting, read each time the resolver is built
        $this->app->bind(
            ClinicalExpertiseSectionResolver::class,
            static fn (): ClinicalExpertiseSectionResolver => new ClinicalExpertiseSectionResolver(config('aether-clinical.expertise_section_pages') === true),
        );

        // Merge the add-on's defaults under the keys the code reads
        $this->mergeConfigFrom(__DIR__.'/../config/clinical_provider_profile.php', 'clinical_provider_profile');
        $this->mergeConfigFrom(__DIR__.'/../config/find_a_doc_api.php', 'find_a_doc_api');
        $this->mergeConfigFrom(__DIR__.'/../config/press_ganey.php', 'press_ganey');

        $this->app->bindIf(SuggestionPresenter::class, AreaOfExpertiseSuggestionPresenter::class);

        // Offer the published locations to campus wayfinding, which is an optional add-on
        $this->registerWayfindingPlaces();

        // Memoize the county-to-region map for the whole process: a bulk import saving many locations builds it from the taxonomy once, not per entry
        $this->app->singleton(CountyRegionMap::class);
    }

    /**
     * Register the clinical locations as a source of places for `uams-web/aether-campus-wayfinding` (UAMS-Web/aether-clinical#340).
     *
     * The wayfinding add-on is not required: the registration waits until the container resolves its
     * place sources, so a site without it never reaches this code. The source is called once per request
     * for each site and answers for the current site.
     */
    private function registerWayfindingPlaces(): void
    {
        // The wayfinding add-on's types are named as strings, so this file loads without it
        $sources = PlaceSources::class;
        $place = SuppliedPlace::class;

        $this->callAfterResolving($sources, function (object $registry) use ($place): void {
            // Name the registry's one method, which the wayfinding add-on documents
            $register = [$registry, 'register'];

            if (! \is_callable($register) || ! class_exists($place)) {
                return;
            }

            $register('clinical-locations', fn (): array => $this->app->make(ClinicalLocationPlaces::class)->suppliedAs($place));
        });
    }

    /**
     * Boot the provider, and register the Find-a-Doc API routes ahead of the host's own routes.
     *
     * The page-builder blocks are registered later, from `bootAddon()`, once every provider has booted.
     */
    #[\Override]
    public function boot(): void
    {
        parent::boot();

        // The API routes go in now so they match before a host route does
        $this->registerFindADocApiRoutes();

        // Offer the clinical identifier mergers to the schema add-on, which binds its registry while registering
        $this->registerSchemaIdentifierMergers();

        // Offer the syndicated-resource canonical rule to the SEO add-on
        $this->app->make(CanonicalUrl::class)->register(new SyndicatedSourceResolver);
    }

    /**
     * List a location in the sitemap only when visitors can open it and its toggle is on.
     */
    private function gateLocationsInSitemap(): void
    {
        $this->app->make(SitemapInclusionRules::class)->register(
            'clinical_locations',
            static fn (Entry $entry): bool => SitemapInclusion::statusGate($entry),
        );
    }

    /**
     * Register the CMS Specialty Code and Health Care Provider Taxonomy Code mergers with `aether-schema`.
     *
     * The schema add-on does not require this one, so a node carries these identifiers only when this
     * add-on registers the mergers.
     */
    private function registerSchemaIdentifierMergers(): void
    {
        $registry = $this->app->make(IdentifierMergerRegistry::class);

        $registry->register(CmsSpecialtyCodeMerger::class);
        $registry->register(HealthCareProviderTaxonomyCodeMerger::class);
    }

    /**
     * Re-index provider eligibility for the people linked to practice locations whose date has passed.
     *
     * A scheduled location counts toward eligibility only from its date, and nothing is saved when that
     * date arrives, so this job is what re-indexes it. The cadence is
     * `clinical_provider_profile.location_date_refresh.cron`, read in the display timezone.
     *
     * @param  Schedule  $schedule  The application's scheduler.
     */
    #[\Override]
    protected function schedule(Schedule $schedule): void
    {
        if (config('clinical_provider_profile.location_date_refresh.enabled') !== true) {
            return;
        }

        $schedule->job(new RefreshProviderEligibilityForDatedLocations)
            ->cron(config()->string('clinical_provider_profile.location_date_refresh.cron'))
            ->timezone(Statamic::displayTimezone());
    }

    /**
     * Serve the Find-a-Doc read API under `/api/v1/find-a-doc`, as the host's API routes do.
     *
     * Registered from {@see self::boot()}, which runs while the providers boot, and not from
     * `bootAddon()`, which Statamic runs once the application has booted. A host loads its own
     * `routes/web.php` in between, and Laravel takes the first route that matches, so a greedy
     * front-end route of the host's would otherwise take the index path. The show route has the
     * same place, and the same order among the API's own.
     */
    private function registerFindADocApiRoutes(): void
    {
        $rateLimit = config('find_a_doc_api.rate_limit_per_minute', 60);
        $perMinute = \is_int($rateLimit) ? $rateLimit : 60;

        Route::middleware(['api', \sprintf('throttle:%d,1', $perMinute)])
            ->prefix('api/v1/find-a-doc')
            ->group(function (): void {
                Route::get('providers', ProviderIndexController::class);
                Route::get('providers/{provider}', ProviderShowController::class);
            });
    }

    /**
     * Register the four Find-a-Doc blocks with the page builder.
     *
     * Each takes the display, instructions, icon and group it had in the host's own `page_builder`
     * fieldset, under the `uams_health` group, so the picker offers the same entries in the same order.
     * The providers block's fieldset is the one this add-on moved in from the people add-on.
     *
     * Called from `bootAddon()`, after every provider has booted, so that another add-on's registration
     * of one of these handles is in place first (see {@see self::registerBlocksWith()}).
     */
    private function registerPageBuilderBlocks(): void
    {
        // Read the registry the page builder binds, and fill it
        $this->registerBlocksWith($this->app->make(BlockRegistry::class));
    }

    /**
     * Register the four Find-a-Doc blocks with a block registry.
     *
     * The registry refuses a second registration of a handle under another fieldset, so a handle the
     * registry already holds is left as it is and this add-on still boots.
     *
     * @param  BlockRegistry  $registry  The registry to fill.
     */
    public function registerBlocksWith(BlockRegistry $registry): void
    {
        // Read the handles another add-on has already registered
        $held = $registry->handles(BlockRegistry::BLOCK);

        // Register the blocks in the order the host listed them
        $blocks = [
            'uamsweb_block_fad_expertise' => ['Areas of Expertise', 'Filtered list of areas of expertise', 'favorite-award-prize', 10],
            'uamsweb_block_fad_clinical_resources' => ['Clinical Resources', 'Filtered list of clinical resources', 'movie-video-clip', 20],
            'uamsweb_block_fad_locations' => ['Locations', 'Filtered list of locations', 'home-house', 30],
            'uamsweb_block_fad_providers' => ['Providers', 'Filtered list of providers', 'user-avatar', 40],
        ];

        foreach ($blocks as $handle => [$display, $instructions, $icon, $order]) {
            // Leave a block another add-on holds. The handles are non-numeric strings, which loose
            // and strict in_array() compare alike.
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($handle, $held, true)) {
                continue;
            }

            $registry->registerBlock($handle, "aether-clinical::{$handle}", [
                'display' => $display,
                'instructions' => $instructions,
                'icon' => $icon,
                'group' => 'uams_health',
                'order' => $order,
            ]);
        }
    }

    /**
     * Register the clinical provider lens with the people add-on's lens registry.
     *
     * The people add-on routes every registered lens at its own URL, so `provider/{slug}` on
     * `health` is unchanged. A host's `people_lenses.lenses.provider` entry still wins over this one.
     */
    private function registerProviderLens(): void
    {
        $this->app->make(PeopleLensRegistry::class)->register('provider', [
            'label' => 'Clinical provider profile',
            'template' => 'people/provider/show',
            'gate' => ClinicalProviderLensGate::class,
            'route' => 'provider/{slug}',
            'sites' => ['health'],
        ]);
    }

    /**
     * Register the clinical collections with the people add-on's editing scope.
     *
     * The scope reads every `entries` field that targets `organizations` in a collection's blueprint, so a
     * field added to a location later is in scope with no change here.
     */
    private function registerEditingScope(): void
    {
        $registry = $this->app->make(EditingScopeRegistry::class);

        foreach (self::EDITING_SCOPED_COLLECTIONS as $collection) {
            $registry->register($collection);
        }
    }

    /**
     * Keep the spotlights of providers without a public profile page out of search results and suggestions.
     *
     * The results listing pipes `aether-search.always_scope` into its query, so the add-on's scope
     * is appended to the host's. The suggestions read the host's visibility, which is wrapped.
     */
    private function hideEditorsOnlySpotlightsFromSearch(): void
    {
        $scopes = config('aether-search.always_scope');
        $handle = 'hide_editors_only_spotlight_search_results';

        config(['aether-search.always_scope' => \is_string($scopes) && $scopes !== '' ? "{$scopes}|{$handle}" : $handle]);

        $this->app->extend(EntryVisibility::class, static fn (EntryVisibility $inner): EntryVisibility => new HidesEditorsOnlySpotlightSuggestions($inner, new HiddenSpotlights));
    }

    /**
     * Leave the hidden spotlights out of the sitemap, keeping each resource's own toggle.
     */
    private function hideSpotlightsFromSitemap(): void
    {
        $this->app->make(SitemapInclusionRules::class)->register(
            HiddenSpotlights::COLLECTION,
            static fn (Entry $entry): bool => SitemapInclusion::statusGate($entry) && ! (new HiddenSpotlights)->isHidden($entry),
        );
    }

    /**
     * Register the CMS Specialty Code and Health Care Provider Taxonomy Code rules with the shared rule registry.
     *
     * A message the host's own language file defines for the same key wins over the one here.
     */
    private function registerValidationRules(): void
    {
        $registry = $this->app->make(ValidationRuleRegistry::class);

        $registry->register(
            'cms_specialty_code',
            CmsSpecialtyCode::class,
            'Centers for Medicare & Medicaid Services (CMS) Specialty Code',
            "The value must be a valid Centers for Medicare & Medicaid Services Specialty Code with exactly one uppercase alphanumeric character followed by one digit (e.g., 'A1' or '12').",
        );
        $registry->register(
            'health_care_provider_taxonomy_code',
            HealthCareProviderTaxonomyCode::class,
            null,
            "The value must be a valid code from the Health Care Provider Taxonomy Code Set beginning with three digits, followed by two alphanumeric characters, four digits and 'X' (e.g., '123AB4567X').",
        );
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

        $this->app->make(LocationBardAttributes::class)->register();

        // Publish the front-end scripts with the add-on's other public files
        $this->publishes([
            ListUpdates::SCRIPT_SOURCE => public_path(ListUpdates::SCRIPT_PATH),
            LocationsDistance::SCRIPT_SOURCE => public_path(LocationsDistance::SCRIPT_PATH),
        ], 'aether-clinical');

        // Serve the clinical templates under their own names, after the host's views: a host that
        // still carries a copy of one keeps its copy
        View::addLocation(__DIR__.'/../resources/views');

        // Serve the clinical search cards, after a host's override of them
        $this->addViewsAfterHostOverrides(__DIR__.'/../resources/search-views', 'aether-search');

        // Offer the clinical provider lens to the people add-on
        $this->registerProviderLens();

        // Register the identifier rules the clinical blueprints name
        $this->registerValidationRules();

        // Limit a scoped editor to the locations of their organizations
        $this->registerEditingScope();

        // Hide the spotlights of providers without a public profile page from search
        $this->hideEditorsOnlySpotlightsFromSearch();

        // And leave them out of the sitemap
        $this->hideSpotlightsFromSitemap();

        // Keep the locations a visitor cannot open out of it too
        $this->gateLocationsInSitemap();

        // Offer the Find-a-Doc blocks in the page builder, which reads its registry when a field loads
        $this->registerPageBuilderBlocks();

        // Index the Area of Expertise sections in search
        Search::registerSearchableProvider(AreaOfExpertiseSectionProvider::class);

        // Register the clinical computed values
        foreach (self::COMPUTED_REGISTRARS as $registrar) {
            $this->app->make($registrar)->register();
        }

        // Answer the old WordPress addresses of conditions and treatments, after whatever else answers them.
        // Every Laravel HTTP kernel extends the framework's, which has pushMiddleware()
        $this->app->make(HttpKernel::class)->pushMiddleware(RedirectRetiredClinicalAddresses::class);

        // Give a list address that names its filters as WordPress did the names the list reads
        $this->app->make(HttpKernel::class)->pushMiddleware(RedirectWordPressListFilters::class);

        // Route the section pages ahead of Statamic's catch-all
        Statamic::pushWebRoutes(static fn () => self::registerSectionRoute());
    }

    /**
     * Route `/{entry}/{section}` to the section controller.
     *
     * One wildcard route renders each relationship-derived section of a `clinical_expertise`
     * entry at its own URL, at any nesting depth. `{section}` is held to the sections the
     * strategies know, so only a URL ending in one reaches the controller, which delegates
     * any other entry to the front end. `{entry}` never starts with `api/`, because the
     * Find a Doc read API's `/api/v1/find-a-doc/providers` ends in the section token
     * `providers`.
     */
    private static function registerSectionRoute(): void
    {
        Route::get('{entry}/{section}', EntrySectionController::class)
            ->middleware('statamic.web')
            ->where('entry', '(?!api/).*')
            ->where('section', app(SectionStrategies::class)->routeConstraint());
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
