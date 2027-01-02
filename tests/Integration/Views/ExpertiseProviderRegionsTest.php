<?php

declare(strict_types=1);

use Illuminate\View\FileViewFinder;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\Clinical\Modifiers\ProviderRegions;
use UAMSWeb\Aether\Clinical\Modifiers\RegionSlugs;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * An area page reads a provider's region slugs from whichever shape `regions` reaches it in: the
 * computed value over the linked locations, which store a bare slug or a list, augmented or not
 * (UAMS-Web/aether-clinical#585).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertiseProviderRegionsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');

    mustBe(TaxonomyInstance::class, Taxonomy::make('regions'), 'the taxonomy')->save();
    foreach (['northwest' => 'Northwest Arkansas', 'central' => 'Central Arkansas'] as $slug => $title) {
        $term = mustBe(TermInstance::class, Term::make($slug), 'a term');
        $term->taxonomy('regions');
        $term->dataForLocale('default', ['title' => $title]);
        $term->save();
    }
    config()->set('filesystems.disks.provider-regions', ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-provider-regions-'.getmypid(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('portraits'), 'the asset container');
    $container->disk('provider-regions');
    $container->save();
    foreach (['clinical_locations', 'people'] as $handle) {
        if (Collection::findByHandle($handle) === null) {
            mustBe(CollectionInstance::class, Collection::make($handle), 'the collection')->save();
        }
    }
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', PassThroughStandIn::class);
});

/**
 * Save a provider whose linked locations store the given `regions` values, one location for each.
 */
function providerInLocations(mixed ...$stored): EntryInstance
{
    $locations = [];
    foreach ($stored as $number => $regions) {
        $location = mustBe(EntryInstance::class, Entry::make(), 'an entry');
        $location->collection('clinical_locations');
        $location->id("location-{$number}");
        $location->slug("location-{$number}");
        $location->data(['title' => "Location {$number}"] + ($regions === null ? [] : ['regions' => $regions]));
        $location->save();
        $locations[] = "location-{$number}";
    }

    $person = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $person->collection('people');
    $person->blueprint('person');
    $person->id('provider');
    $person->slug('provider');
    $person->data(['title' => 'Sorting name', 'clinical_locations' => $locations, 'display_name_full_with_clinical_credentials' => ['text' => 'Provider, M.D.']]);
    $person->save();

    return mustBe(EntryInstance::class, Entry::find('provider'), 'the provider');
}

/**
 * The region attribute of each provider card in the related sections of an area.
 *
 * @param  list<mixed>  $providers
 * @return list<string>
 */
function providerRegionsShown(array $providers): array
{
    $html = (string) Antlers::parse('{{ partial:clinical_expertise/related }}', ['title' => 'Heart Care', 'url' => '/expertise/heart', 'clinical_providers' => $providers], true);
    preg_match_all('/data-region="([^"]*)"/', $html, $matches);

    return $matches[1];
}

it('shows the regions computed from locations, whichever shape each stores', function (array $stored, string $shown): void {
    expect(providerRegionsShown([providerInLocations(...$stored)]))->toBe([$shown]);
})->with([
    'one bare slug' => [['central'], 'central'],
    'one list' => [[['central']], 'central'],
    'a bare slug and a list' => [['central', ['northwest']], 'central northwest'],
    'the same region twice' => [['central', ['central']], 'central'],
    'no region' => [[null], ''],
]);

it('renders a provider whose regions reach the page as plain slugs', function (array $regions, string $shown): void {
    $provider = [
        'title' => 'Sorting name',
        'url' => '/people/provider',
        'display_name_full_with_clinical_credentials' => ['text' => 'Provider, M.D.'],
        'clinical_locations' => [],
        'regions' => $regions,
    ];

    expect(providerRegionsShown([$provider]))->toBe([$shown]);
})->with([
    'one' => [['central'], 'central'],
    'several' => [['central', 'northwest'], 'central northwest'],
    'none' => [[], ''],
]);

it('reads the same slugs in the providers section of a section page', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/clinical_expertise/section.antlers.html');
    $start = (int) strpos($source, '<ul class="aoe-section-list aoe-section-providers">');
    $list = substr($source, $start, (int) strpos($source, '</ul>', $start) - $start + 5);

    $html = (string) Antlers::parse($list, ['eligible_providers' => [
        ['title' => 'Sorting name', 'url' => '/people/provider', 'display_name_full_with_clinical_credentials' => ['text' => 'Provider, M.D.'], 'regions' => ['central', 'northwest']],
    ]], true);

    expect($html)->toContain('data-region="central northwest"');
});

it('takes the slug from each kind of region value', function (mixed $value, array $slugs): void {
    expect((new RegionSlugs)->index($value, [], []))->toBe($slugs);
})->with([
    'nothing' => [null, []],
    'a blank' => [' ', []],
    'a prefixed slug' => ['regions::central', ['central']],
    'an array with a slug' => [[['slug' => 'central'], ['slug' => 'northwest']], ['central', 'northwest']],
    'nested lists' => [[['central'], ['northwest'], 'central'], ['central', 'northwest']],
    'an unrelated value' => [7, []],
]);

it('offers the regions of the people who have a card, each once', function (): void {
    $named = providerInLocations('central', ['northwest', 'central']);
    $array = ['display_name_full_with_clinical_credentials' => ['text' => 'Other, M.D.'], 'regions' => ['south']];
    $nameless = ['display_name_full_with_clinical_credentials' => ['text' => ''], 'regions' => ['northeast']];

    expect((new ProviderRegions)->index([$named, $array, $nameless, 'not a person']))->toBe('central northwest south')
        ->and((new ProviderRegions)->index(null))->toBe('');
});
