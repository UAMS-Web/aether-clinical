<?php

declare(strict_types=1);

// cspell:ignore isnt

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatCivilDateStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The filters, result line and card of the locations list (UAMS-Web/aether-clinical#457).
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('location-list');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app('statamic.modifiers')->put('without_editors_only', WithoutEditorsOnly::class);
    app('statamic.modifiers')->put('format_civil_date', FormatCivilDateStandIn::class);
    Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));

    // The container the location blueprint's image fields name
    config()->set('filesystems.disks.location-list', ['driver' => 'local', 'root' => sys_get_temp_dir().'/location-list-'.getmypid(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('location-list');
    $container->save();

    foreach (['clinical_locations', 'clinical_expertise'] as $handle) {
        Collection::make($handle)->save();
    }
    foreach (['regions' => ['central', 'northwest'], 'location_types' => ['clinic', 'hospital', 'pharmacy']] as $taxonomy => $slugs) {
        mustBe(TaxonomyInstance::class, Taxonomy::make($taxonomy), 'a taxonomy')->save();
        foreach ($slugs as $slug) {
            $term = mustBe(TermInstance::class, Term::make(), 'a term');
            $term->taxonomy($taxonomy);
            $term->slug($slug);
            $term->dataForLocale('default', ['title' => ucfirst($slug)]);
            $term->save();
        }
    }

    locationListEntry('clinical_locations', 'ash', ['location_types' => ['clinic'], 'regions' => 'central', 'expertise' => ['heart-id']]);
    locationListEntry('clinical_locations', 'birch', ['location_types' => ['hospital'], 'regions' => 'central']);
    locationListEntry('clinical_locations', 'cedar', ['location_types' => ['clinic'], 'regions' => 'northwest']);
    locationListEntry('clinical_locations', 'hidden', ['location_types' => ['pharmacy'], 'regions' => 'central', 'editors_only' => true]);
    // One area is named by the location, the other names the location
    locationListEntry('clinical_expertise', 'heart', [], 'heart-id');
    locationListEntry('clinical_expertise', 'skin', ['clinical_locations' => ['cedar-id']]);
    locationListEntry('clinical_expertise', 'empty', []);
    Stache::refresh();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $data
 */
function locationListEntry(string $collection, string $slug, array $data, ?string $id = null): void
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    $entry->blueprint($collection === 'clinical_locations' ? 'location' : $collection);
    $entry->id($id ?? $slug.'-id');
    $entry->slug($slug);
    $entry->data(['title' => ucfirst($slug), ...$data]);
    $entry->save();
}

/**
 * The facet tag's output for a query string.
 *
 * @param  array<string, mixed>  $query
 */
function locationListFacets(array $query): string
{
    return (string) Antlers::parse(
        '{{ clinical_location_facets url="/location" }}'
        .'types:{{ type_counts.clinic ?? 0 }},{{ type_counts.hospital ?? 0 }},{{ type_counts.pharmacy ?? 0 }};'
        .'regions:{{ region_counts.central ?? 0 }},{{ region_counts.northwest ?? 0 }};'
        .'areas:{{ areas }}{{ slug }}{{ if chosen }}*{{ /if }} {{ /areas }};'
        .'checked:{{ if checked_types.clinic }}clinic {{ /if }}{{ if checked_regions.central }}central{{ /if }};'
        .'selections:{{ selections }}[{{ kind }}={{ value }} {{ remove_url }}]{{ /selections }};'
        .'{{ /clinical_location_facets }}',
        ['get' => $query],
        true
    );
}

it('counts the listed locations per type and region, with no filter chosen', function (): void {
    expect(locationListFacets([]))
        ->toContain('types:2,1,0;')
        ->toContain('regions:2,1;')
        ->toContain('areas:heart skin ;')
        ->toContain('checked:;')
        ->toContain('selections:;');
});

it('counts a facet against the other filters and not against itself', function (): void {
    $html = locationListFacets(['type' => ['clinic'], 'region' => ['central']]);

    // Types within central; regions among clinics
    expect($html)->toContain('types:1,1,0;')
        ->toContain('regions:1,1;')
        ->toContain('checked:clinic central;');
});

it('gives each chosen filter an address that removes it alone', function (): void {
    $html = locationListFacets(['q' => 'a', 'type' => ['clinic', 'hospital'], 'region' => 'central', 'expertise' => 'heart', 'page' => '2']);

    expect($html)
        ->toContain('[search=a /location?type%5B0%5D=clinic&type%5B1%5D=hospital&region=central&expertise=heart]')
        ->toContain('[type=clinic /location?q=a&type%5B0%5D=hospital&region=central&expertise=heart]')
        ->toContain('[region=central /location?q=a&type%5B0%5D=clinic&type%5B1%5D=hospital&expertise=heart]')
        ->toContain('[expertise=Heart /location?q=a&type%5B0%5D=clinic&type%5B1%5D=hospital&region=central]')
        ->toContain('areas:heart* skin ;');
});

it('reads no index that a warm would leave to the first visitor', function (): void {
    locationListFacets(['q' => 'a', 'type' => ['clinic'], 'region' => 'central', 'expertise' => 'heart']);
    locationListSlugs(':type="types" editors_only:isnt="true"');

    expect(undeclaredListIndexes())->toBe([]);
});

it('loads only the locations on the page, and the parents they name', function (array $get, array $shown, array $loaded): void {
    /** @var array<string, mixed> $get */
    $collection = mustBe(CollectionInstance::class, Collection::findByHandle('clinical_locations'), 'the locations');
    $collection->structureContents(['root' => false]);
    $collection->save();
    foreach (range(10, 21) as $number) {
        locationListEntry('clinical_locations', 'mid-'.$number, ['location_types' => ['hospital'], 'regions' => 'northwest']);
    }
    // The parent gives its child a name and an address, and sorts onto the second page
    locationListEntry('clinical_locations', 'zulu', ['location_types' => ['hospital'], 'regions' => 'central']);
    $tree = mustBe(CollectionTree::class, mustBe(CollectionStructure::class, $collection->structure(), 'the structure')->in('default'), 'the tree');
    $tree->tree([['entry' => 'zulu-id', 'children' => [['entry' => 'ash-id']]]]);
    $tree->save();
    Stache::refresh();

    $list = static fn (): string => (string) Antlers::parse('{{ partial:clinical_locations/listing }}', ['get' => $get, 'url' => '/location'], true);
    // Build the indexes, which reads every entry once
    $list();

    // An entry is loaded when the Stache reads it from its cache
    $seen = [];
    Event::listen(CacheHit::class, static function (CacheHit $event) use (&$seen): void {
        if (preg_match('/^stache::items::entries::(?!people::)[^:]+::(.+)$/', $event->key, $matches) === 1) {
            $seen[$matches[1]] = true;
        }
    });
    Blink::flush();

    $html = $list();
    preg_match_all('#<a href="[^"]*" itemprop="https://schema.org/name"[^>]*>([^<]+)</a>#', $html, $names);

    $seen = array_keys($seen);
    sort($seen);
    expect($names[1])->toBe($shown)
        ->and($seen)->toBe($loaded);
})->with([
    'the first of two pages' => [
        [],
        ['Ash', 'Birch', 'Cedar', 'Mid-10', 'Mid-11', 'Mid-12', 'Mid-13', 'Mid-14', 'Mid-15', 'Mid-16', 'Mid-17', 'Mid-18'],
        ['ash-id', 'birch-id', 'cedar-id', 'mid-10-id', 'mid-11-id', 'mid-12-id', 'mid-13-id', 'mid-14-id', 'mid-15-id', 'mid-16-id', 'mid-17-id', 'mid-18-id', 'zulu-id'],
    ],
    'filters' => [['type' => ['clinic'], 'region' => 'central', 'expertise' => 'heart'], ['Ash'], ['ash-id', 'zulu-id']],
    'a search' => [['q' => 'BIRCH'], ['Birch'], ['birch-id']],
]);

it('leaves the bare address when the only filter is removed', function (): void {
    expect(locationListFacets(['expertise' => 'skin']))->toContain('[expertise=Skin /location]');
});

/**
 * The slugs the list's query returns for some parameters.
 */
function locationListSlugs(string $parameters): string
{
    return trim((string) Antlers::parse(
        '{{ collection:clinical_locations query_scope="clinical_locations_archive_filter" '.$parameters.' sort="title:asc" }}{{ slug }} {{ /collection:clinical_locations }}',
        ['types' => ['clinic', 'hospital'], 'regions' => ['northwest', 'central']],
        true
    ));
}

it('takes several types and regions and an area of expertise from either side', function (): void {
    expect(locationListSlugs(':type="types" editors_only:isnt="true"'))->toBe('ash birch cedar')
        ->and(locationListSlugs(':region="regions" type="hospital"'))->toBe('birch')
        ->and(locationListSlugs('expertise="heart"'))->toBe('ash')
        ->and(locationListSlugs('expertise="skin"'))->toBe('cedar')
        ->and(locationListSlugs('expertise="empty"'))->toBe('')
        ->and(locationListSlugs('expertise="no-such-area"'))->toBe('');
});

/**
 * The card rendered for a location with the given data.
 *
 * @param  array<array-key, mixed>  $data
 */
function locationListCard(array $data): string
{
    return (string) Antlers::parse(
        '{{ partial:clinical_locations/card }}',
        ['title' => 'Ash Clinic', 'url' => '/location/ash', ...$data],
        true
    );
}

it('links the name to the location', function (): void {
    expect(locationListCard([]))->toMatch('#<h2 class="card-title h5"><a href="/location/ash"[^>]*>Ash Clinic</a></h2>#');
});

it('shows the second address line under the street', function (): void {
    $html = locationListCard(['resolved_street_address' => '1 Main St', 'resolved_address_line_2' => 'West Building', 'resolved_city' => 'Little Rock']);

    expect($html)->toMatch('#1 Main St</span><br>\s*<span class="card-address-line-2">West Building</span><br>#');
});

it('labels an appointment number and a general one', function (): void {
    expect(locationListCard(['appointments_schedule_query' => true, 'phone_appointment_query' => true, 'phone_appointment_new' => '+15015550100', 'phone' => '+15015550199']))
        ->toContain('<dt>Appointment Phone Number</dt>')
        ->toContain('New and Returning Patients')
        ->toContain('tel:+15015550100')
        ->and(locationListCard(['phone' => '+15015550199']))
        ->toContain('<dt>General Information</dt>')
        ->not->toContain('New and Returning Patients');
});

dataset('card alerts', [
    'closed for good' => [['closing_query' => true, 'closing_permanent_query' => true], 'This location is permanently closed.'],
    'closed for now' => [['closing_query' => true], 'This location is temporarily closed.'],
    'closing later' => [['closing_query' => true, 'closing_date' => new DateTimeImmutable('2026-07-01')], 'This location will be closing temporarily beginning on July 1, 2026.'],
    'closing for good later' => [['closing_query' => true, 'closing_permanent_query' => true, 'closing_date' => new DateTimeImmutable('2026-07-01')], 'This location will be closing permanently on July 1, 2026.'],
    'changed hours now' => [['special_hours' => [['type' => 'temporary_change', 'valid_from' => '2026-06-01']]], "This location's hours have been temporarily modified."],
    'changed hours 30 days ahead' => [['special_hours' => [['type' => 'temporary_change', 'valid_from' => '2026-07-15']]], 'hours will be temporarily modified beginning on July 15, 2026.'],
    'changed hours after rows that do not count' => [['special_hours' => [['type' => 'holiday'], ['type' => 'temporary_change'], ['type' => 'temporary_change', 'valid_from' => '2026-05-01', 'valid_through' => '2026-05-31'], ['type' => 'temporary_change', 'valid_from' => '2026-06-01']]], "This location's hours have been temporarily modified."],
    'changed hours in 30 days' => [['special_hours' => [['type' => 'temporary_change', 'valid_from' => '2026-07-15'], ['type' => 'temporary_change', 'valid_from' => '2026-07-01']]], 'hours will be temporarily modified beginning on July 1, 2026.'],
]);

it('alerts for a closure or a temporary change of hours', function (array $data, string $sentence): void {
    $html = locationListCard($data);

    $subject = isset($data['closing_query']) ? 'closure of Ash Clinic' : 'modified hours';

    expect($html)->toContain('<div class="alert alert-warning" role="note">')
        ->toContain($sentence)
        ->toContain('class="alert-link" aria-label="Learn more about the '.$subject.'." data-categorytitle="Alert" data-itemtitle="Ash Clinic">Learn more</a>');
})->with('card alerts');

dataset('no card alert', [
    'nothing' => [[]],
    'reopened' => [['closing_query' => true, 'reopening_date_query' => true, 'reopening_date' => new DateTimeImmutable('2026-06-15')]],
    'hours too far ahead' => [['special_hours' => [['type' => 'temporary_change', 'valid_from' => '2026-07-16']]]],
    'hours over' => [['special_hours' => [['type' => 'temporary_change', 'valid_from' => '2026-06-01', 'valid_through' => '2026-06-14']]]],
    'no start date' => [['special_hours' => [['type' => 'temporary_change']]]],
    'a holiday' => [['special_hours' => [['type' => 'holiday', 'valid_from' => '2026-06-16']]]],
]);

it('shows no alert otherwise', function (array $data): void {
    expect(locationListCard($data))->not->toContain('alert-warning');
})->with('no card alert');

it('puts the filters beside the results, opened by a button on a phone', function (): void {
    $html = (string) Antlers::parse(
        '{{ partial:find_a_doc/list_layout list_class="location-list" filters_heading="Search Locations" results_heading="List of Locations" }}'
        .'{{ slot:filters }}FILTERS{{ /slot:filters }}{{ slot:results }}RESULTS{{ /slot:results }}'
        .'{{ /partial:find_a_doc/list_layout }}',
        [],
        true
    );

    expect($html)->toContain('class="container-fluid location-list"')
        ->toContain('aria-controls="list-filters"')
        ->toMatch('#filter-col" id="list-filters".*Search Locations</h2>\s*<button[^>]*>.*?</button>\s*FILTERS.*list-col" data-clinical-results>\s*<h2 class="sr-only">List of Locations</h2>\s*<p[^>]*data-clinical-loading hidden>Loading results\.</p>\s*RESULTS#s')
        // Closed by script only, so the filters stay open without it
        ->not->toContain('filter-col collapse');
});

/**
 * The whole list, rendered for a query string.
 *
 * @param  array<string, mixed>  $get
 */
function locationList(array $get = []): string
{
    return (string) preg_replace('/\s+/', ' ', (string) Antlers::parse(
        '{{ partial:clinical_locations/listing }}',
        ['get' => $get, 'url' => '/locations'],
        true
    ));
}

it('renders the filters with their counts and the total', function (): void {
    $html = locationList();

    expect($html)
        ->toContain('name="type[]" value="clinic">')
        ->toContain('for="locations-type-clinic">Clinic (2)</label>')
        ->toContain('value="pharmacy" disabled>')
        ->toContain('for="locations-region-central">Central (2)</label>')
        ->toContain('<option value="heart">Heart</option>')
        ->toContain('<span class="result-count locations-result-count">3 Locations</span>')
        ->toContain('Search Locations</h2>')
        ->not->toContain('locations-selections');
});

it('heads the filter column as WordPress does', function (): void {
    preg_match_all('#<(h[1-6]) class="([^"]*)">([^<]*)</h[1-6]>#', locationList(), $headings, PREG_SET_ORDER);

    expect(array_map(static fn (array $heading): array => array_slice($heading, 1), array_slice($headings, 0, 3)))->toBe([
        ['h2', 'h4', 'Search Locations'],
        ['h2', 'h4', 'Filters'],
        ['h2', 'sr-only', 'List of Locations'],
    ]);
});

it('marks the chosen filters and lists each with the address that removes it', function (): void {
    $html = locationList(['type' => ['clinic'], 'region' => 'northwest', 'sort' => 'title_desc']);

    expect($html)
        ->toContain('value="clinic" checked>')
        ->toContain('value="northwest" checked>')
        ->toContain('<span class="result-count locations-result-count">1 Location</span>')
        ->toContain('<span class="facetwp-selection-label">Location type:</span> Clinic')
        ->toContain('<span class="facetwp-selection-label">Region:</span> Northwest')
        ->toContain('href="/locations?region=northwest&amp;sort=title_desc"')
        ->toContain('aria-label="Remove Region: Northwest"')
        ->toContain('<option value="title_desc" selected>');
});

it('gives the range when the results run to more than one page', function (): void {
    foreach (range(1, 12) as $number) {
        locationListEntry('clinical_locations', 'extra-'.$number, []);
    }
    Stache::refresh();

    expect(locationList())->toContain('<span class="result-count locations-result-count">1-12 of 15 Locations</span>');
});

it('says when nothing matches and escapes the search term', function (): void {
    $html = locationList(['q' => '<script>x</script>']);

    expect($html)->toContain('No locations match these filters.')
        ->toContain('0 Locations')
        ->not->toContain('<script>x</script>');
});

it('finds a title typed with an apostrophe or an ampersand, which arrives encoded', function (string $title, string $typed): void {
    locationListEntry('clinical_locations', 'women-clinic', ['title' => $title, 'location_types' => ['clinic']]);
    Stache::refresh();
    // What Statamic puts in `get`
    $encoded = htmlspecialchars($typed, ENT_QUOTES);

    $found = trim((string) Antlers::parse(
        '{{ collection:clinical_locations query_scope="clinical_locations_archive_filter" :q="term" }}{{ slug }} {{ /collection:clinical_locations }}',
        ['term' => $encoded],
        true
    ));

    expect($found)->toBe('women-clinic')
        ->and(locationListFacets(['q' => $encoded]))->toContain('types:1,0,0;')
        ->toContain('[search='.$typed.' /location]');
})->with([
    'an apostrophe' => ["Women's Clinic", "women's"],
    'an ampersand' => ['Ear & Nose', 'ear & nose'],
]);

it('leaves out a location whose list setting is on, and counts only what it lists', function (): void {
    locationListEntry('clinical_locations', 'dogwood', ['location_types' => ['pharmacy', 'clinic'], 'regions' => 'central', 'expertise' => ['pharmacy-id', 'heart-id'], 'hidden_query' => true]);
    locationListEntry('clinical_expertise', 'pharmacy', [], 'pharmacy-id');
    Stache::refresh();

    foreach ([[], ['sort' => 'title_desc'], ['list' => 'all'], ['q' => 'dogwood'], ['type' => ['pharmacy']], ['region' => 'central'], ['expertise' => 'heart']] as $get) {
        expect(locationList($get))->not->toContain('/dogwood')
            ->not->toContain('>Dogwood<');
    }

    expect(locationList())->toContain('<span class="result-count locations-result-count">3 Locations</span>')
        ->and(locationListFacets([]))->toContain('types:2,1,0;')
        ->toContain('regions:2,1;')
        ->toContain('areas:heart skin ;');

    // Saved as "No", it is listed
    locationListEntry('clinical_locations', 'dogwood', ['location_types' => ['pharmacy'], 'hidden_query' => false]);
    Stache::refresh();

    expect(locationList())->toContain('>Dogwood<')
        ->and(locationListFacets([]))->toContain('types:2,1,1;');
});
