<?php

declare(strict_types=1);

// cspell:ignore HCFA (acronyms in the schema.org alternate names, reproduced as the site published them)

namespace UAMSWeb\Aether\Clinical\Mergers;

use UAMSWeb\Aether\Shared\Contracts\SchemaIdentifierMergerInterface;

/**
 * Merges CMS Specialty Code (classifications tab) into schema node.
 *
 * Adds identifier (PropertyValue) only.
 */
final class CmsSpecialtyCodeMerger implements SchemaIdentifierMergerInterface
{
    /**
     * {@inheritDoc}
     */
    public function sourceKey(): string
    {
        return 'cms_specialty_code';
    }

    /**
     * {@inheritDoc}
     */
    public function buildFragment(string $value): array
    {
        return [
            'identifier' => [
                '@type' => 'PropertyValue',
                'name' => 'CMS Specialty Code',
                'alternateName' => [
                    'Centers for Medicare & Medicaid Services Specialty Code',
                    'Centers for Medicare and Medicaid Services Specialty Code',
                    'HCFA Specialty Code',
                    'Health Care Financing Administration Specialty Code',
                    'Medicare Specialty Code',
                ],
                'value' => $value,
            ],
        ];
    }
}
