<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| The location's coterminous building picker (UAMS-Web/aether-clinical#341)
|--------------------------------------------------------------------------
|
| A standalone location can name the building entry that is the same place. The field offers only
| buildings, appears only while the location is not contained within a larger facility, follows the
| same parent-override condition as `facility`, and explains the word "coterminous" to the editor.
|
| @command vendor/bin/pest tests/Integration/Blueprints/LocationCoterminousFacilityFieldTest.php
*/

/**
 * The configuration of one field of the location blueprint, by handle.
 *
 * @return array<string, mixed>
 */
function locationBlueprintFieldConfig(string $handle): array
{
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array{handle?: string, field?: array<string, mixed>, config?: array<string, mixed>}>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $found = [];

    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (($field['handle'] ?? null) === $handle) {
                    $found[] = (is_array($field['field'] ?? null) ? $field['field'] : []) + ($field['config'] ?? []);
                }
            }
        }
    }

    expect($found)->toHaveCount(1);

    return $found[0];
}

/**
 * The display conditions of one field of the location blueprint.
 *
 * @return array<string, string>
 */
function locationBlueprintFieldConditions(string $handle): array
{
    /** @var array<string, string> $conditions */
    $conditions = locationBlueprintFieldConfig($handle)['if'];

    return $conditions;
}

it('offers one building from points_of_interest and nothing else', function (): void {
    $field = locationBlueprintFieldConfig('coterminous_facility');

    expect($field['type'])->toBe('entries')
        ->and($field['collections'])->toBe(['points_of_interest'])
        ->and($field['query_scopes'])->toBe(['entries_by_blueprint_building'])
        ->and($field['max_items'])->toBe(1)
        ->and($field['create'])->toBeFalse();
});

it('shows the field only while the location is standalone and owns the facility group', function (): void {
    $conditions = locationBlueprintFieldConditions('coterminous_facility');
    $facility = locationBlueprintFieldConditions('facility');

    expect($conditions['facility_query'])->toBe('not true')
        ->and($facility['facility_query'])->toBe('equals true')
        ->and($conditions['parent_address_override_query'])->toBe($facility['parent_address_override_query'])
        ->and($conditions['parent_address_override_query'])->toBe('custom parentOverride:facility');
});

it('labels the field Coterminous Building and explains the word', function (): void {
    $field = locationBlueprintFieldConfig('coterminous_facility');

    expect($field['display'])->toBe('Coterminous Building')
        ->and($field['instructions'])->toContain('Coterminous means')
        ->and($field['instructions'])->toContain('same place')
        ->and($field['instructions'])->toContain('whole building');
});
