<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * Conditions and treatments hold the MedlinePlus code type and code WordPress holds, under the
 * same handles, for the importer to write and the page to read (UAMS-Web/aether-clinical#648).
 *
 * @command  vendor/bin/pest tests/Integration/Blueprints/MedlineCodeFieldsTest.php
 */
it('offers the MedlinePlus code type, off by default, and the code', function (string $blueprint): void {
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array<string, mixed>>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath("collection-blueprints/{$blueprint}.yaml"));

    $fields = [];
    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (is_string($field['handle'] ?? null)) {
                    $fields[$field['handle']] = $field['field'] ?? null;
                }
            }
        }
    }

    expect(data_get($fields, 'medline_code_type.default'))->toBe('none')
        ->and(array_keys((array) data_get($fields, 'medline_code_type.options')))->toBe(['none', 'icd', 'ndc', 'lonic'])
        ->and(data_get($fields, 'medline_code_id.type'))->toBe('text');
})->with(['clinical_conditions/clinical_condition', 'clinical_services/clinical_service']);
