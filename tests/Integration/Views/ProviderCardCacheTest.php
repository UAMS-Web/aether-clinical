<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Illuminate\View\FileViewFinder;
use Statamic\Assets\Asset as AssetInstance;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteModel;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\Clinical\Modifiers\ClinicalProviderEligible;
use UAMSWeb\Aether\Clinical\Modifiers\ProviderRegions;
use UAMSWeb\Aether\Clinical\Support\ProviderCardMark;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * A provider card's HTML is stored under a key made from what it prints, so a changed source makes
 * a new card and an unchanged one is not rendered again (UAMS-Web/aether-clinical#591).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderCardCacheTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    Cache::flush();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');

    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('portraits'), 'the asset container');
    $container->disk('local');
    $container->save();
    foreach (['clinical_locations', 'clinical_specializations', 'clinical_expertise', 'people'] as $handle) {
        if (Collection::findByHandle($handle) === null) {
            mustBe(CollectionInstance::class, Collection::make($handle), 'the collection')->save();
        }
    }
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', PassThroughStandIn::class);

    saveCardSource('clinical_locations', 'north', ['title' => 'North Clinic']);
    saveCardSource('clinical_specializations', 'cardiology', ['title' => 'Cardiology', 'title_specialization_patient' => 'Cardiologist']);
    saveCardSource('clinical_expertise', 'heart', ['title' => 'Heart Care']);
    saveCardProvider('jane', 'Jane Doe, M.D.');
});

/**
 * Save an entry a card reads.
 *
 * @param  array<string, mixed>  $data
 */
function saveCardSource(string $collection, string $id, array $data, ?string $slug = null): EntryInstance
{
    $entry = Entry::find($id);

    if (! $entry instanceof EntryInstance) {
        $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
        $entry->collection($collection);
        $entry->id($id);
    }

    $entry->slug($slug ?? $id);
    $entry->data($data);
    $entry->save();
    Blink::flush();

    return $entry;
}

function saveCardProvider(string $id, string $name): EntryInstance
{
    return saveCardSource('people', $id, [
        'title' => $name,
        'display_name_full_with_clinical_credentials' => ['text' => $name],
        'clinical_locations' => ['north'],
        'clinical_specializations' => ['cardiology'],
        'expertise' => ['heart'],
    ]);
}

/**
 * The provider cards of a related section, as the next request renders them.
 *
 * @param  list<string>  $ids
 */
function storedCards(array $ids = ['jane'], bool $facet = true): string
{
    Blink::flush();

    return (string) Antlers::parse(
        '{{ include:find_a_doc/provider_cards :providers="providers" '.($facet ? 'fad_facet="true"' : '').' }}',
        ['providers' => array_map(Entry::find(...), $ids)],
        true,
    );
}

/**
 * How many cards are stored.
 */
function storedCardCount(): int
{
    $store = Cache::getStore();
    $property = new ReflectionProperty($store, 'storage');

    return count(array_filter(array_keys((array) $property->getValue($store)), static fn (string $key): bool => preg_match('/provider-card::[0-9a-f]{64}$/', $key) === 1));
}

it('prints the same cards with an empty store, a filled one, and none', function (): void {
    $first = storedCards();
    $second = storedCards();
    config()->set('aether-clinical.provider_card_cache_days', 0);
    Cache::flush();

    expect($first)->toContain('Jane Doe, M.D.')->toContain('North Clinic')
        ->and($second)->toBe($first)
        ->and(storedCards())->toBe($first)
        ->and(storedCardCount())->toBe(0);
});

it('stores one card for each provider and form, and renders a stored one no more', function (): void {
    saveCardProvider('john', 'John Roe, M.D.');
    storedCards(['jane', 'john']);
    storedCards(['jane', 'john']);

    expect(storedCardCount())->toBe(2);

    storedCards(['jane'], false);

    expect(storedCardCount())->toBe(3);
});

