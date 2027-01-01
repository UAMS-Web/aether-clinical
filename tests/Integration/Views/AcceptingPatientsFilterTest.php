<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The provider directory can be narrowed to providers accepting new patients
 * (UAMS-Web/uams-statamic#81).
 *
 * The list's matching is `ClinicalProvidersListTest`'s; this reads the control.
 *
 * @command  vendor/bin/pest tests/Integration/Views/AcceptingPatientsFilterTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

it('offers the filter in the provider directory, off until a reader sets it', function (): void {
    foreach (['clinical_expertise', 'clinical_locations'] as $handle) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->save();
    }

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }

    $html = (string) Antlers::parse('{{ partial:people/provider/directory_filters }}', [], true);

    expect($html)->toContain('<input type="checkbox" class="form-check-input" id="provider_directory_accepting_patients" name="accepting_patients" value="yes">')
        ->and($html)->toContain('Accepting new patients (0)')
        ->and($html)->toContain('for="provider_directory_accepting_patients"');
});
