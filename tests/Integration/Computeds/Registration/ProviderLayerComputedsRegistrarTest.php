<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use Statamic\Stache\Repositories\CollectionRepository;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ProviderLayerComputedsRegistrar;
use UAMSWeb\Aether\People\Support\PeopleCollection;

covers(ProviderLayerComputedsRegistrar::class);

/**
 * The provider-layer registrar adds each of its eleven computed values to the people collection
 * (UAMS-Web/aether-clinical#95).
 *
 * The collection repository is emptied of computed callbacks first, so only what this
 * registrar adds is read back.
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Registration/ProviderLayerComputedsRegistrarTest.php
 */
it('registers the eleven provider-layer computeds on the people collection, in order', function (): void {
    $repository = mustBe(CollectionRepository::class, Collection::getFacadeRoot(), 'the collection repository');
    $callbacks = new ReflectionProperty($repository, 'computedFieldCallbacks');
    $callbacks->setValue($repository, []);

    app(ProviderLayerComputedsRegistrar::class)->register();

    $people = PeopleCollection::handle();
    expect(array_keys(mustBeArray($callbacks->getValue($repository), 'the computed callbacks')))->toBe(array_map(
        fn (string $handle): string => "{$people}.{$handle}",
        [
            'brand_organizations',
            'regions',
            'portal',
            'asp_filter',
            'clinical_title',
            'appointment_context',
            'provider_profile_body_rendered',
            'provider_resources_url',
            'hide_medical_ontology',
            'health_talk_episodes',
            'clinical_provider_profile_eligible_query',
        ],
    ));
});
