<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| The page builder import of the clinical blueprints resolves
|--------------------------------------------------------------------------
|
| Five blueprints pull the page builder in with `import: aether-page-builder::page_builder`
| (UAMS-Web/aether-clinical#162,
| UAMS-Web/aether-clinical#279). An import of a fieldset no add-on serves would leave the
| page without its page builder, and nothing else in the suite resolves it. The test reads
| the import handle out of each blueprint and resolves it against the fieldsets this suite
| boots, so a renamed or removed fieldset fails here instead of in a host.
|
| @command vendor/bin/pest tests/Integration/Blueprints/PageBuilderImportTest.php
*/

dataset('page builder blueprints', [
    'clinical_expertise' => ['collection-blueprints/clinical_expertise/clinical_expertise.yaml'],
    'clinical_expertise landing page' => ['collection-blueprints/clinical_expertise/landing_page.yaml'],
    'clinical_locations landing page' => ['collection-blueprints/clinical_locations/landing_page.yaml'],
    'clinical_conditions' => ['collection-blueprints/clinical_conditions/clinical_condition.yaml'],
    'clinical_services' => ['collection-blueprints/clinical_services/clinical_service.yaml'],
]);

/**
 * The fieldset handles a blueprint file imports from the page builder add-on.
 *
 * @return list<string>
 */
function pageBuilderImports(string $blueprint): array
{
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array{import?: string}>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath($blueprint));

    $imports = [];

    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (str_starts_with($field['import'] ?? '', 'aether-page-builder::')) {
                    $imports[] = $field['import'];
                }
            }
        }
    }

    return $imports;
}

it('imports the page builder fieldset by a handle a served fieldset defines', function (string $blueprint): void {
    $imports = pageBuilderImports($blueprint);

    expect($imports)->toBe(['aether-page-builder::page_builder']);

    $fieldset = Fieldset::find($imports[0]);

    expect($fieldset)->not->toBeNull()
        ->and($fieldset?->field('page_builder')?->type())->toBe('aether_page_builder');
})->with('page builder blueprints');

it('does not resolve an import of a fieldset the page builder does not serve', function (): void {
    expect(Fieldset::find('aether-page-builder::not_a_fieldset'))->toBeNull();
});
