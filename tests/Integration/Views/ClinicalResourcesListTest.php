<?php

declare(strict_types=1);

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Support\Facades\Event;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\Clinical\Scopes\ClinicalResourcesArchiveFilter;
use UAMSWeb\Aether\Clinical\Support\People\ClinicalResourceProviderFilter;
use UAMSWeb\Aether\Clinical\Support\Resources\ResourceList;
use UAMSWeb\Aether\Clinical\Support\Resources\ResourceListFilter;
use UAMSWeb\Aether\Clinical\Tags\ClinicalResourceFacets;

/**
 * The clinical resources list: its filters, their options, and the rows it prints
 * (UAMS-Web/aether-clinical#459).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalResourcesListTest.php
 */
covers(ClinicalResourceFacets::class, ResourceList::class, ResourceListFilter::class, ClinicalResourcesArchiveFilter::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical-resources-list');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');

    foreach (['clinical_resources', 'clinical_locations', 'clinical_expertise', 'clinical_conditions', 'clinical_services', 'people'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }

    resourceListEntry('clinical_locations', 'downtown', ['title' => 'Downtown']);
    resourceListEntry('clinical_locations', 'ozark', ['title' => 'Ozark <Clinic>']);
    resourceListEntry('clinical_locations', 'unused', ['title' => 'Unused']);
    resourceListEntry('clinical_expertise', 'cardiology', ['title' => 'Cardiology']);
    resourceListEntry('clinical_conditions', 'asthma', ['title' => 'Asthma']);
    resourceListEntry('clinical_services', 'knee', ['title' => 'Knee Replacement']);

    resourceListEntry('clinical_resources', 'heart-video', [
        'title' => 'Heart Video',
        'intro' => '<p>A <strong>short</strong> talk &amp; tour.</p>',
        'clinical_locations' => ['downtown', 'ozark'],
        'clinical_expertise' => ['cardiology'],
    ], 'video');
    resourceListEntry('clinical_resources', 'lung-article', [
        'title' => 'Lung Article',
        'intro' => str_repeat('abcdefg ', 30),
        'clinical_conditions' => ['asthma'],
        'clinical_services' => ['knee'],
        'clinical_locations' => ['downtown'],
    ], 'article');
    resourceListEntry('clinical_resources', 'draft', ['title' => 'Draft', 'clinical_locations' => ['unused']], 'audio', false);
    // Relates the video from the person's side only
    resourceListEntry('people', 'ann', ['title' => 'Ann Able', 'clinical_resources' => ['heart-video']]);
});

/**
 * Save one entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function resourceListEntry(string $collection, string $slug, array $data, ?string $blueprint = null, bool $published = true, ?string $site = null): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($slug);
    $entry->slug($slug);
    if ($blueprint !== null) {
        $entry->blueprint($blueprint);
    }
    if ($site !== null) {
        $entry->locale($site);
    }
    $entry->published($published);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * The filter column's values for a query string.
 *
 * @param  array<string, mixed>  $get
 * @return array{type_options: list<array<string, mixed>>, provider_options: list<array<string, mixed>>, location_options: list<array<string, mixed>>, area_options: list<array<string, mixed>>, condition_options: list<array<string, mixed>>, treatment_options: list<array<string, mixed>>, selections: list<array<string, mixed>>, filtering: bool}
 */
function resourceListFacets(array $get): array
{
    $tag = new ClinicalResourceFacets;
    $tag->setProperties(['parser' => null, 'content' => '', 'context' => ['get' => $get], 'params' => ['url' => '/resources'], 'tag' => 'clinical_resource_facets', 'tag_method' => 'index']);

    /** @var array{type_options: list<array<string, mixed>>, provider_options: list<array<string, mixed>>, location_options: list<array<string, mixed>>, area_options: list<array<string, mixed>>, condition_options: list<array<string, mixed>>, treatment_options: list<array<string, mixed>>, selections: list<array<string, mixed>>, filtering: bool} $facets */
    $facets = $tag->index();

    return $facets;
}

/**
 * The list page for a query string.
 *
 * @param  array<string, mixed>  $get
 */
function resourceListHtml(array $get): string
{
    return (string) Antlers::parse('{{ partial:clinical_resources/listing }}', ['get' => $get, 'url' => '/resources'], true);
}