it('renders the card again when a source changes', function (Closure $change, string $shown): void {
    $before = storedCards();

    $change();

    expect($before)->not->toContain($shown)
        ->and(storedCards())->toContain($shown);
})->with([
    'the person' => [fn (): EntryInstance => saveCardProvider('jane', 'Jane Q. Doe, M.D.'), 'Jane Q. Doe'],
    'a location' => [fn (): EntryInstance => saveCardSource('clinical_locations', 'north', ['title' => 'South Clinic']), 'South Clinic'],
    'a specialization title' => [fn (): EntryInstance => saveCardSource('clinical_specializations', 'cardiology', ['title' => 'Cardiology', 'title_specialization_patient' => 'Heart Doctor']), 'Heart Doctor'],
    'a specialization slug' => [fn (): EntryInstance => saveCardSource('clinical_specializations', 'cardiology', ['title' => 'Cardiology', 'title_specialization_patient' => 'Cardiologist'], 'heart-medicine'), 'heart-medicine'],
    'an area of expertise slug' => [fn (): EntryInstance => saveCardSource('clinical_expertise', 'heart', ['title' => 'Heart Care'], 'cardiac-care'), 'cardiac-care'],
]);

it('stores a new card once the portrait asset is saved', function (): void {
    // A directory of this run's own, so no parallel worker shares it
    $root = sys_get_temp_dir().'/provider-card-'.uniqid();
    config()->set('filesystems.disks.portraits', ['driver' => 'local', 'root' => $root, 'url' => '/portraits']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::find('portraits'), 'the asset container');
    $container->disk('portraits');
    $container->save();
    Storage::disk('portraits')->put('jane.jpg', UploadedFile::fake()->image('jane.jpg', 60, 80)->getContent());
    $jane = mustBe(EntryInstance::class, Entry::find('jane'), 'the provider');
    $jane->set('portrait', 'jane.jpg');
    $jane->save();
    storedCards();
    storedCards();
    $stored = storedCardCount();

    // A focal point is kept on the asset, and the person is not saved
    $asset = mustBe(AssetInstance::class, Asset::find('portraits::jane.jpg'), 'the portrait');
    $asset->data(['focus' => '20-30-1']);
    $asset->save();
    storedCards();

    expect($stored)->toBe(1)
        ->and(storedCardCount())->toBe(2);

    File::deleteDirectory($root);
});

it('renders the card again once a term is saved, for a value worked out from elsewhere', function (): void {
    $value = 'Jane Doe, M.D.';
    Collection::computed('people', 'display_name_full_with_clinical_credentials', function () use (&$value): array {
        return ['text' => $value];
    });
    // An entry keeps the computed callbacks it first read, so the provider is made again
    mustBe(EntryInstance::class, Entry::find('jane'), 'the provider')->delete();
    saveCardProvider('jane', 'Jane Doe, M.D.');
    storedCards();
    $value = 'Jane Doe, D.O.';

    expect(storedCards())->not->toContain('D.O.');

    mustBe(TaxonomyInstance::class, Taxonomy::make('degrees'), 'the taxonomy')->save();
    $term = mustBe(TermInstance::class, Term::make('do'), 'a term');
    $term->taxonomy('degrees');
    $term->dataForLocale('default', ['title' => 'D.O.']);
    $term->save();
    Blink::flush();

    expect(storedCards())->toContain('Jane Doe, D.O.');
});

it('drops a hidden location from a stored card with no save event', function (string $field, bool $value): void {
    $before = storedCards();
    $north = mustBe(EntryInstance::class, Entry::find('north'), 'the location');
    $field === 'published' ? $north->published($value) : $north->set($field, $value);
    $north->saveQuietly();

    expect($before)->toContain('North Clinic')
        ->and(storedCards())->not->toContain('North Clinic');
})->with([
    'unpublished' => ['published', false],
    'Editors Only' => ['editors_only', true],
]);

it('renders the card again when a person is saved quietly', function (): void {
    storedCards();
    $jane = mustBe(EntryInstance::class, Entry::find('jane'), 'the provider');
    $jane->set('display_name_full_with_clinical_credentials', ['text' => 'Jane Imported, M.D.']);
    $jane->saveQuietly();

    expect(storedCards())->toContain('Jane Imported');
});

