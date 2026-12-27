<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/*
|--------------------------------------------------------------------------
| The locations a location's editor relates it to (UAMS-Web/uams-statamic#94)
|--------------------------------------------------------------------------
|
| The location profile lists the locations chosen in `related_locations`, in title order. The relation
| runs in one direction, and a location with none chosen shows no list.
|
| @command vendor/bin/pest tests/Integration/Views/LocationRelatedLocationsTest.php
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
 * The location profile, rendered with the given related locations.
 *
 * @param  list<array<string, mixed>>  $related
 */
function renderRelatedLocations(array $related): string
{
    return (string) Antlers::parse('{{ partial:clinical_locations/show }}', ['title' => 'Heart Clinic', 'related_locations' => $related], true);
}

it('offers other locations on the Related Items tab, and leaves the location itself out', function (): void {
    /** @var array{tabs: array{relationships: array{sections: list<array{fields: list<array{handle: string, field: mixed}>}>}}} $blueprint */
    $blueprint = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $fields = array_merge(...array_column($blueprint['tabs']['relationships']['sections'], 'fields'));
    $field = array_column($fields, 'field', 'handle')['related_locations'] ?? null;

    expect($field)->toMatchArray([
        'type' => 'entries',
        'collections' => ['clinical_locations'],
        'query_scopes' => ['exclude_self'],
        'create' => false,
    ])->not->toHaveKey('validate');
});

it('lists the chosen locations in title order', function (): void {
    $html = renderRelatedLocations([
        ['title' => 'Vulcan Clinic', 'url' => '/locations/vulcan-clinic'],
        ['title' => 'Andorian Clinic', 'url' => '/locations/andorian-clinic'],
    ]);

    expect($html)->toContain('location-related')
        ->toContain('/locations/vulcan-clinic')
        ->and(strpos($html, 'Andorian Clinic'))->toBeLessThan(strpos($html, 'Vulcan Clinic'));
});

it('shows no related block when no location is chosen, or only an Editors Only one', function (array $related): void {
    /** @var list<array<string, mixed>> $related */
    expect(renderRelatedLocations($related))->not->toContain('location-related');
})->with([
    'none chosen' => [[]],
    'only an Editors Only location' => [[['title' => 'Staff Clinic', 'url' => '/locations/staff-clinic', 'editors_only' => true]]],
]);

it('leaves the chosen location unchanged', function (): void {
    /** @var Collection $locations */
    $locations = CollectionFacade::make('clinical_locations');
    $locations->title('Clinical Locations');
    $locations->save();

    // The chosen location, saved first
    $chosen = mustBe(StatamicEntry::class, Entry::make(), 'the chosen location');
    $chosen->id('related-sister-clinic');
    $chosen->collection('clinical_locations');
    $chosen->slug('sister-clinic');
    $chosen->data(['title' => 'Sister Clinic']);
    $chosen->save();

    // The location that chooses it
    $location = mustBe(StatamicEntry::class, Entry::make(), 'the location');
    $location->id('related-heart-clinic');
    $location->collection('clinical_locations');
    $location->slug('heart-clinic');
    $location->data(['title' => 'Heart Clinic', 'related_locations' => ['related-sister-clinic']]);
    $location->save();

    $stored = mustBe(StatamicEntry::class, Entry::find('related-sister-clinic'), 'the stored chosen location');
    $choosing = mustBe(StatamicEntry::class, Entry::find('related-heart-clinic'), 'the stored location');

    expect($choosing->get('related_locations'))->toBe(['related-sister-clinic'])
        ->and($stored->get('related_locations'))->toBeNull();
});
