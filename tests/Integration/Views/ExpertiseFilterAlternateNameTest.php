<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The Area of Expertise options in the provider filters name the area's first alternate name in
 * parentheses, so a reader who knows the clinical term finds the area (UAMS-Web/uams-statamic#72).
 *
 * Both filters are rendered: the provider directory's own and the page builder block's.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertiseFilterAlternateNameTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);

    // The collections and taxonomies the filters read
    foreach (['clinical_expertise', 'clinical_locations', 'clinical_specializations', 'people'] as $handle) {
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
    config()->set('filesystems.disks.expertise-filter-images', ['driver' => 'local', 'root' => expertiseFilterDirectory(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('expertise-filter-images');
    $container->save();
});

afterEach(function (): void {
    app('files')->deleteDirectory(expertiseFilterDirectory());
});

/**
 * This worker's directory for the image container's disk.
 */
function expertiseFilterDirectory(): string
{
    static $directory = null;

    return $directory ??= sys_get_temp_dir().'/aether-clinical-expertise-filter-'.uniqid();
}

dataset('expertise filters', [
    'provider directory' => ['{{ partial:people/provider/directory_filters }}'],
    'page builder block' => ['{{ partial:page_builder/components/block_fad_filter fad_filter_collection="people" }}'],
]);

/**
 * Save a published area of expertise.
 *
 * @param  list<string>|null  $names  The alternate names in order, or null to leave the field out.
 */
function expertiseWithAlternateNames(string $slug, string $title, ?array $names): void
{
    $data = ['title' => $title];

    if ($names !== null) {
        $data['alternate_name'] = array_map(
            fn (string $name): array => ['type' => 'new_set', 'enabled' => true, 'text' => $name],
            $names,
        );
    }

    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('clinical_expertise');
    $entry->id('expertise-'.$slug);
    $entry->slug($slug);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Render a filter and read its Area of Expertise options.
 *
 * @param  array<string, mixed>  $context  What the hosting page puts in scope.
 * @return array<string, string> Each option's HTML label, keyed by its slug, in order.
 */
function expertiseOptionLabels(string $template, array $context = []): array
{
    $html = (string) Antlers::parse($template, $context, true);

    // The expertise select is the one bound to the expertise facet
    preg_match('/(?:data-fad-facet="expertise"|id="provider_directory_expertise").*?<\/select>/s', $html, $select);
    preg_match_all('/<option value="([^"]+)"(?: selected)?>(.*?)<\/option>/s', $select[0] ?? '', $matches);

    return array_combine($matches[1], $matches[2]);
}

it('names the first alternate name after the title, and only the first', function (string $template): void {
    expertiseWithAlternateNames('digestive-health', 'Digestive Health', ['Gastroenterology', 'GI']);

    expect(expertiseOptionLabels($template))->toBe(['digestive-health' => 'Digestive Health (Gastroenterology)']);
})->with('expertise filters');

it('shows the title alone when an area has no alternate name', function (string $template, ?array $names): void {
    /** @var list<string>|null $names */
    expertiseWithAlternateNames('digestive-health', 'Digestive Health', $names);

    expect(expertiseOptionLabels($template))->toBe(['digestive-health' => 'Digestive Health']);
})->with('expertise filters')->with([
    'field left out' => [null],
    'no rows' => [[]],
    'one empty row' => [['']],
]);

it('skips an empty row before the first filled one', function (string $template): void {
    expertiseWithAlternateNames('digestive-health', 'Digestive Health', ['', 'Gastroenterology']);

    expect(expertiseOptionLabels($template))->toBe(['digestive-health' => 'Digestive Health (Gastroenterology)']);
})->with('expertise filters');

it('does not carry a name over from the area before it or from the hosting page', function (string $template): void {
    expertiseWithAlternateNames('digestive-health', 'Digestive Health', ['Gastroenterology']);
    expertiseWithAlternateNames('heart-health', 'Heart Health', null);

    $labels = expertiseOptionLabels($template, ['alternate_name' => [['type' => 'new_set', 'text' => 'Bones']]]);

    expect($labels)->toBe([
        'digestive-health' => 'Digestive Health (Gastroenterology)',
        'heart-health' => 'Heart Health',
    ]);
})->with('expertise filters');

it('escapes the alternate name and drops its tags', function (string $template): void {
    expertiseWithAlternateNames('ear-care', 'Ear Care', ['<b>Ear</b>, Nose & Throat']);

    expect(expertiseOptionLabels($template))->toBe(['ear-care' => 'Ear Care (Ear, Nose &amp; Throat)']);
})->with('expertise filters');
