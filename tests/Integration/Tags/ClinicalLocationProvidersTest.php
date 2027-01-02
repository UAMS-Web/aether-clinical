<?php

declare(strict_types=1);

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Support\Facades\Event;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Clinical\Tags\ClinicalLocationProviders;

/**
 * One page of a location's provider cards, filtered by clinical title on the server
 * (UAMS-Web/aether-clinical#486).
 *
 * @command  vendor/bin/pest tests/Integration/Tags/ClinicalLocationProvidersTest.php
 */
covers(ClinicalLocationProviders::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('location-providers');
    Collection::make('people')->save();
    Collection::make('clinical_specializations')->save();
    Collection::make('clinical_locations')->save();
    locationProviderEntry('clinical_locations', 'clinic', ['title' => 'Clinic'])->save();

    foreach (['surgeon' => 'Surgeon', 'nurse' => 'Nurse', 'retired' => 'Retired Title', 'unused' => 'Unused'] as $slug => $title) {
        $entry = locationProviderEntry('clinical_specializations', $slug, ['title' => $title]);
        $entry->published($slug !== 'retired');
        $entry->save();
    }
});

/**
 * @param  array<string, mixed>  $data
 */
function locationProviderEntry(string $collection, string $slug, array $data): Entry
{
    $entry = mustBe(Entry::class, EntryFacade::make(), 'an entry');
    $entry->collection($collection);
    $entry->id($slug);
    $entry->slug($slug);
    $entry->data($data);

    return $entry;
}

/**
 * Save provider `$i`, who is eligible for a profile, searchable and named.
 *
 * @param  array<string, mixed>  $data
 */
function locationProvider(int $i, array $data = []): string
{
    $id = sprintf('p%02d', $i);
    locationProviderEntry('people', $id, [
        'title' => sprintf('Person %02d', $i),
        'clinical_specializations' => $i % 5 === 0 ? ['nurse', 'retired'] : ['surgeon'],
        'display_name_full_with_clinical_credentials' => ['text' => sprintf('Name %02d, M.D.', $i)],
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => ['clinic'],
        'credentials' => ['md'],
        // aether-people computes this on a site; the test host registers no such computed field
        'searchable' => true,
        ...$data,
    ])->save();

    return $id;
}

/**
 * The ids of providers 01 to `$count`, last first; every fifth is a nurse, the others surgeons.
 *
 * @return list<string>
 */
function locationProviders(int $count): array
{
    return array_map(locationProvider(...), range($count, 1));
}

/**
 * The tag's output for these providers and query string, one part to a line.
 *
 * @param  mixed  $providers  The ids, or a field value holding them.
 * @param  array<string, mixed>  $get
 * @return array{slugs: string, titles: string, state: string, links: string}
 */
function locationProvidersPage(mixed $providers, array $get = []): array
{
    $html = (string) Antlers::parse(
        '{{ clinical_location_providers :providers="list" url="/location/clinic" }}'
        .'{{ providers }}{{ slug }} {{ /providers }}|'
        .'{{ clinical_titles }}{{ slug }}={{ title }}{{ if chosen }}*{{ /if }} {{ /clinical_titles }}|'
        .'{{ first_shown }}-{{ last_shown }} of {{ total }}, page {{ current_page }} of {{ total_pages }}{{ if filtering }}, filtered{{ /if }}|'
        .'{{ previous_url }} {{ next_url }}'
        .'{{ /clinical_location_providers }}',
        ['list' => $providers, 'get' => $get],
        true
    );
    [$slugs, $titles, $state, $links] = array_map(trim(...), explode('|', $html));

    return ['slugs' => $slugs, 'titles' => $titles, 'state' => $state, 'links' => $links];
}

it('shows a list of up to 12 whole, by title, with no filter', function (): void {
    expect(locationProvidersPage(locationProviders(12), ['provider_title' => 'nurse']))->toBe([
        'slugs' => 'p01 p02 p03 p04 p05 p06 p07 p08 p09 p10 p11 p12',
        'titles' => '',
        'state' => '1-12 of 12, page 1 of 1',
        'links' => '',
    ]);
});

it('pages a longer list and offers the published titles its providers carry', function (mixed $page, string $slugs, string $state, string $links): void {
    expect(locationProvidersPage(locationProviders(26), ['provider_page' => $page]))->toBe([
        'slugs' => $slugs,
        'titles' => 'nurse=Nurse surgeon=Surgeon',
        'state' => $state,
        'links' => $links,
    ]);
})->with(function (): array {
    $first = 'p01 p02 p03 p04 p05 p06 p07 p08 p09 p10 p11 p12';
    $next = '/location/clinic?provider_page=2#providers';

    return [
        'no page' => [null, $first, '1-12 of 26, page 1 of 3', $next],
        'the second page' => ['2', 'p13 p14 p15 p16 p17 p18 p19 p20 p21 p22 p23 p24', '13-24 of 26, page 2 of 3', '/location/clinic#providers /location/clinic?provider_page=3#providers'],
        'past the end' => ['99', 'p25 p26', '25-26 of 26, page 3 of 3', '/location/clinic?provider_page=2#providers'],
        'before the start' => ['-4', $first, '1-12 of 26, page 1 of 3', $next],
        'not a number' => ['x', $first, '1-12 of 26, page 1 of 3', $next],
        'a list' => [['2'], $first, '1-12 of 26, page 1 of 3', $next],
    ];
});

