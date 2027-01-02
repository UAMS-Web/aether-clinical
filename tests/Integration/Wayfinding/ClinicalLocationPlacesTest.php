<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Path;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceSources;
use UAMSWeb\Aether\CampusWayfinding\Places\SuppliedPlace;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalLocationsStructureComputedsRegistrar;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\Clinical\Wayfinding\ClinicalLocationPlaces;

covers(ClinicalLocationPlaces::class, ServiceProvider::class);

/**
 * The places the clinical locations supply to campus wayfinding (UAMS-Web/aether-clinical#340).
 *
 * Real persisted entries, because the point is the result of the location walk. Inheriting children
 * are covered by `LocationInheritedAddressServiceTest`, which can build the parent tree.
 *
 * @command  vendor/bin/pest tests/Integration/Wayfinding/ClinicalLocationPlacesTest.php
 */
beforeEach(function (): void {
    // Keep the Stache out of the shared fixtures directory, one directory per test
    $root = storage_path('framework/testing/stache/'.uniqid('places-', true).'/dev-null');
    Stache::stores()->each(function (Store $store) use ($root): void {
        $store->directory(Path::tidy($root.'/'.$store->key()));
    });
    Stache::clear();

    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
    ]);

    $locations = CollectionFacade::make('clinical_locations');
    $locations->title('Clinical Locations');
    $locations->routes('/locations/{slug}');
    $locations->save();

    $points = CollectionFacade::make('points_of_interest');
    $points->title('Points of Interest');
    $points->save();

    // The campus add-on's building blueprint, which a linked building must carry
    /** @var Statamic\Fields\Blueprint $building */
    $building = Blueprint::make('building');
    /** @var Statamic\Fields\Blueprint $building */
    $building = $building->setNamespace('collections.points_of_interest');
    /** @var Statamic\Fields\Blueprint $building */
    $building = $building->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text']],
        ['handle' => 'map', 'field' => ['type' => 'text']],
    ]]]]]]);
    $building->save();

    // The structure computeds, which carry `is_mobile_unit`
    app(ClinicalLocationsStructureComputedsRegistrar::class)->register();
});

/**
 * Persist one entry and return its id.
 *
 * @param  array<string, mixed>  $data
 */
function placesEntry(string $collection, string $id, array $data = [], bool $published = true): string
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data + ['title' => ucfirst($id)]);
    $entry->saveQuietly();

    return $id;
}

/**
 * The places keyed by id.
 *
 * @return array<string, array{id: string, title: string, url: string|null, lat: float|null, lng: float|null, coterminousBuilding: string|null, keywords: list<string>}>
 */
function suppliedPlaces(): array
{
    $keyed = [];

    foreach (app(ClinicalLocationPlaces::class)->places() as $place) {
        $keyed[$place['id']] = $place;
    }

    return $keyed;
}

it('lists published locations with their name and address, and leaves unpublished ones out', function (): void {
    placesEntry('clinical_locations', 'heart', ['title' => 'Heart Clinic']);
    placesEntry('clinical_locations', 'draft', [], false);

    $places = suppliedPlaces();

    expect(array_keys($places))->toBe(['heart'])
        ->and($places['heart']['title'])->toBe('Heart Clinic')
        ->and($places['heart']['url'])->toBe('/locations/heart');
});

it('leaves out an Editors Only location and one with no name', function (): void {
    placesEntry('clinical_locations', 'staff', ['editors_only' => true]);
    placesEntry('clinical_locations', 'nameless', ['title' => '  ']);
    placesEntry('clinical_locations', 'open');

    expect(array_keys(suppliedPlaces()))->toBe(['open']);
});

it('gives a standalone location its own pin, and none when it has no building and no pin', function (): void {
    placesEntry('clinical_locations', 'pinned', ['map' => ['lat' => 34.75, 'lng' => -92.32]]);
    placesEntry('clinical_locations', 'bare');

    $places = suppliedPlaces();

    expect($places['pinned']['lat'])->toBe(34.75)
        ->and($places['pinned']['lng'])->toBe(-92.32)
        ->and($places['bare']['lat'])->toBeNull()
        ->and($places['bare']['lng'])->toBeNull();
});

it('refuses a coordinate that is not on the globe', function (): void {
    placesEntry('clinical_locations', 'bad-lat', ['map' => ['lat' => 91, 'lng' => 0]]);
    placesEntry('clinical_locations', 'bad-lng', ['map' => ['lat' => 0, 'lng' => -181]]);
    placesEntry('clinical_locations', 'text', ['map' => ['lat' => 'north', 'lng' => 0]]);

    foreach (suppliedPlaces() as $place) {
        expect($place['lat'])->toBeNull()
            ->and($place['lng'])->toBeNull();
    }
});

it('gives a mobile unit no point, though its pin stays stored', function (): void {
    placesEntry('clinical_locations', 'van', ['location_types' => ['mobile-unit'], 'map' => ['lat' => 34.75, 'lng' => -92.32]]);

    $place = suppliedPlaces()['van'];

    expect($place['lat'])->toBeNull()
        ->and($place['lng'])->toBeNull();
});

it('leads a contained location to its building, and gives it no building link', function (): void {
    placesEntry('points_of_interest', 'tower', ['blueprint' => 'building', 'map' => ['lat' => 34.7, 'lng' => -92.3]]);
    placesEntry('clinical_locations', 'cardiology', [
        'facility_query' => true,
        'facility' => ['tower'],
        'map' => ['lat' => 9.0, 'lng' => 9.0],
    ]);

    $place = suppliedPlaces()['cardiology'];

    expect($place['lat'])->toBe(34.7)
        ->and($place['lng'])->toBe(-92.3)
        ->and($place['coterminousBuilding'])->toBeNull();
});