it('lists only the values a listed resource has, with a count for each type', function (): void {
    $facets = resourceListFacets([]);

    expect($facets['type_options'])->toBe([
        ['slug' => 'article', 'title' => 'Article', 'total' => 1, 'chosen' => false],
        ['slug' => 'video', 'title' => 'Video', 'total' => 1, 'chosen' => false],
    ])
        ->and(array_column($facets['location_options'], 'slug'))->toBe(['downtown', 'ozark'])
        ->and(array_column($facets['provider_options'], 'slug'))->toBe(['ann'])
        ->and(array_column($facets['condition_options'], 'slug'))->toBe(['asthma'])
        ->and(array_column($facets['treatment_options'], 'slug'))->toBe(['knee'])
        ->and($facets['selections'])->toBe([])
        ->and($facets['filtering'])->toBeFalse();
});

it('counts a type against the other filters and keeps a chosen type that matches nothing', function (): void {
    $facets = resourceListFacets(['type' => ['audio'], 'condition' => 'asthma']);

    expect($facets['type_options'])->toBe([
        ['slug' => 'article', 'title' => 'Article', 'total' => 1, 'chosen' => false],
        ['slug' => 'audio', 'title' => 'Audio', 'total' => 0, 'chosen' => true],
    ]);
});

it('gives each chosen filter an address without it', function (): void {
    $facets = resourceListFacets(['q' => ' Heart ', 'type' => ['video', 'article'], 'location' => 'downtown', 'provider' => 'ann', 'page' => '2']);

    expect($facets['selections'])->toBe([
        ['kind' => 'search', 'text' => 'Heart', 'remove_url' => '/resources?type%5B0%5D=video&type%5B1%5D=article&location=downtown&provider=ann'],
        ['kind' => 'type', 'text' => 'Video', 'remove_url' => '/resources?q=+Heart+&type%5B0%5D=article&location=downtown&provider=ann'],
        ['kind' => 'type', 'text' => 'Article', 'remove_url' => '/resources?q=+Heart+&type%5B0%5D=video&location=downtown&provider=ann'],
        ['kind' => 'provider', 'text' => 'Ann Able', 'remove_url' => '/resources?q=+Heart+&type%5B0%5D=video&type%5B1%5D=article&location=downtown'],
        ['kind' => 'location', 'text' => 'Downtown', 'remove_url' => '/resources?q=+Heart+&type%5B0%5D=video&type%5B1%5D=article&provider=ann'],
    ])->and($facets['filtering'])->toBeTrue();
});

it('shows no chip for a provider slug naming nobody', function (): void {
    $facets = resourceListFacets(['provider' => 'nobody']);

    expect($facets['selections'])->toBe([])
        ->and($facets['filtering'])->toBeFalse();
});

it('prints each resource as a row with its type, button and related entries', function (): void {
    $html = resourceListHtml([]);

    expect($html)->toContain('2 Clinical Resources')
        ->toContain('id="resources-filter-provider"')
        ->toContain('id="resources-filter-location"')
        ->toContain('id="resources-filter-expertise"')
        ->toContain('id="resources-filter-condition"')
        ->toContain('id="resources-filter-treatment"')
        ->toContain('Video (1)</label>')
        ->toContain('>Watch the Video</a>')
        ->toContain('>Read the Article</a>')
        ->toContain('<p itemprop="https://schema.org/description">A short talk &amp; tour.</p>')
        ->toContain(trim(str_repeat('abcdefg ', 23)).' …</p>')
        ->toContain('<dt>Locations</dt>')
        ->toContain('Downtown</a> and <a href="/clinical_locations/ozark">Ozark &lt;Clinic&gt;</a>')
        ->toContain('<dt>Treatment/Procedure</dt>')
        ->not->toContain('>Draft<');
});

