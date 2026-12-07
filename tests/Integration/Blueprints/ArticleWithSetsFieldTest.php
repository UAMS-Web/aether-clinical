<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| The Bard `content` field of the clinical `basic_page` blueprints resolves
|--------------------------------------------------------------------------
|
| `aether-shared` v0.7.0 removed `uamsweb_common.article_with_sets`; the page
| builder serves the field as `aether-page-builder::article_with_sets.article_with_sets`.
| Each blueprint below imports it by reference, so a reference that names a field no fieldset
| serves would leave the page without its `content` field. The test resolves the reference
| against the fieldsets this suite boots (the page builder's own, and the stand-in host
| fieldsets), so a reference to a removed field fails here instead of in a host.
|
| @command vendor/bin/pest tests/Integration/Blueprints/ArticleWithSetsFieldTest.php
*/

dataset('basic page blueprints', [
    'clinical_expertise' => ['collection-blueprints/clinical_expertise/basic_page.yaml'],
    'clinical_locations' => ['collection-blueprints/clinical_locations/basic_page.yaml'],
]);

it('imports a content field that a served fieldset defines', function (string $blueprint): void {
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array{handle?: string, field?: mixed}>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath($blueprint));

    $reference = null;
    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (($field['handle'] ?? null) === 'content' && is_string($field['field'] ?? null)) {
                    $reference = $field['field'];
                }
            }
        }
    }

    expect($reference)->toBeString();

    [$fieldsetHandle, $fieldHandle] = explode('.', (string) $reference, 2);
    $fieldset = Fieldset::find($fieldsetHandle);

    expect($fieldset)->not->toBeNull()
        ->and($fieldset?->field($fieldHandle))->not->toBeNull();
})->with('basic page blueprints');
