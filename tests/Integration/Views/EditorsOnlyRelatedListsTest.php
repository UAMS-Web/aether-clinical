<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The hand-picked related location and area of expertise lists leave an "Editors Only" entry out.
 *
 * @command  vendor/bin/pest tests/Integration/Views/EditorsOnlyRelatedListsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }
});

/**
 * A public and an "Editors Only" related entry, as augmented arrays.
 *
 * @return list<array<string, mixed>>
 */
function editorsOnlyRelation(): array
{
    return [
        ['title' => 'Staff Place', 'slug' => 'staff-place', 'url' => '/staff-place', 'editors_only' => true],
        ['title' => 'Open Place', 'slug' => 'open-place', 'url' => '/open-place'],
    ];
}

it('leaves an Editors Only related entry out of the list', function (string $template, string $field, array $context): void {
    $html = (string) Antlers::parse($template, [...$context, $field => editorsOnlyRelation()], true);

    expect($html)->toContain('Open Place')
        ->and($html)->not->toContain('Staff Place')
        ->and($html)->not->toContain('staff-place');
})->with([
    'area page, related locations' => ['{{ partial:clinical_expertise/related }}', 'clinical_locations', []],
    'area page, related areas' => ['{{ partial:clinical_expertise/related }}', 'clinical_expertise_related', []],
    'area section, locations' => ['{{ partial:clinical_expertise/section }}', 'clinical_locations', ['section' => 'locations']],
    'area section, related areas' => ['{{ partial:clinical_expertise/section }}', 'clinical_expertise_related', ['section' => 'related']],
    'resource page, locations' => ['{{ partial:clinical_resources/related }}', 'clinical_locations', []],
    'resource page, areas' => ['{{ partial:clinical_resources/related }}', 'clinical_expertise', []],
    'location page, areas' => ['{{ partial:clinical_locations/show }}', 'expertise', []],
    'location page, related locations' => ['{{ partial:clinical_locations/show }}', 'related_locations', []],
    'provider profile, areas' => ['{{ partial:people/provider/profile }}', 'expertise', []],
    'provider profile, locations' => ['{{ partial:people/provider/profile }}', 'clinical_locations', []],
    'provider profile, primary location' => ['{{ partial:people/provider/primary_location }}', 'clinical_locations', []],
    'provider card, locations' => ['{{ partial:page_builder/components/fad_provider_card }}', 'clinical_locations', []],
]);

it('does not send the appointment link to a locations list that renders nothing', function (): void {
    $html = (string) Antlers::parse('{{ partial:clinical_expertise/appointment }}', [
        'clinical_locations' => [['title' => 'Staff Place', 'editors_only' => true]],
    ], true);

    expect($html)->toContain('Make an Appointment')
        ->and($html)->not->toContain('href="#locations"');
});