it('links a related condition or treatment only while its collection has a route (UAMS-Web/aether-clinical#647)', function (?string $condition, ?string $treatment, string $conditionName, string $treatmentName): void {
    foreach (['clinical_conditions' => $condition, 'clinical_services' => $treatment] as $handle => $route) {
        $collection = mustBe(EntryCollection::class, CollectionFacade::findByHandle($handle), $handle);
        $collection->routes($route);
        $collection->save();
    }
    // Forget the addresses worked out under the old routes
    Stache::clear();
    Blink::flush();

    $html = (string) preg_replace(['/\s+/', '/\s*(<\/?dd>)\s*/'], [' ', '$1'], resourceListHtml(['q' => 'lung']));

    expect($html)->toContain('<dt>Condition</dt><dd>'.$conditionName.'</dd>')
        ->toContain('<dt>Treatment/Procedure</dt><dd>'.$treatmentName.'</dd>')
        ->not->toContain('href=""');
})->with([
    'with routes' => ['/condition/{slug}', '/treatment/{slug}', '<a href="/condition/asthma">Asthma</a>', '<a href="/treatment/knee">Knee Replacement</a>'],
    'without routes' => [null, null, 'Asthma', 'Knee Replacement'],
]);

it('gives the list and its rows the class names the site styles reach (UAMS-Web/aether-clinical#529)', function (): void {
    $html = resourceListHtml(['q' => 'heart']);

    expect($html)->toContain('<div class="row list" itemscope')
        ->toContain('<div class="col item-container">')
        ->toContain('<div class="item" itemscope')
        ->toContain('<div class="col image">')
        ->toContain('<div class="col text">')
        ->toContain('<div class="col-12 primary">')
        ->toContain('<div class="col-12 secondary">');
});

it('prints the related column and the button in both columns of every row (UAMS-Web/aether-clinical#529)', function (string $slug, string $title, string $button): void {
    resourceListEntry('clinical_resources', 'alone', ['title' => 'Alone'], 'document');

    $html = resourceListHtml(['q' => $slug === 'alone' ? 'alone' : 'heart']);
    $link = '<a class="btn btn-primary" href="/clinical_resources/'.$slug.'" aria-label="'.$button.', '.$title.'">'.$button.'</a>';

    // The site's styles show the first in three columns and the second at other widths
    expect(substr_count($html, $link))->toBe(2)
        ->and((string) preg_replace('/\s+/', ' ', $html))->toContain('</dl> '.$link)
        ->and($html)->toContain('<h4 class="h5">Related Content</h4>')
        ->toContain('<a href="/clinical_resources/'.$slug.'" aria-label="'.$button.', '.$title.'" itemprop="https://schema.org/url">');
})->with([
    'with related entries' => ['heart-video', 'Heart Video', 'Watch the Video'],
    'without related entries' => ['alone', 'Alone', 'Read the Document'],
]);

it('names the related entries in the order of Find-a-Doc (UAMS-Web/aether-clinical#529)', function (): void {
    resourceListEntry('clinical_resources', 'full', [
        'title' => 'Full',
        'clinical_locations' => ['downtown'],
        'clinical_expertise' => ['cardiology'],
        'clinical_conditions' => ['asthma'],
        'clinical_services' => ['knee'],
    ], 'article');

    preg_match_all('/<dt>(.*?)<\/dt>/', resourceListHtml(['q' => 'full']), $kinds);

    expect($kinds[1])->toBe(['Location', 'Condition', 'Treatment/Procedure', 'Area of Expertise']);
});

it('narrows the rows by every filter', function (array $get, array $shown): void {
    /** @var array<string, mixed> $get */
    $html = resourceListHtml($get);
    $found = array_values(array_filter(['Heart Video', 'Lung Article'], fn (string $title): bool => str_contains($html, $title.'</span>')));

    expect($found)->toBe($shown);
})->with([
    'one type as a string' => [['type' => 'video'], ['Heart Video']],
    'two types' => [['type' => ['video', 'article']], ['Heart Video', 'Lung Article']],
    'provider from the person side' => [['provider' => 'ann'], ['Heart Video']],
    'unknown provider' => [['provider' => 'nobody'], ['Heart Video', 'Lung Article']],
    'condition' => [['condition' => 'asthma'], ['Lung Article']],
    'treatment' => [['treatment' => 'knee'], ['Lung Article']],
    'unknown condition' => [['condition' => 'gout'], []],
    'combined' => [['location' => 'downtown', 'expertise' => 'cardiology'], ['Heart Video']],
]);

