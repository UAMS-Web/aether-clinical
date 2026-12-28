<?php

declare(strict_types=1);

use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Event;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The filter lists print their options from the Stache indexes: the same options in the same
 * order as a `collection:` tag printed, without loading an entry (UAMS-Web/aether-clinical#387).
 *
 * @command  vendor/bin/pest tests/Integration/Views/FilterOptionsFromIndexTest.php
 */

/** The placeholder label of each list, keyed by the collection it lists. */
const FILTER_OPTION_LISTS = [
    'clinical_expertise' => 'Any Area of Expertise',
    'clinical_conditions' => 'Any Condition',
    'clinical_services' => 'Any Treatment or Procedure',
    'patient_types' => 'Any Patient Type',
    'clinical_locations' => 'Any Location',
];

beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);

    foreach ([...array_keys(FILTER_OPTION_LISTS), 'clinical_specializations', 'people'] as $handle) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->save();
    }

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }

    // The container the area blueprint's image fields name
    config()->set('filesystems.disks.filter-option-images', ['driver' => 'local', 'root' => filterOptionDirectory(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('filter-option-images');
    $container->save();
});

afterEach(function (): void {
    app('files')->deleteDirectory(filterOptionDirectory());
});

/**
 * This worker's directory for the image container's disk.
 */
function filterOptionDirectory(): string
{
    static $directory = null;

    return $directory ??= sys_get_temp_dir().'/aether-clinical-filter-options-'.uniqid();
}

/**
 * Save one entry.
 *
 * @param  array<string, mixed>  $data
 */
function filterOptionEntry(string $collection, string $slug, array $data, bool $published = true, ?string $site = null): void
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->id($collection.'-'.$slug.($site === null ? '' : '-'.$site));
    $entry->slug($slug);
    $entry->published($published);
    if ($site !== null) {
        $entry->locale($site);
    }
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Each option's HTML label, keyed by its value, of the list with the given placeholder.
 *
 * @return array<string, string>
 */
function filterOptions(string $html, string $placeholder): array
{
    preg_match('/<option value="">'.preg_quote($placeholder, '/').'<\/option>(.*?)<\/select>/s', $html, $select);
    preg_match_all('/<option value="([^"]+)">(.*?)<\/option>/s', $select[1] ?? '', $matches);

    return array_combine($matches[1], $matches[2]);
}

/**
 * The provider directory's filters, rendered.
 */
function directoryFilters(): string
{
    return (string) Antlers::parse('{{ partial:people/provider/directory_filters }}', [], true);
}

it('lists published entries in title order in each list of the provider directory', function (string $collection): void {
    // Slugs run in the reverse of title order, and one title is lowercase
    filterOptionEntry($collection, 'c-first', ['title' => 'apple']);
    filterOptionEntry($collection, 'b-second', ['title' => 'Benton']);
    filterOptionEntry($collection, 'a-third', ['title' => 'Cedar & <Pine>']);
    filterOptionEntry($collection, 'draft', ['title' => 'Draft'], published: false);
    filterOptionEntry($collection, 'moved', ['title' => 'Moved', 'redirect' => '/elsewhere']);

    expect(filterOptions(directoryFilters(), FILTER_OPTION_LISTS[$collection]))->toBe([
        'c-first' => 'apple',
        'b-second' => 'Benton',
        'a-third' => 'Cedar &amp; &lt;Pine&gt;',
    ]);
})->with(array_keys(FILTER_OPTION_LISTS));

it('leaves "Editors Only" entries out of the areas and locations only', function (string $collection, bool $hidden): void {
    filterOptionEntry($collection, 'open', ['title' => 'Open', 'editors_only' => false]);
    filterOptionEntry($collection, 'staff', ['title' => 'Staff', 'editors_only' => true]);

    expect(array_keys(filterOptions(directoryFilters(), FILTER_OPTION_LISTS[$collection])))
        ->toBe($hidden ? ['open'] : ['open', 'staff']);
})->with([
    ['clinical_expertise', true],
    ['clinical_locations', true],
    ['clinical_conditions', false],
    ['clinical_services', false],
    ['patient_types', false],
]);

it('leaves a disabled alternate name out of the area option', function (): void {
    filterOptionEntry('clinical_expertise', 'digestive', ['title' => 'Digestive Health', 'alternate_name' => [
        ['type' => 'new_set', 'enabled' => false, 'text' => 'Old Name'],
        ['type' => 'new_set', 'enabled' => true, 'text' => 'Gastroenterology'],
    ]]);

    expect(filterOptions(directoryFilters(), 'Any Area of Expertise'))
        ->toBe(['digestive' => 'Digestive Health (Gastroenterology)']);
});

it('reads the current site, and patient types from the default site', function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
    foreach (['clinical_conditions', 'patient_types'] as $handle) {
        /** @var Collection $collection */
        $collection = CollectionFacade::findByHandle($handle);
        $collection->sites(['default', 'health']);
        $collection->save();
        filterOptionEntry($handle, 'on-default', ['title' => 'On Default'], site: 'default');
        filterOptionEntry($handle, 'on-health', ['title' => 'On Health'], site: 'health');
    }
    Site::setCurrent('health');

    $html = directoryFilters();

    expect(array_keys(filterOptions($html, 'Any Condition')))->toBe(['on-health'])
        ->and(array_keys(filterOptions($html, 'Any Patient Type')))->toBe(['on-default']);
});

it('prints the options of every filter form without loading an entry', function (string $template): void {
    foreach (array_keys(FILTER_OPTION_LISTS) as $collection) {
        filterOptionEntry($collection, 'one', ['title' => 'One']);
    }

    // The first render builds the indexes, which does read entries
    Antlers::parse($template, [], true)->__toString();

    $loaded = 0;
    Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$loaded): void {
        foreach (array_keys(FILTER_OPTION_LISTS) as $collection) {
            if (str_starts_with($event->key, 'stache::items::entries::'.$collection.'::')) {
                $loaded++;
            }
        }
    });

    $html = (string) Antlers::parse($template, [], true);

    expect($html)->toContain('<option value="one">One</option>')
        ->and($loaded)->toBe(0);

    // Control: the listener does see an entry being loaded
    /** @var EntryQueryBuilder $control */
    $control = EntryFacade::query();
    $control->where('collection', 'patient_types');
    $control->get();

    expect($loaded)->toBeGreaterThan(0);
})->with([
    'provider directory' => ['{{ partial:people/provider/directory_filters }}'],
    'page builder block' => ['{{ partial:page_builder/components/block_fad_filter fad_filter_collection="people" }}'],
    'section filter' => ['{{ partial:clinical_expertise/section_filter show_patient_types="true" }}'],
]);
