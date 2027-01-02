<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests;

use Illuminate\Foundation\Application;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Campus\ServiceProvider as CampusServiceProvider;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\Clinical\Tests\Support\HidesPrivateEntries;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Email;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Gps;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Identifier;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\MaskField;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Phone;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TermsSearchIndex;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Url;
use UAMSWeb\Aether\Fieldtypes\ServiceProvider as FieldtypesServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;
use UAMSWeb\Aether\People\ServiceProvider as PeopleServiceProvider;
use UAMSWeb\Aether\Schema\ServiceProvider as SchemaServiceProvider;
use UAMSWeb\Aether\Search\Contracts\EntryVisibility;
use UAMSWeb\Aether\Search\Contracts\ResponseAllowance;
use UAMSWeb\Aether\Search\Contracts\SiteTree;
use UAMSWeb\Aether\Search\External\NoAllowance;
use UAMSWeb\Aether\Search\ServiceProvider as SearchServiceProvider;
use UAMSWeb\Aether\Search\Support\FlatSiteTree;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * The test that is executing, for helpers that need its Artisan runner (`pendingArtisan()`).
     */
    public static ?self $running = null;

    /**
     * Record this test as the one that is executing.
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // None of the page builder, geography, people, SEO and shared add-ons is in the test manifest, so their fieldset namespaces are added here
        Fieldset::addNamespace('aether-geography', __DIR__.'/../vendor/uams-web/aether-geography/resources/fieldsets');
        Fieldset::addNamespace('aether-page-builder', __DIR__.'/../vendor/uams-web/aether-page-builder/resources/fieldsets');
        Fieldset::addNamespace('aether-people', __DIR__.'/../vendor/uams-web/aether-people/resources/fieldsets');
        Fieldset::addNamespace('aether-shared', __DIR__.'/../vendor/uams-web/aether-shared/resources/fieldsets');
        Fieldset::addNamespace('aether-seo', __DIR__.'/../vendor/uams-web/aether-seo/resources/fieldsets');

        // The shared fields the blueprints name (UAMS-Web/aether-clinical#106) use these fieldtypes, which
        // statamic/cms does not ship; aether-fieldtypes registers them on boot only where it is in the add-on
        // manifest, so they are registered here. Its other fieldtypes stay out: several share a handle with a
        // core fieldtype and would replace it in every test.
        foreach ([Email::class, Gps::class, Identifier::class, MaskField::class, Phone::class, TermsSearchIndex::class, TrueFalse::class, Url::class] as $fieldtype) {
            $fieldtype::register();
        }

        // The page builder's button views pipe each link through `safe_button_url`, which its provider registers
        // only where it is in the add-on manifest, so the modifier is registered here
        SafeButtonUrl::register();

        // The people add-on's provider serves its collection blueprints from its own boot step, which runs only
        // where it is in the add-on manifest, so the namespaces the provider tests save entries into are added here
        foreach (PeopleServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES as $collection) {
            Blueprint::addNamespace("collections.{$collection}", __DIR__."/../vendor/uams-web/aether-people/resources/collection-blueprints/{$collection}");
        }

        self::$running = $this;
    }

    /**
     * Forget the finished test, so a helper cannot reach into a later one's state.
     */
    #[\Override]
    protected function tearDown(): void
    {
        self::$running = null;

        parent::tearDown();
    }

    /**
     * Register the add-ons this one requires, as a host application does through package discovery.
     *
     * @param  Application  $app  The application being configured.
     * @return list<class-string> The providers Orchestra Testbench registers.
     */
    #[\Override]
    protected function getPackageProviders($app)
    {
        return [
            ...parent::getPackageProviders($app),
            CampusServiceProvider::class,
            FieldtypesServiceProvider::class,
            PeopleServiceProvider::class,
            SchemaServiceProvider::class,
            SearchServiceProvider::class,
        ];
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }

        // Stand in for the host's shared partials, such as the no-image placeholder the cards include
        // and the people add-on's own views, which its provider adds on boot only where it is in the add-on manifest
        $app['config']->set('view.paths', [
            ...(array) $app['config']->get('view.paths', []),
            __DIR__.'/Fixtures/views',
            __DIR__.'/../vendor/uams-web/aether-people/resources/views',
        ]);

        // The host's default index lists the section provider explicitly, as a host must
        $app['config']->set('statamic.search.indexes.default.searchables', ['collection:*', 'clinical_expertise_section:*']);

        // aether-search is not in the test manifest, so its own view namespace is added here
        $app['view']->addNamespace('aether-search', __DIR__.'/../vendor/uams-web/aether-search/resources/views');

        // Stand in for the host's visibility binding
        $app->bind(EntryVisibility::class, HidesPrivateEntries::class);
        $app->bind(SiteTree::class, FlatSiteTree::class);
        $app->bind(ResponseAllowance::class, NoAllowance::class);

        // Allow the add-on's own tags in a string parsed by `Antlers::parse()`, which Statamic treats as user content
        $app['config']->set('statamic.antlers.allowedContentTags', [
            '@default',
            'location_regular_hours',
            'location_regular_hours:*',
            'location_modified_hours_notice',
            'location_modified_hours_notice:*',
            'clinical_resource_facets',
            'clinical_resource_facets:*',
            'clinical_resource_filter',
            'clinical_resource_filter:*',
        ]);
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * Give each parallel worker a bootstrap cache directory of its own.
     *
     * Every worker rebuilds the package and add-on manifests into the skeleton's single
     * `bootstrap/cache`, and on Windows a worker renaming a file over one another worker holds
     * open fails with "Access is denied", which fails whichever test was booting.
     *
     * @param  Application  $app  The application being resolved.
     */
    #[\Override]
    protected function resolveApplicationCore($app): void
    {
        // Name the testing environment, as Testbench does
        $app->detectEnvironment(static fn (): string => 'testing');

        // Outside a parallel run the skeleton's own directory is fine
        $token = $_SERVER['TEST_TOKEN'] ?? null;
        if (! is_string($token) && ! is_int($token)) {
            return;
        }

        // Point this worker's package manifests at a directory only it writes
        $path = dirname(__DIR__)."/storage/framework/testing/bootstrap-{$token}";
        if (! is_dir($path.'/cache')) {
            mkdir($path.'/cache', 0777, true);
        }

        $app->useBootstrapPath($path);
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // The page builder's registry, which the Find-a-Doc blocks register with at boot
        $app->singleton(BlockRegistry::class);

        // Most tests of areas of expertise are about their section pages, which a site switches on
        $app['config']->set('aether-clinical.expertise_section_pages', true);

        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }
}
