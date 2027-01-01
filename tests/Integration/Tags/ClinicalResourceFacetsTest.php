<?php

declare(strict_types=1);

use Illuminate\Support\Collection as LaravelCollection;
use Statamic\Entries\Entry as EntryObject;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Tags\ClinicalResourceFacets;

/**
 * The `clinical_resource_facets` tag: the location and area of expertise options
 * for the `clinical_resources` archive (UAMS-Web/uams-statamic#1583).
 *
 * Runs against real persisted entries, because which entries the query keeps
 * (collection, published, blueprint) is the behavior under test.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/ClinicalResourceFacetsTest.php
 */

/**
 * Persist one entry.
 *
 * @param  array<string, mixed>  $data
 */
function facetEntry(string $collection, string $blueprint, string $slug, array $data, bool $published = true): void
{
    /** @var EntryObject $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->blueprint($blueprint);
    $entry->id($collection.'-'.$slug);
    $entry->slug($slug);
    $entry->published($published);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Stand a query with one indexed row in for `Entry::query()`.
 */
function stubFacetRow(mixed $slug, mixed $title): void
{
    $query = Mockery::mock(EntryQueryBuilder::class);
    $query->shouldReceive('where')->andReturnSelf();
    $query->shouldReceive('pluck')->with('data->title', 'id')->andReturn(new LaravelCollection(['one' => $title]));
    $query->shouldReceive('pluck')->with('slug', 'id')->andReturn(new LaravelCollection(['one' => $slug]));

    Entry::shouldReceive('query')->andReturn($query);
}

it('lists every published location as slug and title, in title order ignoring case', function (): void {
    // Slugs and ids run in the reverse of title order, and two titles are lowercase, so only a case-insensitive title sort gives the expected order
    facetEntry('clinical_locations', 'location', 'a-north', ['title' => 'north clinic']);
    facetEntry('clinical_locations', 'basic_page', 'b-main', ['title' => 'Main Campus']);
    facetEntry('clinical_locations', 'location', 'c-benton', ['title' => 'Benton']);
    facetEntry('clinical_locations', 'location', 'd-valley', ['title' => 'apple Valley']);
    facetEntry('clinical_locations', 'location', 'draft', ['title' => 'Draft Clinic'], published: false);
    facetEntry('clinical_expertise', 'clinical_expertise', 'cancer', ['title' => 'Cancer Care']);

    expect(new ClinicalResourceFacets()->locations())->toBe([
        ['slug' => 'd-valley', 'title' => 'apple Valley'],
        ['slug' => 'c-benton', 'title' => 'Benton'],
        ['slug' => 'b-main', 'title' => 'Main Campus'],
        ['slug' => 'a-north', 'title' => 'north clinic'],
    ]);
});

it('lists only the published areas of expertise on the clinical_expertise blueprint', function (): void {
    facetEntry('clinical_expertise', 'clinical_expertise', 'urology', ['title' => 'Urology']);
    facetEntry('clinical_expertise', 'clinical_expertise', 'cancer', ['title' => 'Cancer Care']);
    facetEntry('clinical_expertise', 'basic_page', 'cancer-faq', ['title' => 'Cancer FAQ']);
    facetEntry('clinical_expertise', 'clinical_expertise', 'draft', ['title' => 'Draft Area'], published: false);
    facetEntry('clinical_locations', 'location', 'main', ['title' => 'Main Campus']);

    expect(new ClinicalResourceFacets()->expertise())->toBe([
        ['slug' => 'cancer', 'title' => 'Cancer Care'],
        ['slug' => 'urology', 'title' => 'Urology'],
    ]);
});

it('leaves an "Editors Only" page out of the location options', function (): void {
    facetEntry('clinical_locations', 'basic_page', 'open', ['title' => 'Open Page', 'editors_only' => false]);
    facetEntry('clinical_locations', 'basic_page', 'staff', ['title' => 'Staff Page', 'editors_only' => true]);

    expect(new ClinicalResourceFacets()->locations())->toBe([['slug' => 'open', 'title' => 'Open Page']]);
});

it('renders the options through the Antlers tag pair', function (): void {
    facetEntry('clinical_locations', 'location', 'main', ['title' => 'Main Campus']);
    facetEntry('clinical_expertise', 'clinical_expertise', 'cancer', ['title' => 'Cancer Care']);

    $html = (string) Antlers::parse(
        '{{ clinical_resource_facets:locations }}[{{ slug }}|{{ title }}]{{ /clinical_resource_facets:locations }}'
        .'{{ clinical_resource_facets:expertise }}[{{ slug }}|{{ title }}]{{ /clinical_resource_facets:expertise }}',
        []
    );

    expect($html)->toBe('[main|Main Campus][cancer|Cancer Care]');
});

it('returns no options when the collection has no entries', function (): void {
    expect(new ClinicalResourceFacets()->locations())->toBe([]);
});

it('skips an entry without a usable slug or title', function (?string $slug, mixed $title): void {
    stubFacetRow($slug, $title);

    expect(new ClinicalResourceFacets()->locations())->toBe([]);
})->with([
    'no slug' => [null, 'Main Campus'],
    'empty slug' => ['', 'Main Campus'],
    'no title' => ['main', null],
    'empty title' => ['main', ''],
    'title that is not a string' => ['main', 42],
]);

it('names a provider choice by display name, in the order of the sorting titles', function (): void {
    // Stands in for the computed value the people add-on registers
    CollectionFacade::computed(
        'people',
        'display_name_full_with_clinical_credentials',
        fn (EntryObject $entry): array => ['text' => match ($entry->slug()) {
            'zed' => 'Zed Adams, M.D.',
            'amy' => 'Amy Baker, M.D.',
            default => '',
        }]
    );
    facetEntry('people', 'person', 'zed', ['title' => 'Adams, Zed (Ziggy)']);
    facetEntry('people', 'person', 'amy', ['title' => 'Baker, Amy']);
    // With no display name the choice keeps the title rather than showing nothing
    facetEntry('people', 'person', 'cy', ['title' => 'Cole, Cy']);
    facetEntry('clinical_resources', 'article', 'guide', ['title' => 'Guide', 'clinical_providers' => ['people-amy', 'people-cy', 'people-zed']]);

    $html = (string) Antlers::parse('{{ clinical_resource_facets }}{{ provider_options }}[{{ title }}]{{ /provider_options }}{{ /clinical_resource_facets }}', []);

    expect($html)->toBe('[Zed Adams, M.D.][Amy Baker, M.D.][Cole, Cy]');
});
