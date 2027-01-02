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
use Statamic\Sites\Site as SiteModel;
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

it('renders the card again when a worked-out value changes with nothing saved on the person', function (string $handle, string $shown): void {
    $value = 'Before';
    Collection::computed('people', $handle, function () use (&$value): array {
        return ['text' => $value];
    });
    // An entry keeps the computed callbacks it first read, so the provider is made again
    mustBe(EntryInstance::class, Entry::find('jane'), 'the provider')->delete();
    saveCardProvider('jane', 'Jane Doe, M.D.');
    $before = storedCards();

    $value = $shown;

    expect($before)->not->toContain($shown)
        ->and(storedCards())->toContain($shown);
})->with([
    'the credentials' => ['display_name_full_with_clinical_credentials', 'Jane Doe, D.O.'],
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

it('fills the store from the command, which a page then reads', function (): void {
    $jane = mustBe(EntryInstance::class, Entry::find('jane'), 'the provider');
    config()->set('clinical_provider_profile.base', []);
    config()->set('clinical_provider_profile.paths', ['any' => []]);

    $jane->save();

    mustBe(PendingCommand::class, test()->artisan('clinical:warm-provider-cards'), 'the command')->assertSuccessful();
    $filled = storedCardCount();
    storedCards();
    storedCards(['jane'], false);

    expect($filled)->toBeGreaterThan(0)
        ->and(storedCardCount())->toBe($filled);
});

it('reads a shared location once for a page of stored cards, however many they are', function (int $count): void {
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

    expect($reads)->toBe(1);
})->with(['one card' => 1, 'six cards' => 6]);