it('prints a stored card without reading a worked-out value of the person', function (): void {
    $reads = 0;
    Collection::computed('people', 'display_name_full_with_clinical_credentials', function () use (&$reads): array {
        $reads++;

        return ['text' => 'Jane Doe, M.D.'];
    });
    mustBe(EntryInstance::class, Entry::find('jane'), 'the provider')->delete();
    saveCardProvider('jane', 'Jane Doe, M.D.');
    storedCards();
    (new ProviderRegions)->index([Entry::find('jane')]);
    $filled = $reads;

    storedCards();
    (new ProviderRegions)->index([Entry::find('jane')]);

    expect($filled)->toBeGreaterThan(0)
        ->and($reads)->toBe($filled);
});

it('uses nothing stored before once the shared version is lost', function (): void {
    storedCards();
    Cache::forget('aether-clinical::provider-card::version');
    storedCards();

    expect(storedCardCount())->toBe(2);
});

it('replaces the shared version for what a card reads through, and not for other entries', function (string $collection, bool $replaced): void {
    if (Collection::findByHandle($collection) === null) {
        mustBe(CollectionInstance::class, Collection::make($collection), 'the collection')->save();
    }
    $before = ProviderCardMark::version();

    saveCardSource($collection, "{$collection}-entry", ['title' => 'Changed']);

    expect(ProviderCardMark::version() !== $before)->toBe($replaced);
})->with([
    'a facility' => ['points_of_interest', true],
    'a location' => ['clinical_locations', true],
    'a person' => ['people', false],
    'a news item' => ['news', false],
]);

it('stores another card for another site address', function (): void {
    storedCards();

    $site = mustBe(SiteModel::class, Site::default(), 'the site');

    /** @var string $handle */
    $handle = $site->handle();
    Site::setSiteValue($handle, 'url', 'https://clinical.example.org/');
    storedCards();

    expect(storedCardCount())->toBe(2);
});

it('drops a location that becomes Editors Only from a stored card', function (): void {
    $before = storedCards();
    saveCardSource('clinical_locations', 'north', ['title' => 'North Clinic', 'editors_only' => true]);

    expect($before)->toContain('North Clinic')
        ->and(storedCards())->not->toContain('North Clinic');
});

it('fills the store from the command, which a page then reads', function (array $options, bool $kept): void {
    $jane = mustBe(EntryInstance::class, Entry::find('jane'), 'the provider');
    config()->set('clinical_provider_profile.base', []);
    config()->set('clinical_provider_profile.paths', ['any' => []]);

    $jane->save();
    $version = ProviderCardMark::version();

    mustBe(PendingCommand::class, test()->artisan('clinical:warm-provider-cards', $options), 'the command')->assertSuccessful();
    Blink::flush();
    $filled = storedCardCount();
    storedCards();
    storedCards(['jane'], false);
    // As a location's page lists them
    Blink::flush();
    Antlers::parse('{{ include:find_a_doc/provider_cards :providers="providers" fad_facet="true" hide_locations="true" }}', ['providers' => [Entry::find('jane')]], true)->__toString();

    expect($filled)->toBeGreaterThan(0)
        ->and(storedCardCount())->toBe($filled)
        ->and(ProviderCardMark::version() === $version)->toBe($kept);
})->with([
    'a full run' => [[], false],
    'a resumed run' => [['--keep' => true], true],
]);

it('reads nothing worked out for a location on a page of stored cards, however many they are', function (int $count): void {
    $reads = 0;
    Collection::computed('clinical_locations', 'resolved_city', function () use (&$reads): string {
        $reads++;

        return 'Little Rock';
    });
    // An entry keeps the computed callbacks it first read, so the location is made again
    mustBe(EntryInstance::class, Entry::find('north'), 'the location')->delete();
    Blink::flush();
    saveCardSource('clinical_locations', 'north', ['title' => 'North Clinic']);
    $ids = [];
    for ($number = 1; $number <= $count; $number++) {
        saveCardProvider($ids[] = "provider-{$number}", "Provider {$number}, M.D.");
    }
    storedCards($ids);
    $reads = 0;

    storedCards($ids);

    expect($reads)->toBe(0);
})->with(['one card' => 1, 'six cards' => 6]);

