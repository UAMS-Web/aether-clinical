<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Clinical\Tags\ClinicalLocationProviders;

/**
 * The providers of a location profile, in the order their cards print
 * (UAMS-Web/aether-clinical#486, UAMS-Web/aether-clinical#630).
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
 * The ids of providers 01 to `$count`, last first.
 *
 * @return list<string>
 */
function locationProviders(int $count): array
{
    return array_map(locationProvider(...), range($count, 1));
}

/**
 * The slugs the tag lists for these providers, and its count.
 *
 * @param  mixed  $providers  The ids, or a field value holding them.
 * @return array{slugs: string, total: string}
 */
function locationProviderList(mixed $providers): array
{
    $html = (string) Antlers::parse(
        '{{ clinical_location_providers :providers="list" }}{{ providers }}{{ slug }} {{ /providers }}|{{ total }}{{ /clinical_location_providers }}',
        ['list' => $providers],
        true
    );
    [$slugs, $total] = array_map(trim(...), explode('|', $html));

    return ['slugs' => $slugs, 'total' => $total];
}

it('lists every provider, however many', function (): void {
    $list = locationProviderList(locationProviders(26));

    expect($list['total'])->toBe('26')
        ->and(explode(' ', $list['slugs']))->toBe(array_map(static fn (int $i): string => sprintf('p%02d', $i), range(1, 26)))
        ->and(undeclaredListIndexes())->toBe([]);
});

it('leaves out an id that names nobody, and a person listed twice', function (): void {
    expect(locationProviderList(['stray', 'p01', ...locationProviders(2)]))->toBe(['slugs' => 'p01 p02', 'total' => '2']);
});

it('leaves out and does not count a person who is not a listed provider', function (array $data): void {
    /** @var array<string, mixed> $data */
    expect(locationProviderList([...locationProviders(2), locationProvider(3, $data)]))->toBe(['slugs' => 'p01 p02', 'total' => '2']);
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

    expect(locationProviderList(['p03', 'p01', 'p02'])['slugs'])->toBe('p03 p01 p02');
});

it('reads the stored ids of a field value', function (): void {
    $ids = locationProviders(2);

    expect(locationProviderList(new Value($ids, 'physician_locations'))['slugs'])->toBe('p01 p02');
});

it('puts people in order of last name and then first name, whatever their titles say', function (): void {
    $name = static fn (string $last, string $first): array => ['last_name' => ['text' => $last], 'first_name' => ['text' => $first]];
    locationProvider(1, ['title' => 'Cooper, Robert', 'person_name' => $name('Cooper', 'Robert')]);
    locationProvider(2, ['title' => 'Charles Barnes', 'person_name' => $name('Barnes', 'Charles')]);
    locationProvider(3, ['title' => 'Zed Label', 'person_name' => $name('Barnes', 'Amy')]);

    expect(locationProviderList(['p01', 'p02', 'p03'])['slugs'])->toBe('p03 p02 p01');
});