it('gives a standalone location its linked building, and its entrance', function (): void {
    placesEntry('points_of_interest', 'hospital', ['blueprint' => 'building', 'map' => ['lat' => 34.7, 'lng' => -92.3]]);
    placesEntry('clinical_locations', 'hospital-main', [
        'facility_query' => false,
        'coterminous_facility' => ['hospital'],
        'map' => ['lat' => 9.0, 'lng' => 9.0],
    ]);

    $place = suppliedPlaces()['hospital-main'];

    expect($place['coterminousBuilding'])->toBe('hospital')
        ->and($place['lat'])->toBe(34.7)
        ->and($place['lng'])->toBe(-92.3);
});

it('reads the building main entrance the campus add-on computes, ahead of the building map point', function (): void {
    // The campus add-on registers this computed from v0.5; stand in for it here
    CollectionFacade::computed('points_of_interest', 'resolved_main_entrance_coordinate', fn (): array => ['lat' => 5.5, 'lng' => 6.5]);

    placesEntry('points_of_interest', 'annex', ['blueprint' => 'building', 'map' => ['lat' => 1.0, 'lng' => 1.0]]);
    placesEntry('clinical_locations', 'annex-clinic', ['facility_query' => true, 'facility' => ['annex']]);

    $place = suppliedPlaces()['annex-clinic'];

    expect($place['lat'])->toBe(5.5)
        ->and($place['lng'])->toBe(6.5);
});

it("supplies a location's other names as search words, without blanks, repeats, its title or a row turned off", function (): void {
    placesEntry('clinical_locations', 'heart', [
        'title' => 'Heart Clinic',
        'generic_name' => ' Cardiology ',
        'alternate_name' => [
            ['text' => 'Cardiac Care', 'enabled' => true],
            ['text' => 'Old Heart Unit', 'enabled' => false],
            ['text' => 'Cardiology'],
            ['text' => 'Heart Clinic'],
            ['text' => '  '],
        ],
    ]);
    placesEntry('clinical_locations', 'plain');

    $places = suppliedPlaces();

    expect($places['heart']['keywords'])->toBe(['Cardiology', 'Cardiac Care'])
        ->and($places['plain']['keywords'])->toBe([]);
});

it("supplies the names of a location's services as search words, leaving out an Editors Only one", function (): void {
    $services = CollectionFacade::make('clinical_services');
    $services->save();

    placesEntry('clinical_services', 'casting', ['title' => 'Casting', 'clinical_expertise' => ['bones']]);
    placesEntry('clinical_services', 'staff-only', ['title' => 'Staff Review', 'clinical_expertise' => ['bones'], 'editors_only' => true]);
    placesEntry('clinical_services', 'draft', ['title' => 'Draft Service', 'clinical_expertise' => ['bones']], false);
    placesEntry('clinical_services', 'x-ray', ['title' => 'X-Ray']);
    placesEntry('clinical_services', 'other', ['title' => 'Unrelated', 'clinical_expertise' => ['skin']]);
    placesEntry('clinical_locations', 'ortho', ['expertise' => ['bones'], 'special_interest_clinical_services' => ['x-ray']]);

    expect(suppliedPlaces()['ortho']['keywords'])->toEqualCanonicalizing(['Casting', 'X-Ray']);
});

it('passes the search words only to a supplied place that takes them', function (): void {
    require_once __DIR__.'/../../Fixtures/Wayfinding/WayfindingStubs.php';

    placesEntry('clinical_locations', 'heart', ['generic_name' => 'Cardiology']);

    // The shape of a wayfinding release that predates the search words
    $old = (new class('id', 'title')
    {
        public function __construct(
            public string $id,
            public string $title,
            public ?string $url = null,
            public ?float $lat = null,
            public ?float $lng = null,
            public ?string $coterminousBuilding = null,
        ) {}
    })::class;

    $places = app(ClinicalLocationPlaces::class);

    expect($places->suppliedAs($old))->toHaveCount(1)
        ->and($places->suppliedAs($old)[0]->id)->toBe('heart')
        ->and($places->suppliedAs(SuppliedPlace::class)[0]->keywords)->toBe(['Cardiology']);
});

it('registers the places with campus wayfinding as supplied places when that add-on resolves its sources', function (): void {
    require_once __DIR__.'/../../Fixtures/Wayfinding/WayfindingStubs.php';

    placesEntry('points_of_interest', 'hospital', ['blueprint' => 'building', 'map' => ['lat' => 34.7, 'lng' => -92.3]]);
    placesEntry('clinical_locations', 'hospital-main', ['facility_query' => false, 'coterminous_facility' => ['hospital']]);

    $sources = app(PlaceSources::class);
    $supplied = $sources->sources['clinical-locations']();

    expect(array_keys($sources->sources))->toBe(['clinical-locations'])
        ->and($supplied)->toHaveCount(1)
        ->and($supplied[0]::class)->toBe(SuppliedPlace::class)
        ->and($supplied[0]->id)->toBe('hospital-main')
        ->and($supplied[0]->coterminousBuilding)->toBe('hospital')
        ->and($supplied[0]->lat)->toBe(34.7);
});

it('leaves a place registry without a register method alone', function (): void {
    require_once __DIR__.'/../../Fixtures/Wayfinding/WayfindingStubs.php';

    // A registry from some other version of the add-on, which has no `register` method to call
    $registry = new stdClass;
    app()->bind(PlaceSources::class, fn (): object => $registry);

    expect(app(PlaceSources::class))->toBe($registry)
        ->and(get_object_vars($registry))->toBe([]);
});
