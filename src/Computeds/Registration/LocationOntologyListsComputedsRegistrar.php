<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\Computeds\Ontology\LocationOntologyLists;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\MedicalOntologySuppressionResolver;

/**
 * Registers `listed_conditions` and `listed_treatments` on `clinical_locations`: the conditions and
 * treatments a location's page lists (UAMS-Web/aether-clinical#643). Also registers
 * `hide_medical_ontology` there, which the page reads to leave out its areas of expertise; the
 * provider's computed of that name is registered by {@see ProviderLayerComputedsRegistrar}.
 */
final readonly class LocationOntologyListsComputedsRegistrar
{
    /**
     * @param  LocationOntologyLists  $lists  Reads a location's lists.
     * @param  MedicalOntologySuppressionResolver  $suppression  Whether a removal rule matches a location.
     */
    public function __construct(
        private LocationOntologyLists $lists,
        private MedicalOntologySuppressionResolver $suppression
    ) {}

    /**
     * Register both lists and the flag.
     */
    public function register(): void
    {
        Collection::computed('clinical_locations', 'listed_conditions', $this->lists->conditions(...));
        Collection::computed('clinical_locations', 'listed_treatments', $this->lists->treatments(...));
        Collection::computed('clinical_locations', 'hide_medical_ontology', $this->suppression->resolveForLocation(...));
    }
}