it('reads no index that a warm would leave to the first visitor', function (): void {
    resourceListHtml(['q' => 'heart', 'type' => ['video'], 'provider' => 'ann', 'location' => 'downtown', 'expertise' => 'cardiology', 'condition' => 'asthma', 'treatment' => 'knee']);
    resourceListHtml(['sort' => 'title']);
    resourceListHtml([]);

    expect(undeclaredListIndexes())->toBe([]);
});

it('loads only the resources on the page, and the entries their rows name (UAMS-Web/aether-clinical#515)', function (array $get, array $shown, array $loaded): void {
    /** @var array<string, mixed> $get */
    $public = [
        'uams_worker_query' => true, 'uams_worker_subtype' => 'employee', 'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none', 'clinical_role_query' => true, 'direct_patient_care_query' => true,
        'clinical_locations' => ['ozark'], 'credentials' => ['md'],
    ];
    foreach (range(10, 19) as $number) {
        resourceListEntry('clinical_resources', 'mid-'.$number, ['title' => 'Mid '.$number], 'article');
    }
    resourceListEntry('people', 'bea', ['title' => 'Bea', ...$public]);
    resourceListEntry('people', 'cal', ['title' => 'Cal', ...$public, 'editors_only' => true]);
    resourceListEntry('clinical_resources', 'zed-shown', ['title' => 'Zed Shown', 'featured_provider' => 'bea'], 'provider_spotlight');
    // Sorts first, were it listed
    resourceListEntry('clinical_resources', 'aaa-hidden', ['title' => 'Aaa Hidden', 'featured_provider' => 'cal'], 'provider_spotlight');

    // Build the indexes, which reads every entry once
    resourceListHtml($get);
    expect(undeclaredListIndexes())->toBe([]);

    // An entry is loaded when the Stache reads it from its cache
    $seen = [];
    Event::listen(CacheHit::class, static function (CacheHit $event) use (&$seen): void {
        if (preg_match('/^stache::items::entries::[^:]+::(.+)$/', $event->key, $matches) === 1) {
            $seen[$matches[1]] = true;
        }
    });
    Blink::flush();

    $html = resourceListHtml($get);
    preg_match_all('#<span class="name" itemprop="https://schema.org/name">([^<]+)</span>#', $html, $names);

    $seen = array_keys($seen);
    sort($seen);
    expect($names[1])->toBe($shown)
        ->and($seen)->toBe($loaded)
        ->and($html)->toContain($get === ['sort' => 'title_asc'] ? 'of 13 Clinical Resources' : '1 Clinical Resource');
})->with([
    'the first of two pages' => [
        ['sort' => 'title_asc'],
        ['Heart Video', 'Lung Article', ...array_map(static fn (int $number): string => 'Mid '.$number, range(10, 17))],
        ['asthma', 'cardiology', 'downtown', 'heart-video', 'knee', 'lung-article', ...array_map(static fn (int $number): string => 'mid-'.$number, range(10, 17)), 'ozark'],
    ],
    'a filter' => [['type' => ['video']], ['Heart Video'], ['cardiology', 'downtown', 'heart-video', 'ozark']],
]);

it('says when no resource matches the filters', function (): void {
    expect(resourceListHtml(['q' => 'zzz']))->toContain('No clinical resources match these filters.')
        ->toContain('0 Clinical Resources');
});

it('names at most three related entries and says there are more', function (): void {
    foreach (['a-one', 'b-two', 'c-three', 'd-four'] as $slug) {
        resourceListEntry('clinical_locations', $slug, ['title' => $slug]);
    }
    resourceListEntry('clinical_resources', 'many', ['title' => 'Many', 'clinical_locations' => ['a-one', 'b-two', 'c-three', 'd-four']], 'document');

    expect(resourceListHtml(['q' => 'many']))
        ->toContain('a-one</a>, <a href="/clinical_locations/b-two">b-two</a>, <a href="/clinical_locations/c-three">c-three</a> and more')
        ->not->toContain('d-four</a>')
        ->toContain('>Read the Document</a>');
});

