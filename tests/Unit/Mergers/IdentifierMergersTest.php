<?php

declare(strict_types=1);

// cspell:ignore HCFA HPTC (acronyms in the schema.org alternate names, reproduced as the site published them)

use UAMSWeb\Aether\Clinical\Mergers\CmsSpecialtyCodeMerger;
use UAMSWeb\Aether\Clinical\Mergers\HealthCareProviderTaxonomyCodeMerger;
use UAMSWeb\Aether\Shared\Contracts\SchemaIdentifierMergerInterface;

/**
 * The schema identifier mergers that turn a classification value into a `PropertyValue` identifier.
 *
 * @command  vendor/bin/pest tests/Unit/Mergers/IdentifierMergersTest.php
 */
dataset('identifier mergers', fn (): array => [
    'CMS Specialty Code' => [
        CmsSpecialtyCodeMerger::class,
        'cms_specialty_code',
        'CMS Specialty Code',
        [
            'Centers for Medicare & Medicaid Services Specialty Code',
            'Centers for Medicare and Medicaid Services Specialty Code',
            'HCFA Specialty Code',
            'Health Care Financing Administration Specialty Code',
            'Medicare Specialty Code',
        ],
    ],
    'Healthcare Provider Taxonomy Code' => [
        HealthCareProviderTaxonomyCodeMerger::class,
        'health_care_provider_taxonomy_code',
        'Healthcare Provider Taxonomy Code',
        [
            'HPTC code',
            'HPTC taxonomy code',
            'HPTC taxonomy',
            'HPTC',
            'Health Care Provider Taxonomy code',
            'Health Care Provider Taxonomy',
            'Healthcare Provider Taxonomy',
            'NUCC code',
            'NUCC taxonomy code',
            'NUCC taxonomy',
            'NUCC',
            'National Uniform Claim Committee code',
            'National Uniform Claim Committee taxonomy code',
        ],
    ],
]);

it('implements the shared merger contract and names the field it reads', function (string $class, string $key): void {
    // Build the merger
    /** @var SchemaIdentifierMergerInterface $merger */
    $merger = new $class;

    // Expect the shared contract and the replicator field handle
    expect(is_subclass_of($class, SchemaIdentifierMergerInterface::class))->toBeTrue()
        ->and($merger->sourceKey())->toBe($key);
})->with('identifier mergers');

it('builds one PropertyValue identifier carrying the value and nothing else', function (string $class, string $key, string $name, array $alternateNames): void {
    // Build the fragment for a value
    /** @var SchemaIdentifierMergerInterface $merger */
    $merger = new $class;
    $fragment = $merger->buildFragment('207Q00000X');

    // Expect the identifier alone, with the name, every alternate name in order, and the value as given
    expect($fragment)->toBe([
        'identifier' => [
            '@type' => 'PropertyValue',
            'name' => $name,
            'alternateName' => $alternateNames,
            'value' => '207Q00000X',
        ],
    ]);
})->with('identifier mergers');
