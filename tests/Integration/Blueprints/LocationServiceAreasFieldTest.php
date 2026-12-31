<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Statamic\Facades\Antlers;
use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| The location's stored service-area list (UAMS-Web/aether-clinical#232)
|--------------------------------------------------------------------------
|
| One `service_areas` grid on the `location` blueprint feeds the profile's "Serves" section, and
| is the handle the structured data and the Business Profile sync read. The tests pin the handle,
| the three columns, the 20-place limit, the condition that shows the field for a mobile unit only, and the profile
| section with and without entries.
|
| @command vendor/bin/pest tests/Integration/Blueprints/LocationServiceAreasFieldTest.php
*/

/**
 * The `service_areas` field config as the location blueprint declares it.
 *
 * @return array<string, mixed>
 */
function locationServiceAreasField(): array
{
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array{handle?: string, field?: array<string, mixed>}>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    /** @var list<array<string, mixed>> $found */
    $found = [];

    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (($field['handle'] ?? null) === 'service_areas' && isset($field['field'])) {
                    $found[] = $field['field'];
                }
            }
        }
    }

    expect($found)->toHaveCount(1);

    return $found[0];
}

it('declares one grid field under the handle the sync and the structured data read', function (): void {
    expect(locationServiceAreasField())
        ->toHaveKey('type', 'clinical_service_areas')
        ->toHaveKey('max_rows', 20)
        ->toHaveKey('localizable', false);
});

it('gives each row a required name, a place ID and the date the ID was checked', function (): void {
    $rowFields = locationServiceAreasField()['fields'] ?? null;
    $columns = [];

    if (! \is_array($rowFields)) {
        throw new RuntimeException('The service_areas grid declares no row fields.');
    }

    foreach ($rowFields as $column) {
        if (! \is_array($column) || ! \is_string($column['handle'] ?? null)) {
            throw new RuntimeException('A service_areas row field has no handle.');
        }

        $columns[$column['handle']] = $column['field'] ?? [];
    }

    expect(array_keys($columns))->toBe(['name', 'place_id', 'place_id_checked'])
        ->and($columns['name'])->toHaveKey('type', 'text')->toHaveKey('validate', ['required'])
        ->and($columns['place_id'])->toHaveKey('type', 'text')->not->toHaveKey('validate')
        ->and($columns['place_id_checked'])->toHaveKey('type', 'date')->not->toHaveKey('validate');
});

it('shows the field only for a mobile unit or an in-home service', function (): void {
    // The editor holds each term with its taxonomy prefix, and the stored value is the slug alone
    expect(locationServiceAreasField()['if'])->toBe(['location_types' => 'contains_any mobile-unit, in-home-care, location_types::mobile-unit, location_types::in-home-care']);
});

it('refuses a twenty-first service area and accepts twenty', function (): void {
    $rules = locationServiceAreasField()['validate'];

    $twenty = array_map(fn (int $n): array => ['name' => "Place {$n}"], range(1, 20));
    $twentyOne = [...$twenty, ['name' => 'Place 21']];

    expect(Validator::make(['service_areas' => $twenty], ['service_areas' => $rules])->passes())->toBeTrue()
        ->and(Validator::make(['service_areas' => $twentyOne], ['service_areas' => $rules])->passes())->toBeFalse();
});

/**
 * The profile details partial rendered for one location's data, reduced to the Serves section.
 *
 * @param  array<string, mixed>  $data
 */
function renderServesSection(array $data): string
{
    $source = (string) file_get_contents(servedResourcePath('views/clinical_locations/_profile_details.antlers.html'));

    // Cut the section out by its landmark comments, so the test needs no other tag the partial calls
    $start = strpos($source, '{{ if service_areas }}');
    $end = strpos($source, '{{# Parking and directions');

    expect($start)->not->toBeFalse()->and($end)->not->toBeFalse();

    return trim((string) Antlers::parse(substr($source, (int) $start, (int) $end - (int) $start), $data));
}

it('renders the service areas in the order entered, escaping each and never printing a place ID', function (): void {
    $html = renderServesSection(['service_areas' => [
        ['name' => 'Pulaski County', 'place_id' => 'ChIJ-pulaski', 'place_id_checked' => '2026-12-01'],
        ['name' => '  Conway  ', 'place_id' => null, 'place_id_checked' => null],
        ['name' => '<b>72201</b>'],
    ]]);

    $first = strpos($html, 'Pulaski County');
    $second = strpos($html, 'Conway');

    expect($html)
        ->toContain('<h2 data-jump-link="Serves">Serves</h2>')
        ->toContain('<li>Pulaski County</li>')
        ->toContain('<li>Conway</li>')
        ->not->toContain('<b>72201</b>')
        ->not->toContain('ChIJ-pulaski')
        ->not->toContain('2026-12-01')
        ->and($first !== false && $second !== false && $first < $second)->toBeTrue()
        ->and(substr_count($html, '<li>'))->toBe(3);
});

it('renders nothing for a location with no service areas', function (): void {
    expect(renderServesSection(['service_areas' => []]))->toBe('')
        ->and(renderServesSection([]))->toBe('');
});

it('still renders a plain text entry stored before the grid, beside grid rows', function (): void {
    $html = renderServesSection(['service_areas' => ['Pulaski County', '  Conway  ', ['name' => 'Saline County', 'place_id' => 'ChIJ-saline']]]);

    expect($html)
        ->toContain('<li>Pulaski County</li>')
        ->toContain('<li>Conway</li>')
        ->toContain('<li>Saline County</li>')
        ->not->toContain('ChIJ-saline')
        ->and(substr_count($html, '<li>'))->toBe(3);
});

it('skips a row with no name', function (): void {
    $html = renderServesSection(['service_areas' => [['name' => '', 'place_id' => 'ChIJ-orphan'], ['name' => 'Conway']]]);

    expect(substr_count($html, '<li>'))->toBe(1)
        ->and($html)->not->toContain('ChIJ-orphan');
});
