<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseComputedFieldsService;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ExpertiseHealthTalkEpisodesResolver;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderResourcesArchiveUrlResolver;

/**
 * Registers `clinical_expertise` collection computeds for the AoE subsite chrome
 * (UAMS-Web/uams-statamic-archive#1057), resolved by {@see ClinicalExpertiseComputedFieldsService}. Applies to
 * every entry in the collection (AoE entries and their content-page descendants),
 * so a descendant inherits its nearest-expertise-ancestor's primary nav.
 */
final readonly class ClinicalExpertiseCollectionComputedsRegistrar
{
    /**
     * @param  ClinicalExpertiseComputedFieldsService  $clinicalExpertiseComputedFields  Resolves the nearest-expertise-ancestor and the AoE section nav.
     * @param  ExpertiseHealthTalkEpisodesResolver  $healthTalkEpisodesResolver  The UAMS Health Talk episodes linked to the area.
     */
    public function __construct(
        private ClinicalExpertiseComputedFieldsService $clinicalExpertiseComputedFields,
        private ExpertiseHealthTalkEpisodesResolver $healthTalkEpisodesResolver,
        private ProviderResourcesArchiveUrlResolver $resourcesArchiveUrlResolver = new ProviderResourcesArchiveUrlResolver
    ) {}

    /**
     * Register the AoE subsite and podcast computeds.
     */
    public function register(): void
    {
        // Alias the injected services for shorter computed callbacks.
        $expertise = $this->clinicalExpertiseComputedFields;
        $healthTalkEpisodes = $this->healthTalkEpisodesResolver;

        $resourcesArchiveUrl = $this->resourcesArchiveUrlResolver;

        // The resources list filtered to this area, where its resources block sends a reader on a
        // site with no section pages
        Collection::computed(
            'clinical_expertise',
            'area_resources_url',
            fn (Entry $entry, mixed $_stored): string => $resourcesArchiveUrl->resolveForArea($entry)
        );

        // Whether the page is within an AoE subsite. The nav templates gate the
        // AoE-vs-global primary nav on this so an AoE page never runs the pages
        // subsection scoping (which fatals TreeBuilder on a non-pages URI).
        Collection::computed(
            'clinical_expertise',
            'is_within_aoe',
            fn (Entry $entry, mixed $_stored): bool => $expertise->isWithinExpertiseSubsite($entry)
        );

        // The AoE primary-nav links (Overview + one per populated section) for the
        // entry's nearest expertise ancestor; empty outside any AoE subsite.
        Collection::computed(
            'clinical_expertise',
            'aoe_section_nav',
            fn (Entry $entry, mixed $_stored): array => $expertise->resolveSectionNav($entry)
        );

        // The UAMS Health Talk episodes linked to the area, newest first, which the
        // page's podcast section lists (UAMS-Web/aether-clinical#487).
        Collection::computed(
            'clinical_expertise',
            'health_talk_episodes',
            fn (Entry $entry, mixed $_stored): array => $healthTalkEpisodes->resolve($entry)
        );
    }
}