it('narrows the list to the chosen title and keeps it in the page links', function (): void {
    expect(locationProvidersPage(locationProviders(26), ['provider_title' => 'nurse']))->toBe([
        'slugs' => 'p05 p10 p15 p20 p25',
        'titles' => 'nurse=Nurse* surgeon=Surgeon',
        'state' => '1-5 of 5, page 1 of 1, filtered',
        'links' => '',
    ])->and(locationProvidersPage(locationProviders(26), ['provider_title' => 'surgeon', 'provider_page' => '2']))->toMatchArray([
        'state' => '13-21 of 21, page 2 of 2, filtered',
        'links' => '/location/clinic?provider_title=surgeon#providers',
    ]);
});

it('ignores a title that no listed provider has', function (mixed $title): void {
    expect(locationProvidersPage(locationProviders(13), ['provider_title' => $title]))->toMatchArray([
        'titles' => 'nurse=Nurse surgeon=Surgeon',
        'state' => '1-12 of 13, page 1 of 2',
    ]);
})->with(['unused', 'retired', '"><script>', '', [['x' => ['nurse']]]]);

it('leaves out an id that names nobody, and a person listed twice', function (): void {
    expect(locationProvidersPage(['stray', 'p01', ...locationProviders(12)]))->toMatchArray([
        'state' => '1-12 of 12, page 1 of 1',
        'titles' => '',
    ]);
});

it('leaves out and does not count a person who is not a listed provider', function (array $data): void {
    /** @var array<string, mixed> $data */
    expect(locationProvidersPage([...locationProviders(2), locationProvider(3, $data)]))->toMatchArray([
        'slugs' => 'p01 p02',
        'state' => '1-2 of 2, page 1 of 1',
    ]);
})->with([
    'hidden' => [['searchable' => false]],
    'not eligible' => [['direct_patient_care_query' => false, 'clinical_role_query' => false]],
    'Editors Only' => [['editors_only' => true]],
    'without a display name' => [['display_name_full_with_clinical_credentials' => null]],
    'with a blank display name' => [['display_name_full_with_clinical_credentials' => ['text' => ' ']]],
]);

it('counts nobody when the location has no listed provider', function (mixed $providers): void {
    locationProvider(1, ['searchable' => false]);

    $html = (string) Antlers::parse('{{ clinical_location_providers :providers="list" }}[{{ total }}]{{ /clinical_location_providers }}', ['list' => $providers], true);

    expect($html)->toBe('[0]');
})->with(['a hidden one' => [['p01']], 'an empty list' => [[]], 'no value' => [null]]);

it('keeps the linked order of people with one title', function (): void {
    foreach ([1, 2, 3] as $i) {
        locationProvider($i, ['title' => 'Same']);
    }

    expect(locationProvidersPage(['p03', 'p01', 'p02'])['slugs'])->toBe('p03 p01 p02');
});

it('reads the stored ids of a field value', function (): void {
    $ids = locationProviders(2);

    expect(locationProvidersPage(new Value($ids, 'physician_locations'))['slugs'])->toBe('p01 p02');
});

it('builds only the people on the page, from indexes a warm builds', function (array $get, array $listed): void {
    $ids = locationProviders(14);
    /** @var array<string, mixed> $get */
    /** @var list<string> $listed */
    // Build the indexes, which reads every person once
    locationProvidersPage($ids, $get);

    // A person is built when the Stache reads their entry from its cache
    $built = [];
    Event::listen(CacheHit::class, static function (CacheHit $event) use (&$built): void {
        if (preg_match('/^stache::items::entries::people::(.+)$/', $event->key, $matches) === 1) {
            $built[$matches[1]] = true;
        }
    });
    Blink::flush();

    $slugs = locationProvidersPage($ids, $get)['slugs'];

    ksort($built);
    expect($slugs)->toBe(implode(' ', $listed))
        ->and(array_keys($built))->toBe($listed)
        ->and(undeclaredListIndexes())->toBe([]);
})->with([
    'the second page' => [['provider_page' => '2'], ['p13', 'p14']],
    'a title' => [['provider_title' => 'nurse'], ['p05', 'p10']],
]);

it('puts people in order of last name and then first name, whatever their titles say', function (): void {
    $name = static fn (string $last, string $first): array => ['last_name' => ['text' => $last], 'first_name' => ['text' => $first]];
    locationProvider(1, ['title' => 'Blasier, Robert', 'person_name' => $name('Blasier', 'Robert')]);
    locationProvider(2, ['title' => 'Charles Barnes', 'person_name' => $name('Barnes', 'Charles')]);
    locationProvider(3, ['title' => 'Zed Label', 'person_name' => $name('Barnes', 'Amy')]);

    expect(locationProvidersPage(['p01', 'p02', 'p03'])['slugs'])->toBe('p03 p02 p01');
});
