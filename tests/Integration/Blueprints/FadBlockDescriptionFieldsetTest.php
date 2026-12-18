<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| UAMS-Web/aether-clinical#251 and #252: the Find-a-Doc block descriptions are optional
|--------------------------------------------------------------------------
|
| A block with no description is valid, so no fieldset validates `block_description` as
| required. `block_heading` stays required, which is the control that shows the reader below can
| see a `required` rule when one is there.
|
| @command vendor/bin/pest tests/Integration/Blueprints/FadBlockDescriptionFieldsetTest.php
*/

it('does not require the block description on the Providers, Locations, Areas of Expertise and Clinical Resources blocks', function (string $fieldset): void {
    /** @var array{fields: list<array{handle: string, config?: array{validate?: list<string>}}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath("fieldsets/{$fieldset}.yaml"));

    $rules = [];
    foreach ($parsed['fields'] as $field) {
        $rules[$field['handle']] = $field['config']['validate'] ?? [];
    }

    expect($rules)->toHaveKey('block_description')
        ->and($rules['block_description'])->not->toContain('required')
        ->and($rules['block_heading'])->toContain('required');
})->with([
    'providers' => ['uamsweb_block_fad_providers'],
    'locations' => ['uamsweb_block_fad_locations'],
    'expertise' => ['uamsweb_block_fad_expertise'],
    'clinical resources' => ['uamsweb_block_fad_clinical_resources'],
]);
