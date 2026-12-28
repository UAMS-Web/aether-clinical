<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\LabeledValue;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The provider directory can be narrowed to providers accepting new patients
 * (UAMS-Web/uams-statamic#81).
 *
 * The site's filter script matches the control's value against the card's attribute of the same
 * name, so these tests read both sides of that match. The script's own tests are the site's.
 *
 * @command  vendor/bin/pest tests/Integration/Views/AcceptingPatientsFilterTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render a provider card as the directory or the Providers block does.
 *
 * @param  string  $arguments  The facet arguments, as written in a template.
 * @param  array<string, mixed>  $provider  The provider's fields.
 * @return string The rendered card.
 */
function acceptingPatientsCard(string $arguments, array $provider): string
{
    return (string) Antlers::parse(
        '{{ partial:page_builder/components/fad_provider_card '.$arguments.' }}',
        ['url' => '/people/leonard-mccoy', 'clinical_locations' => [], ...$provider],
        true,
    );
}

it('marks a card only when the provider answered Yes', function (array $provider, string $expected): void {
    /** @var array<string, mixed> $provider */
    $html = acceptingPatientsCard('fad_facet="true" fad_directory="true"', $provider);

    expect($html)->toContain(' data-accepting_patients="'.$expected.'"');
})->with([
    // The shape a Yes or No field gives a template on a site
    'yes' => [['accepting_patients_query' => new LabeledValue(true, 'Yes')], 'yes'],
    'no' => [['accepting_patients_query' => new LabeledValue(false, 'No')], ''],
    'an empty answer' => [['accepting_patients_query' => new LabeledValue(null, null)], ''],
    'no answer' => [[], ''],
]);

it('keeps the primary care answer apart from the new patients answer', function (): void {
    $html = acceptingPatientsCard('fad_facet="true" fad_directory="true"', [
        'primary_care_query' => new LabeledValue(true, 'Yes'),
        'accepting_patients_query' => new LabeledValue(false, 'No'),
    ]);

    expect($html)->toContain(' data-primary_care="yes"')
        ->and($html)->toContain(' data-accepting_patients=""');
});

it('leaves the value off a card in the Providers block, whose filter has no such control', function (): void {
    $html = acceptingPatientsCard('fad_facet="true"', ['accepting_patients_query' => new LabeledValue(true, 'Yes')]);

    expect($html)->toContain('data-fad-card')
        ->and($html)->not->toContain('data-accepting_patients');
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

    preg_match('/<select id="provider_directory_accepting_patients"[^>]*>.*?<\/select>/s', $html, $select);
    preg_match_all('/<option value="([^"]*)">([^<]*)<\/option>/', $select[0] ?? '', $options);

    expect($select[0] ?? '')->toContain('data-fad-facet="accepting_patients"')
        ->and($select[0] ?? '')->toContain('x-model="filters.accepting_patients"')
        ->and(array_combine($options[1], $options[2]))->toBe(['' => 'Any New Patient Status', 'yes' => 'Accepting new patients'])
        ->and($html)->toContain('for="provider_directory_accepting_patients"');
});
