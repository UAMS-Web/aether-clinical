<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\AppointmentContextResolver;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ClinicalTitleResolver;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\HealthTalkEpisodesResolver;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\MedicalOntologySuppressionResolver;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderLayerListingComputedValues;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderProfileBodyResolver;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderResourcesArchiveUrlResolver;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Registers the clinical computeds of the provider layer on the `people` collection.
 *
 * The person-name, publication, separation and searchability computeds stay with the people add-on,
 * which owns the collection. What this registers is what a person's linked locations, expertise,
 * conditions and services contribute: the aggregated brand organizations, regions, portal and
 * filter text, the clinical title and appointment facts the clinical lens renders, and the
 * eligibility flag the listings filter on.
 */
final readonly class ProviderLayerComputedsRegistrar
{
    /**
     * @param  ProviderLayerListingComputedValues  $listingComputed  Aggregates over the linked locations and ontology entries, and the eligibility flag.
     * @param  ClinicalTitleResolver  $clinicalTitleResolver  Patient-facing clinical title from the primary specialization term.
     * @param  AppointmentContextResolver  $appointmentContextResolver  Appointment CTA and primary-location facts for the clinical lens.
     * @param  ProviderProfileBodyResolver  $profileBodyResolver  Whether anything renders between the two appointment CTAs.
     * @param  ProviderResourcesArchiveUrlResolver  $resourcesArchiveUrlResolver  The provider-filtered clinical resources archive URL.
     * @param  MedicalOntologySuppressionResolver  $ontologySuppressionResolver  Whether a removal rule suppresses this provider's Areas of Expertise.
     * @param  HealthTalkEpisodesResolver  $healthTalkEpisodesResolver  The UAMS Health Talk episodes the provider is credited on.
     */
    public function __construct(
        private ProviderLayerListingComputedValues $listingComputed,
        private ClinicalTitleResolver $clinicalTitleResolver,
        private AppointmentContextResolver $appointmentContextResolver,
        private ProviderProfileBodyResolver $profileBodyResolver,
        private ProviderResourcesArchiveUrlResolver $resourcesArchiveUrlResolver,
        private MedicalOntologySuppressionResolver $ontologySuppressionResolver,
        private HealthTalkEpisodesResolver $healthTalkEpisodesResolver
    ) {}

    /**
     * Register the clinical provider computeds with Statamic.
     */
    public function register(): void
    {
        // Cache the injected services in locals for readable first-class-callable bindings
        $list = $this->listingComputed;
        $clinicalTitle = $this->clinicalTitleResolver;
        $appointmentContext = $this->appointmentContextResolver;
        $profileBody = $this->profileBodyResolver;
        $resourcesArchiveUrl = $this->resourcesArchiveUrlResolver;
        $ontologySuppression = $this->ontologySuppressionResolver;
        $healthTalkEpisodes = $this->healthTalkEpisodesResolver;

        // Register brand_organizations: the aggregated brand organizations of the linked locations
        Collection::computed(
            PeopleCollection::handle(),
            'brand_organizations',
            $list->computeBrandOrganizations(...)
        );

        // Register regions: the aggregated region terms of the linked locations
        Collection::computed(
            PeopleCollection::handle(),
            'regions',
            $list->computeRegions(...)
        );

        // Register portal: the patient portal term of the first linked location
        Collection::computed(
            PeopleCollection::handle(),
            'portal',
            $list->computePortal(...)
        );

        // Register asp_filter: the expertise, condition and service titles the directory filters on
        Collection::computed(
            PeopleCollection::handle(),
            'asp_filter',
            $list->computeAspFilter(...)
        );

        // Register clinical_title: the patient-facing title of the primary clinical specialization,
        // rendered by the Find-a-Doc provider card and shared with the SEO document title
        Collection::computed(
            PeopleCollection::handle(),
            'clinical_title',
            fn (Entry $entry): string => $clinicalTitle->resolve($entry)
        );

        // Register appointment_context: the facts the clinical lens's appointment CTA and Primary
        // Appointment Location block are keyed on (eligibility, published locations, the portal
        // inherited from the primary one, and the appointment line that portal implies)
        Collection::computed(
            PeopleCollection::handle(),
            'appointment_context',
            fn (Entry $entry): array => $appointmentContext->resolve($entry)
        );

        // Register provider_profile_body_rendered: whether any section renders between the clinical
        // lens's two appointment CTAs, which gates the foot-of-page repeat
        Collection::computed(
            PeopleCollection::handle(),
            'provider_profile_body_rendered',
            fn (Entry $entry): bool => $profileBody->resolve($entry)
        );

        // Register provider_resources_url: the clinical resources archive pre-filtered to this
        // provider, which is the lens's "more resources" destination
        Collection::computed(
            PeopleCollection::handle(),
            'provider_resources_url',
            fn (Entry $entry): string => $resourcesArchiveUrl->resolve($entry)
        );

        // Register hide_medical_ontology: whether an editor-configured removal rule suppresses this
        // provider's conditions, treatments and areas of expertise on the profile
        Collection::computed(
            PeopleCollection::handle(),
            'hide_medical_ontology',
            fn (Entry $entry): bool => $ontologySuppression->resolve($entry)
        );

        // Register health_talk_episodes: the UAMS Health Talk episodes the provider is credited on,
        // newest first, which the lens's podcast section lists
        Collection::computed(
            PeopleCollection::handle(),
            'health_talk_episodes',
            fn (Entry $entry): array => $healthTalkEpisodes->resolve($entry)
        );

        // Register the clinical provider profile eligibility flag: the index that
        // `clinical_provider_profile_eligible_query:is="true"` filters on, which the location
        // listeners and the scheduled job keep current
        Collection::computed(
            PeopleCollection::handle(),
            'clinical_provider_profile_eligible_query',
            $list->computeClinicalProviderProfileEligibleQuery(...)
        );
    }
}
