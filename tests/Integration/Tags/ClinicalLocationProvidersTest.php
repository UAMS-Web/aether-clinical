<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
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
 * Providers 01 to `$count`, handed over last first; every fifth is a nurse, the others surgeons.
 *
 * @return list<Entry>
 */
function locationProviders(int $count): array
{
    $providers = [];
    for ($i = $count; $i >= 1; $i--) {
        $providers[] = locationProviderEntry('people', sprintf('p%02d', $i), [
            'title' => sprintf('Person %02d', $i),
            'display_name_full_with_clinical_credentials' => ['text' => "Name {$i}"],
            'clinical_specializations' => $i % 5 === 0 ? ['nurse', 'retired'] : ['surgeon'],
        ]);
    }

    return $providers;
}

/**
 * The tag's output for these providers and query string, one part to a line.
 *
 * @param  list<mixed>  $providers
 * @param  array<string, mixed>  $get
 * @return array{slugs: string, titles: string, state: string, links: string}
 */
function locationProvidersPage(array $providers, array $get = []): array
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

it('leaves out a person with no display name and anything that is not an entry', function (): void {
    $nameless = locationProviderEntry('people', 'nameless', ['title' => 'Person 00']);

    expect(locationProvidersPage([$nameless, 'stray', ...locationProviders(12)]))->toMatchArray([
        'state' => '1-12 of 12, page 1 of 1',
        'titles' => '',
    ]);
});
