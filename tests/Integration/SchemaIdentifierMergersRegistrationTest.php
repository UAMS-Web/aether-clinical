<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Mergers\CmsSpecialtyCodeMerger;
use UAMSWeb\Aether\Clinical\Mergers\HealthCareProviderTaxonomyCodeMerger;
use UAMSWeb\Aether\Schema\Mergers\IdentifierMergerRegistry;
use UAMSWeb\Aether\Schema\Mergers\NpiMerger;

/**
 * The clinical identifier mergers, registered with the `aether-schema` registry from the service provider's
 * `boot()` so a schema node carries a CMS Specialty Code and a Health Care Provider Taxonomy Code
 * (UAMS-Web/aether-clinical#166).
 *
 * @command  vendor/bin/pest tests/Integration/SchemaIdentifierMergersRegistrationTest.php
 */

/**
 * The classes of every merger the registry holds, as it resolves them.
 *
 * @return list<class-string>
 */
function registeredMergerClasses(): array
{
    return array_map(
        static fn (object $merger): string => $merger::class,
        app(IdentifierMergerRegistry::class)->all(),
    );
}

it('returns both clinical mergers from the registry', function (): void {
    expect(registeredMergerClasses())
        ->toContain(CmsSpecialtyCodeMerger::class)
        ->toContain(HealthCareProviderTaxonomyCodeMerger::class);
});

it('registers each clinical merger once', function (): void {
    $classes = registeredMergerClasses();

    expect(array_count_values($classes)[CmsSpecialtyCodeMerger::class])->toBe(1)
        ->and(array_count_values($classes)[HealthCareProviderTaxonomyCodeMerger::class])->toBe(1);
});

it('keeps the mergers the schema add-on registers itself', function (): void {
    // The add-on's own NPI merger is still there beside the clinical ones
    expect(registeredMergerClasses())->toContain(NpiMerger::class);
});