it('finds a provider kept on another site than the resources', function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);
    isolateStacheAndBlueprintsIn('clinical-resources-sites');
    foreach (['people' => 'default', 'clinical_resources' => 'health'] as $handle => $site) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->sites([$site]);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
    resourceListEntry('people', 'bea', ['title' => 'Bea Able'], site: 'default');
    resourceListEntry('clinical_resources', 'skin-article', ['title' => 'Skin Article', 'clinical_providers' => ['bea']], 'article', site: 'health');
    Site::setCurrent('health');

    $facets = resourceListFacets(['provider' => 'bea']);

    expect(array_column($facets['provider_options'], 'slug'))->toBe(['bea'])
        ->and($facets['selections'][0]['text'])->toBe('Bea Able')
        ->and(app(ClinicalResourceProviderFilter::class)->find('bea'))->not->toBeNull();
});

/** Stands in for a scope the listing applies: it leaves the video out. */
final class LeaveOutTheVideo extends Scope
{
    public static function handle(): string
    {
        return 'exclude_suppressed_dependents';
    }

    /**
     * @param  Builder  $query
     * @param  array<string, mixed>  $values
     */
    public function apply($query, $values): void
    {
        $query->whereNotIn('id', ['heart-video']);
    }
}

/** The same, under the add-on's own scope handle. */
final class LeaveOutTheArticle extends Scope
{
    public static function handle(): string
    {
        return 'hide_editors_only_spotlights';
    }

    /**
     * @param  Builder  $query
     * @param  array<string, mixed>  $values
     */
    public function apply($query, $values): void
    {
        $query->whereNotIn('id', ['lung-article']);
    }
}

it('counts only the resources the scopes of the listing leave in', function (string $scope, string $left): void {
    /** @var class-string<Scope> $scope */
    $handle = $scope === LeaveOutTheVideo::class ? 'exclude_suppressed_dependents' : 'hide_editors_only_spotlights';
    app('statamic.scopes')->put($handle, $scope);

    expect(array_column(resourceListFacets([])['type_options'], 'slug'))->toBe([$left]);
})->with([
    'the site scope' => [LeaveOutTheVideo::class, 'article'],
    'the spotlight scope' => [LeaveOutTheArticle::class, 'video'],
]);

it('offers every type in use, in order, with how many resources have it', function (): void {
    foreach (['audio', 'document', 'infographic', 'provider_spotlight', 'article'] as $type) {
        resourceListEntry('clinical_resources', 'extra-'.$type, ['title' => 'Extra '.$type], $type);
    }

    $options = resourceListFacets([])['type_options'];

    expect(array_column($options, 'title'))->toBe(['Article', 'Audio', 'Document', 'Infographic', 'Provider Spotlight', 'Video'])
        ->and(array_column($options, 'total'))->toBe([2, 1, 1, 1, 1, 1]);
});

it('offers only public, titled entries of the right collection, in title order', function (): void {
    resourceListEntry('clinical_locations', 'alpha', ['title' => 'alpha']);
    resourceListEntry('clinical_locations', 'hidden', ['title' => 'Hidden', 'editors_only' => true]);
    resourceListEntry('clinical_locations', 'offline', ['title' => 'Offline'], published: false);
    resourceListEntry('clinical_locations', 'untitled', []);
    resourceListEntry('clinical_locations', 'blank', ['title' => '']);
    /** @var Statamic\Entries\Entry $slugless */
    $slugless = Entry::make();
    $slugless->collection('clinical_locations');
    $slugless->id('slugless');
    $slugless->data(['title' => 'Slugless']);
    $slugless->saveQuietly();
    resourceListEntry('clinical_resources', 'all', ['title' => 'All', 'clinical_locations' => ['alpha', 'hidden', 'offline', 'untitled', 'blank', 'slugless', 'cardiology']], 'article');
    // Only resources count, not a person's own locations
    resourceListEntry('people', 'cy', ['title' => 'Cy', 'clinical_locations' => ['unused']]);

    $options = resourceListFacets(['location' => 'ozark'])['location_options'];

    expect($options)->toBe([
        ['slug' => 'alpha', 'title' => 'alpha', 'chosen' => false],
        ['slug' => 'downtown', 'title' => 'Downtown', 'chosen' => false],
        ['slug' => 'ozark', 'title' => 'Ozark <Clinic>', 'chosen' => true],
    ]);
});