it('lists no card for a person marked Editors Only with no save event', function (): void {
    mustBe(TaxonomyInstance::class, Taxonomy::make('regions'), 'the taxonomy')->save();
    $shown = function (): string {
        Blink::flush();

        return (string) Antlers::parse('{{ partial:clinical_expertise/related }}', ['title' => 'Heart Care', 'url' => '/expertise/heart', 'clinical_providers' => [Entry::find('jane')]], true);
    };
    $before = $shown();
    $jane = mustBe(EntryInstance::class, Entry::find('jane'), 'the provider');
    $jane->set('editors_only', true);
    $jane->saveQuietly();

    expect($before)->toContain('Jane Doe, M.D.')
        ->and($shown())->not->toContain('Jane Doe');
});

it('drops a location from a stored card while its date is ahead, with no save event', function (): void {
    $locations = mustBe(CollectionInstance::class, Collection::find('clinical_locations'), 'the collection');
    $locations->dated(true);
    $locations->futureDateBehavior('private');
    $locations->save();

    $north = saveCardSource('clinical_locations', 'north', ['title' => 'North Clinic']);
    $north->date(now()->subDay());
    $north->saveQuietly();
    Blink::flush();
    $before = storedCards();
    $north->date(now()->addWeek());
    $north->saveQuietly();

    expect($before)->toContain('North Clinic')
        ->and(storedCards())->not->toContain('North Clinic');
});

it('fills the store for each site that has a page listing providers', function (): void {
    config()->set('statamic.system.multisite', true);
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
    $areas = mustBe(CollectionInstance::class, Collection::find('clinical_expertise'), 'the collection');
    $areas->sites(['health']);
    $areas->save();
    Site::setCurrent('default');
    config()->set('clinical_provider_profile.base', []);
    config()->set('clinical_provider_profile.paths', ['any' => []]);

    mustBe(EntryInstance::class, Entry::find('jane'), 'the provider')->save();

    mustBe(PendingCommand::class, test()->artisan('clinical:warm-provider-cards'), 'the command')->assertSuccessful();

    expect(mustBe(SiteModel::class, Site::current(), 'the current site')->handle())->toBe('default');
    Site::setCurrent('health');
    $filled = storedCardCount();
    storedCards();

    expect($filled)->toBeGreaterThan(0)
        ->and(storedCardCount())->toBe($filled);
});

it('lists no card for a provider unpublished with no save event', function (): void {
    // The area's field augmented, as the page hands it over, and the real eligibility check
    app('statamic.modifiers')->put('clinical_provider_eligible', ClinicalProviderEligible::class);
    config()->set('clinical_provider_profile.base', []);
    config()->set('clinical_provider_profile.paths', ['any' => []]);

    mustBe(TaxonomyInstance::class, Taxonomy::make('regions'), 'the taxonomy')->save();
    $jane = mustBe(EntryInstance::class, Entry::find('jane'), 'the provider');
    $jane->save();

    $listed = fn (Field $field): mixed => mustBe(Value::class, mustBe(Field::class, $field->augment(), 'the augmented field')->value(), 'the field value')->value();
    $shown = function () use ($listed): string {
        Blink::flush();

        return (string) Antlers::parse('{{ partial:clinical_expertise/related }}', ['title' => 'Heart Care', 'url' => '/expertise/heart', 'clinical_providers' => $listed(mustBe(Field::class, new Field('clinical_providers', ['type' => 'entries', 'collections' => ['people']])->setValue(['jane']), 'the area field'))], true);
    };
    $before = $shown();
    $jane->published(false);
    $jane->saveQuietly();

    expect($before)->toContain('Jane Doe, M.D.')
        ->and($shown())->not->toContain('Jane Doe');
});
