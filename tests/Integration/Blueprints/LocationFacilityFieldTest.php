<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| The location's containing facility picker (UAMS-Web/aether-clinical#282)
|--------------------------------------------------------------------------
|
| The `facility` field filters the `facilities` collection to the kinds of facility a location
| can sit in: a building, a building division, or a building complex. The scopes are the host's,
| so the test pins the handles the fieldset names, and the instructions an editor reads.
|
| @command vendor/bin/pest tests/Integration/Blueprints/LocationFacilityFieldTest.php
*/

it('offers buildings, building divisions and building complexes', function (): void {
    $field = Fieldset::find('aether-clinical::uamsweb_common_fad')?->field('facility');

    expect($field?->get('query_scopes'))->toBe([
        'entries_by_blueprint_building',
        'entries_by_blueprint_building_division',
        'entries_by_blueprint_building_complex',
    ]);
});

it('tells the editor a building complex can be chosen', function (): void {
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array{handle?: string, config?: array{instructions?: string}}>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $overrides = [];

    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (($field['handle'] ?? null) === 'facility') {
                    $overrides[] = $field['config']['instructions'] ?? '';
                }
            }
        }
    }

    $shared = Fieldset::find('aether-clinical::uamsweb_common_fad')?->field('facility')?->get('instructions');

    expect($overrides)->toHaveCount(1)
        ->and($overrides[0])->toContain('building complex')
        ->and($shared)->toContain('building complex');
});