it('names each related filter in its chip and drops it from the address', function (): void {
    $facets = resourceListFacets(['expertise' => 'cardiology', 'condition' => 'asthma', 'treatment' => 'knee']);

    expect(array_column($facets['selections'], 'text'))->toBe(['Cardiology', 'Asthma', 'Knee Replacement'])
        ->and(array_column($facets['selections'], 'kind'))->toBe(['expertise', 'condition', 'treatment']);
});

it('leaves a bare address when the only filter is removed', function (): void {
    expect(array_column(resourceListFacets(['q' => 'heart'])['selections'], 'remove_url'))->toBe(['/resources']);

    $tag = new ClinicalResourceFacets;
    $tag->setProperties(['parser' => null, 'content' => '', 'context' => ['get' => ['q' => 'heart']], 'params' => [], 'tag' => 'clinical_resource_facets', 'tag_method' => 'index']);
    /** @var array{selections: list<array<string, string>>} $facets */
    $facets = $tag->index();

    expect($facets['selections'][0]['remove_url'])->toBe('');
});

it('shows no search chip for a blank term', function (): void {
    expect(resourceListFacets(['q' => '  '])['selections'])->toBe([]);
});

it('leaves the query alone when nothing is chosen', function (array $values): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldNotReceive('whereIn');

    /** @var array<string, mixed> $values */
    app(ClinicalResourcesArchiveFilter::class)->apply($query, $values);
})->with([
    'no parameters' => [[]],
    'blank parameters' => [['q' => ' ', 'type' => '', 'location' => '']],
    'a provider naming nobody' => [['provider' => 'nobody']],
]);

it('keeps resources and related entries to the current site', function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);
    isolateStacheAndBlueprintsIn('clinical-resources-two-sites');
    foreach (['clinical_resources', 'clinical_locations'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->sites(['default', 'health']);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
    resourceListEntry('clinical_locations', 'near', ['title' => 'Near'], site: 'health');
    resourceListEntry('clinical_locations', 'far', ['title' => 'Far'], site: 'default');
    resourceListEntry('clinical_resources', 'here', ['title' => 'Here', 'clinical_locations' => ['near', 'far']], 'article', site: 'health');
    resourceListEntry('clinical_resources', 'there', ['title' => 'There'], 'video', site: 'default');
    Site::setCurrent('health');
    // A related collection a site does not have is skipped, not an error
    CollectionFacade::findByHandle('clinical_services')?->delete();
    expect(CollectionFacade::findByHandle('clinical_services'))->toBeNull();

    $facets = resourceListFacets([]);

    expect(array_column($facets['type_options'], 'slug'))->toBe(['article'])
        ->and(array_column($facets['location_options'], 'slug'))->toBe(['near'])
        ->and($facets['treatment_options'])->toBe([]);
});

it('finds a title typed with an apostrophe, which arrives encoded', function (): void {
    resourceListEntry('clinical_resources', 'women-guide', ['title' => "Women's Guide"], 'article');
    $encoded = htmlspecialchars("women's", ENT_QUOTES);

    $found = trim((string) Antlers::parse(
        '{{ collection:clinical_resources query_scope="clinical_resources_archive_filter" :q="term" }}{{ slug }} {{ /collection:clinical_resources }}',
        ['term' => $encoded],
        true
    ));
    $facets = resourceListFacets(['q' => $encoded]);

    expect($found)->toBe('women-guide')
        ->and(array_column($facets['type_options'], 'total', 'slug'))->toMatchArray(['article' => 1])
        ->and(array_column($facets['selections'], 'text'))->toBe(["women's"]);
});

it('heads the filter column as WordPress does', function (): void {
    preg_match_all('#<(h[1-6]) class="([^"]*)">([^<]*)</h[1-6]>#', resourceListHtml([]), $headings, PREG_SET_ORDER);

    expect(array_map(static fn (array $heading): array => array_slice($heading, 1), array_slice($headings, 0, 3)))->toBe([
        ['h2', 'h4', 'Search Clinical Resources'],
        ['h2', 'h4', 'Filters'],
        ['h2', 'sr-only', 'List of Clinical Resources'],
    ]);
});
