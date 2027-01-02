<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderResourcesArchiveUrlResolver;

/**
 * Registers what the condition and treatment pages read beside their own fields
 * (UAMS-Web/aether-clinical#645).
 */
final readonly class ConditionTreatmentComputedsRegistrar
{
    /**
     * @param  ProviderResourcesArchiveUrlResolver  $resourcesArchiveUrlResolver  Builds the filtered resources list address.
     */
    public function __construct(
        private ProviderResourcesArchiveUrlResolver $resourcesArchiveUrlResolver = new ProviderResourcesArchiveUrlResolver
    ) {}

    /**
     * Register `entry_resources_url` on both collections.
     */
    public function register(): void
    {
        $resourcesArchiveUrl = $this->resourcesArchiveUrlResolver;

        Collection::computed(
            'clinical_conditions',
            'entry_resources_url',
            fn (Entry $entry, mixed $_stored): string => $resourcesArchiveUrl->resolveForCondition($entry)
        );

        Collection::computed(
            'clinical_services',
            'entry_resources_url',
            fn (Entry $entry, mixed $_stored): string => $resourcesArchiveUrl->resolveForTreatment($entry)
        );
    }
}
