<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use Statamic\Fields\LabeledValue;
use Statamic\Fields\Value;
use Statamic\Structures\Page;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedAddressService;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;

uses(MockeryPHPUnitIntegration::class);

/**
 * Unit tests for `LocationInheritedAddressService::resolveStreetAddress` (UAMS-Web/uams-statamic-archive#1269).
 *
 * @covers \UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService
 *
 * Mocked rather than fixture-driven, matching the sibling
 * `FacilityInheritedAddressServiceTest`. The `clinical_locations` collection is empty in a
 * fresh checkout, so a fixture-driven test here would be building the whole tree anyway.
 *
 * @command  vendor/bin/pest tests/Integration/Services/Locations/LocationInheritedAddressServiceTest.php
 */
/**
 * A mocked location entry stubbing every handle the service may read.
 *
 * @param  array<string, mixed>  $gets  Handle-to-value overrides on top of the defaults
 */
function makeLocationEntry(
    ?string $id,
    ?object $parentPage = null,
    array $gets = [],
    string $blueprintHandle = 'location'
): Entry&MockInterface {
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn($blueprintHandle);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('parent')->andReturn($parentPage);

    // Every handle the service may read, so an unstubbed read fails loudly rather than
    // silently returning null and passing for the wrong reason.
    $defaults = [
        'parent_address_override_query' => null,
        'parent_address_override_street_query' => null,
        'parent_address_override_facility_query' => null,
        'parent_address_override_unit_query' => null,
        'parent_address_override_map_query' => null,
        'facility_query' => null,
        'facility' => null,
        'coterminous_facility' => null,
        'facility_level' => null,
        'suite' => null,
        'map' => null,
        'regions' => null,
        'address' => null,
    ];

    foreach (array_merge($defaults, $gets) as $handle => $value) {
        $entry->shouldReceive('get')->with($handle)->andReturn($value);
    }

    return $entry;
}

function makeLocationParentPage(string $id): MockInterface
{
    $page = Mockery::mock(Page::class);
    $page->shouldReceive('id')->andReturn($id);

    return $page;
}

function locationAddressResolver(): LocationInheritedAddressService
{
    return new LocationInheritedAddressService(new FacilityInheritedAddressService);
}

it('returns a standalone location own street address', function (): void {
    $location = makeLocationEntry('loc1', null, [
        'address' => ['street_address' => '4301 W. Markham St.', 'preset' => 'us'],
    ]);

    expect(locationAddressResolver()->resolveStreetAddress($location))
        ->toBe('4301 W. Markham St.');
});

it('returns null when a standalone location stores no street address', function (): void {
    expect(locationAddressResolver()->resolveStreetAddress(makeLocationEntry('loc1')))->toBeNull();
});

it('ignores a blank street address rather than returning whitespace', function (): void {
    $location = makeLocationEntry('loc1', null, ['address' => ['street_address' => '   ']]);

    expect(locationAddressResolver()->resolveStreetAddress($location))->toBeNull();
});

it('takes the facility address when the location is contained within one', function (): void {
    // Route two: the location names a facility and the facilities resolver answers for it.
    $facilityBlueprint = Mockery::mock(Blueprint::class);
    $facilityBlueprint->shouldReceive('handle')->andReturn('building');

    $facility = Mockery::mock(Entry::class);
    $facility->shouldReceive('blueprint')->andReturn($facilityBlueprint);
    $facility->shouldReceive('get')->with('address')->andReturn(['street_address' => '2422 N. Thompson St.']);

    EntryFacade::shouldReceive('find')->with('fac1')->andReturn($facility);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
        'address' => ['street_address' => 'SHOULD NOT BE USED'],
    ]);

    expect(locationAddressResolver()->resolveStreetAddress($location))
        ->toBe('2422 N. Thompson St.');
});

it('returns null when the referenced facility cannot be loaded', function (): void {
    EntryFacade::shouldReceive('find')->with('missing')->andReturn(null);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['missing'],
    ]);

    expect(locationAddressResolver()->resolveStreetAddress($location))->toBeNull();
});

it('inherits the parent location address for a child with no override', function (): void {
    // The ticket's second criterion, from the data side: default behavior is unchanged.
    $parent = makeLocationEntry('parent1', null, [
        'address' => ['street_address' => '1 Children Way'],
    ]);

    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $child = makeLocationEntry('child1', makeLocationParentPage('parent1'), [
        'address' => ['street_address' => 'IGNORED WHILE INHERITING'],
    ]);

    expect(locationAddressResolver()->resolveStreetAddress($child))
        ->toBe('1 Children Way');
});

it('uses the child own address once the street group is overridden', function (): void {
    // UAMS-Web/uams-statamic-archive#1269's first criterion, from the data side; since UAMS-Web/uams-statamic-archive#2608 the street group's own toggle
    // must be on with the master.
    $parent = makeLocationEntry('parent1', null, [
        'address' => ['street_address' => '1 Children Way'],
    ]);

    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $child = makeLocationEntry('child1', makeLocationParentPage('parent1'), [
        'parent_address_override_query' => true,
        'parent_address_override_street_query' => true,
        'address' => ['street_address' => '2 Annex Road'],
    ]);

    expect(locationAddressResolver()->resolveStreetAddress($child))
        ->toBe('2 Annex Road');
});

it('resolves through two levels of parent location', function (): void {
    $grandparent = makeLocationEntry('gp1', null, ['address' => ['street_address' => '9 Tower St.']]);
    $parent = makeLocationEntry('p1', makeLocationParentPage('gp1'));

    EntryFacade::shouldReceive('find')->with('gp1')->andReturn($grandparent);
    EntryFacade::shouldReceive('find')->with('p1')->andReturn($parent);

    $child = makeLocationEntry('c1', makeLocationParentPage('p1'));

    expect(locationAddressResolver()->resolveStreetAddress($child))->toBe('9 Tower St.');
});

it('does not inherit from a parent that is not a location', function (): void {
    // A clinical_locations tree can hold basic and landing pages; neither carries an address.
    $page = makeLocationEntry('page1', null, [], 'basic_page');

    EntryFacade::shouldReceive('find')->with('page1')->andReturn($page);

    $child = makeLocationEntry('c1', makeLocationParentPage('page1'), [
        'address' => ['street_address' => '5 Own St.'],
    ]);

    // Falls through to its own address rather than walking into a page with none.
    expect(locationAddressResolver()->resolveStreetAddress($child))->toBe('5 Own St.');
});

it('stops on a structural cycle instead of recursing without end', function (): void {
    // Two locations naming each other as parent. Without the visited set this never returns.
    $a = makeLocationEntry('a', makeLocationParentPage('b'));
    $b = makeLocationEntry('b', makeLocationParentPage('a'));

    EntryFacade::shouldReceive('find')->with('a')->andReturn($a);
    EntryFacade::shouldReceive('find')->with('b')->andReturn($b);

    expect(locationAddressResolver()->resolveStreetAddress($a))->toBeNull();
});

it('returns null when the parent entry cannot be loaded', function (): void {
    EntryFacade::shouldReceive('find')->with('gone')->andReturn(null);

    $child = makeLocationEntry('c1', makeLocationParentPage('gone'), [
        'address' => ['street_address' => '7 Fallback Ave.'],
    ]);

    // No parent entity resolves, so the child is treated as standalone and uses its own.
    expect(locationAddressResolver()->resolveStreetAddress($child))->toBe('7 Fallback Ave.');
});

/*
 * resolveCity (UAMS-Web/uams-statamic-archive#1225) -- the same three routes as the street address, asserted separately
 * because a shared walk is exactly where the two could silently become one.
 */

it('returns a standalone location own city', function (): void {
    $location = makeLocationEntry('loc1', null, [
        'address' => ['street_address' => '4301 W. Markham St.', 'city' => 'Little Rock'],
    ]);

    expect(locationAddressResolver()->resolveCity($location))->toBe('Little Rock');
});

it('does not confuse the city with the street address', function (): void {
    // The two resolvers share a walk and differ only in the subfield they read. Without
    // this, wiring both to the same subfield passes every other test in this file.
    $location = makeLocationEntry('loc1', null, [
        'address' => ['street_address' => '4301 W. Markham St.', 'city' => 'Little Rock'],
    ]);

    $service = locationAddressResolver();

    expect($service->resolveStreetAddress($location))->toBe('4301 W. Markham St.')
        ->and($service->resolveCity($location))->toBe('Little Rock');
});

it('returns null when a standalone location stores no city', function (): void {
    $location = makeLocationEntry('loc1', null, [
        'address' => ['street_address' => '4301 W. Markham St.'],
    ]);

    expect(locationAddressResolver()->resolveCity($location))->toBeNull();
});

it('takes the facility city when the location is contained within one', function (): void {
    // Route two. A contained location stores no address of its own at all, which is why
    // reading `address.city` directly would leave it blank.
    $facilityBlueprint = Mockery::mock(Blueprint::class);
    $facilityBlueprint->shouldReceive('handle')->andReturn('building');

    $facility = Mockery::mock(Entry::class);
    $facility->shouldReceive('blueprint')->andReturn($facilityBlueprint);
    $facility->shouldReceive('get')->with('address')->andReturn(['street_address' => '1 Building Way', 'city' => 'Fort Smith']);

    EntryFacade::shouldReceive('find')->with('fac1')->andReturn($facility);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
    ]);

    expect(locationAddressResolver()->resolveCity($location))->toBe('Fort Smith');
});

it('inherits the parent location city for a child with no override', function (): void {
    $parent = makeLocationEntry('parent1', null, [
        'address' => ['city' => 'Little Rock'],
    ]);

    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $child = makeLocationEntry('child1', makeLocationParentPage('parent1'), [
        'address' => ['city' => 'IGNORED WHILE INHERITING'],
    ]);

    expect(locationAddressResolver()->resolveCity($child))->toBe('Little Rock');
});

it('uses the child own city once the street group is overridden', function (): void {
    // The city belongs to the street group, so the same toggles govern it -- a child that has
    // taken its street address over has taken its city with it.
    $parent = makeLocationEntry('parent1', null, ['address' => ['city' => 'Little Rock']]);

    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $child = makeLocationEntry('child1', makeLocationParentPage('parent1'), [
        'parent_address_override_query' => true,
        'parent_address_override_street_query' => true,
        'address' => ['city' => 'Fort Smith'],
    ]);

    expect(locationAddressResolver()->resolveCity($child))->toBe('Fort Smith');
});

/*
 * resolveState and resolvePostalCode (UAMS-Web/uams-statamic-archive#2389). The state is the only component whose storage
 * handle is not fixed, so it carries most of the cases here.
 */

it('reads the state variant matching the stored preset', function (): void {
    // Three handles, one component. Reading a fixed handle returns null for any address
    // entered under either of the other two presets.
    $american = makeLocationEntry('loc1', null, [
        'address' => ['preset' => 'american', 'state_province_region_american' => 'AR'],
    ]);
    $canadian = makeLocationEntry('loc2', null, [
        'address' => ['preset' => 'canadian', 'state_province_region_canadian' => 'ON'],
    ]);

    expect(locationAddressResolver()->resolveState($american))->toBe('AR')
        ->and(locationAddressResolver()->resolveState($canadian))->toBe('ON');
});

it('does not read another preset variant when one is stored', function (): void {
    // A Canadian address whose American variant also holds a value must not yield it.
    $location = makeLocationEntry('loc1', null, [
        'address' => [
            'preset' => 'canadian',
            'state_province_region_canadian' => 'ON',
            'state_province_region_american' => 'WRONG',
        ],
    ]);

    expect(locationAddressResolver()->resolveState($location))->toBe('ON');
});

it('falls back to the American variant when no preset is stored', function (): void {
    // What the fieldtype itself defaults to: `process()` writes the first preset option
    // when the field config names none, and that option is `american`.
    $location = makeLocationEntry('loc1', null, [
        'address' => ['state_province_region_american' => 'AR'],
    ]);

    expect(locationAddressResolver()->resolveState($location))->toBe('AR');
});

it('takes the facility state and postal code when the location is contained within one', function (): void {
    // A facility keeps both in its `address` value, as a location does, and the facilities
    // resolver reads them there.
    $facilityBlueprint = Mockery::mock(Blueprint::class);
    $facilityBlueprint->shouldReceive('handle')->andReturn('building');

    $facility = Mockery::mock(Entry::class);
    $facility->shouldReceive('blueprint')->andReturn($facilityBlueprint);
    $facility->shouldReceive('get')->with('address')->andReturn(['street_address' => '1 Building Way', 'state_province_region' => 'AR', 'postal_code' => '72205']);

    EntryFacade::shouldReceive('find')->with('fac1')->andReturn($facility);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
    ]);

    $service = locationAddressResolver();

    expect($service->resolveState($location))->toBe('AR')
        ->and($service->resolvePostalCode($location))->toBe('72205');
});

it('inherits the parent location state and postal code for a child with no override', function (): void {
    $parent = makeLocationEntry('parent1', null, [
        'address' => ['preset' => 'american', 'state_province_region_american' => 'AR', 'postal_code' => '72205'],
    ]);

    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $child = makeLocationEntry('child1', makeLocationParentPage('parent1'));

    $service = locationAddressResolver();

    expect($service->resolveState($child))->toBe('AR')
        ->and($service->resolvePostalCode($child))->toBe('72205');
});

it('ignores an address value that is not a subfield map', function (): void {
    $location = makeLocationEntry('loc1', null, ['address' => 'a bare string']);

    expect(locationAddressResolver()->resolveStreetAddress($location))->toBeNull();
});

it('reads the canonical state handle the Address fieldtype stores', function (): void {
    // `HasSubfields` stores every preset's state under its `canonical_handle`,
    // `state_province_region`, so an address saved through the CP carries only that key.
    $location = makeLocationEntry('loc1', null, [
        'address' => ['preset' => 'american', 'state_province_region' => 'Arkansas'],
    ]);

    expect(locationAddressResolver()->resolveState($location))->toBe('Arkansas');
});

/*
 * Per-group overrides (UAMS-Web/uams-statamic-archive#2608). The parent below is contained within a facility on a given
 * level and suite, with its own region and map pin stored as leftovers, which a contained
 * location never reads.
 */

/**
 * A facility entry the facilities resolver can answer for, registered with the Entry facade.
 */
function locationGroupsFacility(string $id, ?string $street, ?string $name = null, ?string $title = null): Entry&MockInterface
{
    $facilityBlueprint = Mockery::mock(Blueprint::class);
    $facilityBlueprint->shouldReceive('handle')->andReturn('building');

    $facility = Mockery::mock(Entry::class);
    $facility->shouldReceive('id')->andReturn($id);
    $facility->shouldReceive('blueprint')->andReturn($facilityBlueprint);
    $facility->shouldReceive('get')->with('address')->andReturn($street === null ? null : ['street_address' => $street, 'city' => $id.'-city']);
    $facility->shouldReceive('get')->with('name')->andReturn($name);
    $facility->shouldReceive('get')->with('title')->andReturn($title);
    $facility->shouldReceive('parent')->andReturn(null);
    $facility->shouldReceive('get')->with('regions')->andReturn($id.'-region');

    EntryFacade::shouldReceive('find')->with($id)->andReturn($facility);
    EntryFacade::shouldReceive('findOrFail')->with($id)->andReturn($facility);

    return $facility;
}

/**
 * A top-level parent location contained within facility `fac1`, registered with the facade.
 */
function locationGroupsParent(): Entry&MockInterface
{
    locationGroupsFacility('fac1', '4301 W. Markham St.');

    $parent = makeLocationEntry('parent1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
        'facility_level' => '3',
        'suite' => 'Suite 300',
    ]);

    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    return $parent;
}

/**
 * A child of `parent1` with the master on and the named groups overridden.
 *
 * @param  list<string>  $groups  The groups whose toggle is on
 * @param  array<string, mixed>  $gets  Further stored values
 */
function locationGroupsChild(array $groups, array $gets = [], bool $master = true): Entry
{
    $toggles = ['parent_address_override_query' => $master];

    foreach ($groups as $group) {
        $toggles[LocationInheritedAddressService::GROUP_OVERRIDE[$group]] = true;
    }

    return makeLocationEntry('child1', makeLocationParentPage('parent1'), array_merge($toggles, $gets));
}

it('lets a child override only the unit and inherit street, facility and map', function (): void {
    locationGroupsParent();

    $child = locationGroupsChild(['unit'], [
        'facility_level' => '5',
        'suite' => 'Suite 510',
        // Stored but not owned: a leftover street must not leak through.
        'address' => ['street_address' => 'SHOULD NOT BE USED'],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveUnitLocation($child)?->id())->toBe('child1')
        ->and($resolver->resolveStreetAddress($child))->toBe('4301 W. Markham St.')
        ->and($resolver->resolveFacilityId($child))->toBe('fac1')
        ->and($resolver->resolveMap($child))->toBeNull()
        // Contained through its parent, so the region is the facility's, as the street is.
        ->and($resolver->resolveRegions($child))->toBe('fac1-region');
});

it('lets a child override only the street and inherit facility, unit and map', function (): void {
    locationGroupsParent();

    $child = locationGroupsChild(['street'], [
        'address' => ['street_address' => '2 Annex Road', 'city' => 'Little Rock'],
        'regions' => ['central'],
        // Stored but not owned: a leftover level must not leak through.
        'facility_level' => '9',
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveStreetAddress($child))->toBe('2 Annex Road')
        ->and($resolver->resolveCity($child))->toBe('Little Rock')
        ->and($resolver->resolveRegions($child))->toBe(['central'])
        ->and($resolver->resolveFacilityId($child))->toBe('fac1')
        ->and($resolver->resolveUnitLocation($child)?->id())->toBe('parent1');
});

it('lets a child override only the facility, taking its street from the new facility', function (): void {
    locationGroupsParent();
    locationGroupsFacility('fac2', '1 Annex Blvd.');

    $child = locationGroupsChild(['facility'], [
        'facility_query' => true,
        'facility' => ['fac2'],
    ]);

    $resolver = locationAddressResolver();

    // The street follows the facility the child now names, not the parent's building.
    expect($resolver->resolveFacilityId($child))->toBe('fac2')
        ->and($resolver->resolveStreetAddress($child))->toBe('1 Annex Blvd.')
        ->and($resolver->resolveUnitLocation($child)?->id())->toBe('parent1');
});

it('lets a child override only the map pin', function (): void {
    locationGroupsParent();

    $child = locationGroupsChild(['map'], ['map' => ['lat' => 34.75, 'lng' => -92.32]]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveMap($child))->toBe(['lat' => 34.75, 'lng' => -92.32])
        ->and($resolver->resolveStreetAddress($child))->toBe('4301 W. Markham St.')
        ->and($resolver->resolveFacilityId($child))->toBe('fac1');
});

it('inherits every group when the master is off, whatever the group toggles say', function (): void {
    locationGroupsParent();

    $child = locationGroupsChild(['street', 'facility', 'unit', 'map'], [
        'address' => ['street_address' => 'SHOULD NOT BE USED'],
        'facility_query' => false,
        'suite' => 'SHOULD NOT BE USED',
        'map' => ['lat' => 1, 'lng' => 1],
    ], false);

    $resolver = locationAddressResolver();

    expect($resolver->resolveStreetAddress($child))->toBe('4301 W. Markham St.')
        ->and($resolver->resolveFacilityId($child))->toBe('fac1')
        ->and($resolver->resolveUnitLocation($child)?->id())->toBe('parent1')
        ->and($resolver->resolveMap($child))->toBeNull();
});

it('resolves a child with every group overridden exactly as a top-level location', function (): void {
    // The migrated shape: a child that had the single UAMS-Web/uams-statamic-archive#1269 toggle on now has the master and
    // all four groups on, and must render as it did.
    locationGroupsParent();
    locationGroupsFacility('fac3', '9 Other St.');

    $stored = [
        'facility_query' => true,
        'facility' => ['fac3'],
        'suite' => 'Suite 12',
        'address' => ['street_address' => 'HIDDEN WHILE CONTAINED'],
        'map' => ['lat' => 1, 'lng' => 1],
    ];

    $child = locationGroupsChild(['street', 'facility', 'unit', 'map'], $stored);
    $topLevel = makeLocationEntry('top1', null, $stored);

    $resolver = locationAddressResolver();

    foreach ([$child, $topLevel] as $location) {
        expect($resolver->resolveStreetAddress($location))->toBe('9 Other St.')
            ->and($resolver->resolveFacilityId($location))->toBe('fac3')
            ->and($resolver->resolveMap($location))->toBeNull();
    }

    expect($resolver->resolveUnitLocation($child)?->id())->toBe('child1')
        ->and($resolver->resolveUnitLocation($topLevel)?->id())->toBe('top1');
});

it('gives a location that is not marked as contained no containing facility, whatever is stored', function (): void {
    $location = makeLocationEntry('top1', null, [
        'facility_query' => false,
        'facility' => ['fac1'],
        'map' => ['lat' => 34.75, 'lng' => -92.32],
        'regions' => ['central'],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveFacilityId($location))->toBeNull()
        ->and($resolver->resolveMap($location))->toBe(['lat' => 34.75, 'lng' => -92.32])
        ->and($resolver->resolveRegions($location))->toBe(['central']);
});

/*
 * What WordPress prints (UAMS-Web/aether-clinical#596): the location's own address where its
 * facility has none, and the facility's name, the level and the suite whatever the mark says.
 */

it('names the facility, level and suite of a location that is not marked as contained', function (): void {
    locationGroupsFacility('fac1', '1 Building Way', 'Stephens Building');
    $location = makeLocationEntry('top1', null, [
        'facility_query' => false,
        'facility' => ['fac1'],
        'facility_level' => '1',
        'suite' => 'Suite 103',
        'address' => ['street_address' => '1125 N. College Ave.'],
    ]);
    $location->shouldReceive('augmentedValue')->with('facility_level')
        ->andReturn(new Value(new LabeledValue('1', 'First Floor')));

    $resolver = locationAddressResolver();

    // The mark still decides where the address comes from
    expect($resolver->resolveFacilityName($location))->toBe('Stephens Building')
        ->and($resolver->resolveFacilityLevel($location))->toBe('First Floor')
        ->and($resolver->resolveSuite($location))->toBe('Suite 103')
        ->and($resolver->resolveStreetAddress($location))->toBe('1125 N. College Ave.')
        ->and($resolver->resolveFacility($location))->toBeNull();
});

/**
 * A whole stored address, for a location whose facility supplies none.
 *
 * @return array<string, string>
 */
function locationOwnAddress(): array
{
    return [
        'street_address' => '2 Own St.',
        'address_line_2' => 'Annex',
        'city' => 'Rogers',
        'state_province_region' => 'AR',
        'postal_code' => '72758',
    ];
}

/**
 * Every printed component of a location's address, in order.
 *
 * @return list<string|null>
 */
function locationPrintedAddress(Entry $location): array
{
    $resolver = locationAddressResolver();

    return [
        $resolver->resolveStreetAddress($location),
        $resolver->resolveAddressLine2($location),
        $resolver->resolveCity($location),
        $resolver->resolveState($location),
        $resolver->resolvePostalCode($location),
    ];
}

it('prints the location own address when its facility has no street address', function (): void {
    locationGroupsFacility('fac1', null, 'Outpatient Center');
    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
        'address' => locationOwnAddress(),
        'map' => ['lat' => 1, 'lng' => 1],
        'regions' => ['STORED-REGION'],
    ]);

    $resolver = locationAddressResolver();

    // Only the address moves: the name, the map point and the regions follow the facility
    expect(locationPrintedAddress($location))->toBe(['2 Own St.', 'Annex', 'Rogers', 'AR', '72758'])
        ->and($resolver->resolveFacilityName($location))->toBe('Outpatient Center')
        ->and($resolver->resolveMap($location))->toBeNull()
        ->and($resolver->resolveRegions($location))->toBe('fac1-region');
});

it('prints the location own address when the facility is not named or cannot be loaded', function (mixed $facility): void {
    EntryFacade::shouldReceive('find')->with('missing')->andReturn(null);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => $facility,
        'address' => locationOwnAddress(),
        'map' => ['lat' => 1, 'lng' => 1],
    ]);

    expect(locationPrintedAddress($location))->toBe(['2 Own St.', 'Annex', 'Rogers', 'AR', '72758'])
        ->and(locationAddressResolver()->resolveMap($location))->toBeNull();
})->with([
    'not named' => [null],
    'not loadable' => [['missing']],
]);

it('mixes none of its own address into the address of its facility', function (): void {
    locationGroupsFacility('fac1', '1 Building Way');
    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
        'address' => locationOwnAddress(),
    ]);

    expect(locationPrintedAddress($location))->toBe(['1 Building Way', null, 'fac1-city', null, null]);
});

it('gives a child the own address of a parent whose facility has none', function (bool $namesFacility): void {
    locationGroupsFacility('fac1', null);
    $parent = makeLocationEntry('parent1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
        'address' => locationOwnAddress(),
    ]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $child = $namesFacility
        ? locationGroupsChild(['facility'], ['facility_query' => true, 'facility' => ['fac1']])
        : locationGroupsChild([]);

    expect(locationPrintedAddress($child))->toBe(['2 Own St.', 'Annex', 'Rogers', 'AR', '72758']);
})->with([
    'inheriting everything' => [false],
    'naming the facility itself' => [true],
]);

/**
 * An unsaved, real `clinical_locations` entry on the `location` blueprint.
 *
 * @param  array<string, mixed>  $data
 */
function locationRealEntry(array $data): Entry
{
    $entry = new Entry;
    $entry->collection('clinical_locations');
    $entry->blueprint('location');
    $entry->data($data);

    return $entry;
}

it('resolves the facility level to its option label on a real location entry', function (): void {
    // Not mocked: the label comes from the `facility_level` select's options in the
    // blueprint, so only a real entry proves the key "1" reads as "First Floor".
    $location = locationRealEntry(['facility_query' => true, 'facility_level' => '1', 'suite' => 'Suite 110']);

    $resolver = locationAddressResolver();

    expect($resolver->resolveFacilityLevel($location))->toBe('First Floor')
        ->and($resolver->resolveSuite($location))->toBe('Suite 110');
});

it('resolves the single-story level option to no level at all', function (): void {
    // The `false` option says the location IS the facility, so there is no floor to name.
    $location = locationRealEntry(['facility_query' => true, 'facility_level' => 'false']);

    expect(locationAddressResolver()->resolveFacilityLevel($location))->toBeNull();
});

it('takes the level and suite from the parent for a child that does not own the unit', function (): void {
    locationGroupsParent()->shouldReceive('augmentedValue')->with('facility_level')
        ->andReturn(new Value(new LabeledValue('3', 'Third Floor')));

    $child = locationGroupsChild(['street'], [
        'address' => ['street_address' => '9 Other St.'],
        'facility_level' => 'STORED-LEVEL',
        'suite' => 'STORED-SUITE',
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveFacilityLevel($child))->toBe('Third Floor')
        ->and($resolver->resolveSuite($child))->toBe('Suite 300');
});

it('names the facility a child takes from its parent, and nothing for a location that names none', function (): void {
    // The title carries a number that keeps two facilities of one name apart
    locationGroupsFacility('fac1', '4301 W. Markham St.', 'Outpatient Center', 'Outpatient Center (2)');
    $parent = makeLocationEntry('parent1', null, ['facility_query' => true, 'facility' => ['fac1']]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $resolver = locationAddressResolver();

    expect($resolver->resolveFacilityName(locationGroupsChild(['unit'])))->toBe('Outpatient Center')
        ->and($resolver->resolveFacilityName(makeLocationEntry('top1')))->toBeNull();
});

it('carries the second address line with the street group', function (): void {
    $parent = makeLocationEntry('parent1', null, [
        'address' => ['street_address' => '1 Main St.', 'address_line_2' => 'Building C'],
    ]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $inheriting = locationGroupsChild(['unit'], ['address' => ['address_line_2' => 'STORED-LINE-2']]);
    $owning = makeLocationEntry('child2', makeLocationParentPage('parent1'), [
        'parent_address_override_query' => true,
        'parent_address_override_street_query' => true,
        'address' => ['street_address' => '9 Other St.'],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveAddressLine2($parent))->toBe('Building C')
        ->and($resolver->resolveAddressLine2($inheriting))->toBe('Building C')
        ->and($resolver->resolveAddressLine2($owning))->toBeNull();
});

it('lists the region slugs from either stored shape, without a taxonomy prefix', function (): void {
    $resolver = locationAddressResolver();

    expect($resolver->resolveRegionSlugs(makeLocationEntry('a', null, ['regions' => 'central-arkansas'])))
        ->toBe(['central-arkansas'])
        ->and($resolver->resolveRegionSlugs(makeLocationEntry('b', null, ['regions' => ['regions::northwest-arkansas', 'northwest-arkansas']])))
        ->toBe(['northwest-arkansas'])
        ->and($resolver->resolveRegionSlugs(makeLocationEntry('c')))->toBe([]);
});

it('gives a child that inherits its street the parent region slugs', function (): void {
    $parent = makeLocationEntry('parent1', null, ['regions' => 'central-arkansas']);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    expect(locationAddressResolver()->resolveRegionSlugs(locationGroupsChild(['unit'], ['regions' => 'STORED'])))
        ->toBe(['central-arkansas']);
});

it('lets a page on another blueprint under a location inherit nothing', function (): void {
    // `clinical_locations` also holds basic and landing pages; one nested under a location
    // is not a child location, so its title must not gain the parent's city (UAMS-Web/uams-statamic-archive#2608).
    $parent = makeLocationEntry('parent1', null, ['address' => ['city' => 'Little Rock']]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $page = makeLocationEntry('page1', makeLocationParentPage('parent1'), [], 'basic_page');

    $resolver = locationAddressResolver();

    expect($resolver->resolveCity($page))->toBeNull()
        ->and($resolver->resolveCity(makeLocationEntry('child1', makeLocationParentPage('parent1'))))->toBe('Little Rock');
});

/*
 * Mutation coverage (#910): the guards and fallbacks the cases above never reach.
 */

it('resolves no facility and no unit for a location in a structural cycle', function (): void {
    // Neither location owns a group, so finding the owner walks the cycle and gives up.
    $a = makeLocationEntry('a', makeLocationParentPage('b'), ['facility_level' => '1', 'suite' => 'Suite 1']);
    $b = makeLocationEntry('b', makeLocationParentPage('a'));

    EntryFacade::shouldReceive('find')->with('a')->andReturn($a);
    EntryFacade::shouldReceive('find')->with('b')->andReturn($b);

    $resolver = locationAddressResolver();

    expect($resolver->resolveFacility($a))->toBeNull()
        ->and($resolver->resolveUnitLocation($a))->toBeNull()
        ->and($resolver->resolveFacilityLevel($a))->toBeNull()
        ->and($resolver->resolveSuite($a))->toBeNull();
});

it('does not load the named facility when the location is not contained within it', function (): void {
    EntryFacade::shouldReceive('find')->never();

    $location = makeLocationEntry('loc1', null, ['facility_query' => false, 'facility' => ['fac1']]);

    expect(locationAddressResolver()->resolveFacility($location))->toBeNull();
});

it('falls back to the facility title, and names nothing when both are blank', function (?string $name, string $title, ?string $expected): void {
    locationGroupsFacility('fac1', '1 Main St.', $name, $title);

    $location = makeLocationEntry('loc1', null, ['facility_query' => true, 'facility' => ['fac1']]);

    expect(locationAddressResolver()->resolveFacilityName($location))->toBe($expected);
})->with([
    'no name' => [null, 'Café, Central Building', 'Café, Central Building'],
    'a blank name' => ['   ', 'Café, Central Building', 'Café, Central Building'],
    'both blank' => ['   ', '   ', null],
]);

it('gives a contained location with no level and no suite no unit location', function (): void {
    locationGroupsFacility('fac1', '1 Main St.');

    $location = makeLocationEntry('loc1', null, ['facility_query' => true, 'facility' => ['fac1']]);

    expect(locationAddressResolver()->resolveUnitLocation($location))->toBeNull();
});

it('resolves no level, without reading the augmented value, when no level is stored', function (mixed $stored): void {
    // The mock stubs no augmentedValue(), so reaching the label lookup fails the test.
    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility_level' => $stored,
        'suite' => 'Suite 4',
    ]);

    expect(locationAddressResolver()->resolveFacilityLevel($location))->toBeNull();
})->with([
    'no level stored' => [null],
    'the single-story option stored as a boolean' => [false],
]);

it('reads the facility level label from each augmented shape', function (mixed $augmented, ?string $expected): void {
    $location = makeLocationEntry('loc1', null, ['facility_query' => true, 'facility_level' => '2']);
    $location->shouldReceive('augmentedValue')->with('facility_level')->andReturn($augmented);

    expect(locationAddressResolver()->resolveFacilityLevel($location))->toBe($expected);
})->with([
    'a bare labeled value' => [new LabeledValue('2', 'Second Floor'), 'Second Floor'],
    'a value wrapping a plain string' => [new Value('Mezzanine'), 'Mezzanine'],
    'a blank label' => [new Value(new LabeledValue('2', '   ')), null],
    'no label at all' => [new Value(new LabeledValue('2', null)), null],
]);

it('resolves no suite when the stored suite is blank', function (): void {
    $location = makeLocationEntry('loc1', null, ['facility_query' => true, 'facility_level' => '1', 'suite' => '   ']);

    expect(locationAddressResolver()->resolveSuite($location))->toBeNull();
});

it('drops blank region slugs and lists each slug once, as a list', function (): void {
    $location = makeLocationEntry('loc1', null, ['regions' => ['   ', 'central-arkansas', 'delta', 'central-arkansas', 'ozarks']]);

    expect(locationAddressResolver()->resolveRegionSlugs($location))->toBe(['central-arkansas', 'delta', 'ozarks']);
});

it('falls back to the American state variant for a preset it does not know', function (): void {
    $location = makeLocationEntry('loc1', null, [
        'address' => ['preset' => 'lunar', 'state_province_region_american' => 'AR'],
    ]);

    expect(locationAddressResolver()->resolveState($location))->toBe('AR');
});

it('walks a chain of locations that carry no id', function (): void {
    // An id-less location cannot close a cycle by id, so each one is visited and the child inherits.
    $parent = makeLocationEntry(null, null, ['address' => ['street_address' => '1 Parent St.']]);
    EntryFacade::shouldReceive('find')->with('p1')->andReturn($parent);

    $child = makeLocationEntry(null, makeLocationParentPage('p1'));

    expect(locationAddressResolver()->resolveStreetAddress($child))->toBe('1 Parent St.');
});

it('treats an empty or blank map pin as none', function (mixed $map): void {
    expect(locationAddressResolver()->resolveMap(makeLocationEntry('loc1', null, ['map' => $map])))->toBeNull();
})->with([
    'an empty list' => [[]],
    'a blank string' => ['   '],
]);

it('does not read an address value that is an object rather than a subfield map', function (): void {
    $location = makeLocationEntry('loc1', null, ['address' => collect(['street_address' => '1 Object St.'])]);

    expect(locationAddressResolver()->resolveStreetAddress($location))->toBeNull();
});

it('does not look up a facility reference that is missing or blank', function (mixed $reference): void {
    EntryFacade::shouldReceive('find')->never();

    $location = makeLocationEntry('loc1', null, ['facility_query' => true, 'facility' => $reference]);

    expect(locationAddressResolver()->resolveStreetAddress($location))->toBeNull();
})->with([
    'no reference' => [null],
    'a blank id' => [''],
    'an empty list' => [[]],
]);

it('treats a parent page with a blank id as no parent, without a lookup', function (): void {
    EntryFacade::shouldReceive('find')->never();

    $child = makeLocationEntry('c1', makeLocationParentPage(''), ['address' => ['street_address' => '5 Own St.']]);

    expect(locationAddressResolver()->resolveStreetAddress($child))->toBe('5 Own St.');
});

it('treats an entry with no blueprint as not a location, so it inherits nothing', function (): void {
    $parent = makeLocationEntry('parent1', null, ['address' => ['street_address' => '1 Parent St.']]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn('e1');
    $entry->shouldReceive('blueprint')->andReturn(null);
    $entry->shouldReceive('parent')->andReturn(makeLocationParentPage('parent1'));
    $entry->shouldReceive('get')->with('facility_query')->andReturn(null);
    $entry->shouldReceive('get')->with('address')->andReturn(['street_address' => '2 Own St.']);

    expect(locationAddressResolver()->resolveStreetAddress($entry))->toBe('2 Own St.');
});

it('reads the international state variant for an address entered under that preset', function (): void {
    $location = makeLocationEntry('loc1', null, [
        'address' => ['preset' => 'international', 'state_province_region_international' => 'Bavaria'],
    ]);

    expect(locationAddressResolver()->resolveState($location))->toBe('Bavaria');
});

/**
 * A building entry a standalone location may name as the same place (UAMS-Web/aether-clinical#341), registered with the facade.
 *
 * @param  array<string, mixed>|null  $entrance  The campus add-on's `resolved_main_entrance_coordinate`
 * @param  array<string, mixed>|null  $map  The building's own map point
 */
function coterminousBuilding(string $id, ?array $entrance, ?array $map, string $blueprintHandle = 'building'): Entry&MockInterface
{
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn($blueprintHandle);

    $building = Mockery::mock(Entry::class);
    $building->shouldReceive('id')->andReturn($id);
    $building->shouldReceive('blueprint')->andReturn($blueprint);
    $building->shouldReceive('value')->with('resolved_main_entrance_coordinate')->andReturn($entrance);
    $building->shouldReceive('get')->with('map')->andReturn($map);

    EntryFacade::shouldReceive('find')->with($id)->andReturn($building);

    return $building;
}

it('takes the linked building main entrance for a standalone location, ahead of its own pin', function (): void {
    coterminousBuilding('bld1', ['lat' => 34.7, 'lng' => -92.3], ['lat' => 1.0, 'lng' => 1.0]);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => false,
        'coterminous_facility' => ['bld1'],
        'map' => ['lat' => 9.0, 'lng' => 9.0],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveCoterminousFacilityId($location))->toBe('bld1')
        ->and($resolver->resolveMap($location))->toBe(['lat' => 34.7, 'lng' => -92.3]);
});

it('falls back to the linked building map point, then to the location own pin', function (): void {
    coterminousBuilding('bld1', null, ['lat' => 1.0, 'lng' => 1.0]);
    coterminousBuilding('bld2', null, null);

    $withBuildingPoint = makeLocationEntry('loc1', null, [
        'coterminous_facility' => ['bld1'],
        'map' => ['lat' => 9.0, 'lng' => 9.0],
    ]);
    $withNone = makeLocationEntry('loc2', null, [
        'coterminous_facility' => ['bld2'],
        'map' => ['lat' => 9.0, 'lng' => 9.0],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveMap($withBuildingPoint))->toBe(['lat' => 1.0, 'lng' => 1.0])
        ->and($resolver->resolveMap($withNone))->toBe(['lat' => 9.0, 'lng' => 9.0]);
});

it('resolves an unlinked standalone location as before', function (): void {
    $location = makeLocationEntry('loc1', null, ['map' => ['lat' => 9.0, 'lng' => 9.0]]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveCoterminousFacility($location))->toBeNull()
        ->and($resolver->resolveCoterminousFacilityId($location))->toBeNull()
        ->and($resolver->resolveMap($location))->toBe(['lat' => 9.0, 'lng' => 9.0]);
});

it('does not list a linked location as contained within its building', function (): void {
    coterminousBuilding('bld1', ['lat' => 34.7, 'lng' => -92.3], null);

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => false,
        'facility' => ['bld1'],
        'coterminous_facility' => ['bld1'],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveCoterminousFacilityId($location))->toBe('bld1')
        ->and($resolver->resolveFacility($location))->toBeNull()
        ->and($resolver->resolveFacilityId($location))->toBeNull();
});

it('ignores a stored link on a location contained within a larger facility', function (): void {
    coterminousBuilding('bld1', ['lat' => 34.7, 'lng' => -92.3], null);
    locationGroupsFacility('fac1', '4301 W. Markham St.');

    $location = makeLocationEntry('loc1', null, [
        'facility_query' => true,
        'facility' => ['fac1'],
        'coterminous_facility' => ['bld1'],
        'map' => ['lat' => 9.0, 'lng' => 9.0],
    ]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveCoterminousFacility($location))->toBeNull()
        ->and($resolver->resolveMap($location))->toBeNull();
});

it('counts a stored value that is not a building, or cannot be loaded, as no link', function (): void {
    coterminousBuilding('parking-1', ['lat' => 34.7, 'lng' => -92.3], null, 'parking_facility');
    EntryFacade::shouldReceive('find')->with('missing')->andReturn(null);

    $resolver = locationAddressResolver();

    foreach (['parking-1', 'missing', ''] as $stored) {
        $location = makeLocationEntry('loc1', null, [
            'coterminous_facility' => [$stored],
            'map' => ['lat' => 9.0, 'lng' => 9.0],
        ]);

        expect($resolver->resolveCoterminousFacility($location))->toBeNull()
            ->and($resolver->resolveMap($location))->toBe(['lat' => 9.0, 'lng' => 9.0]);
    }
});

it('lets a child inherit its parent link, and a child that owns the facility group use its own', function (): void {
    coterminousBuilding('bld1', ['lat' => 34.7, 'lng' => -92.3], null);
    coterminousBuilding('bld2', ['lat' => 35.1, 'lng' => -92.9], null);

    $parent = makeLocationEntry('parent1', null, [
        'facility_query' => false,
        'coterminous_facility' => ['bld1'],
    ]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $inheriting = locationGroupsChild([], ['coterminous_facility' => ['bld2']]);
    $overriding = locationGroupsChild(['facility'], ['facility_query' => false, 'coterminous_facility' => ['bld2']]);

    $resolver = locationAddressResolver();

    expect($resolver->resolveCoterminousFacilityId($inheriting))->toBe('bld1')
        ->and($resolver->resolveCoterminousFacilityId($overriding))->toBe('bld2');
});

it('reports that only the location naming the building owns the link', function (): void {
    coterminousBuilding('bld1', null, ['lat' => 1.0, 'lng' => 1.0]);

    $parent = makeLocationEntry('parent1', null, [
        'facility_query' => false,
        'coterminous_facility' => ['bld1'],
    ]);
    EntryFacade::shouldReceive('find')->with('parent1')->andReturn($parent);

    $inheriting = locationGroupsChild([]);
    $overriding = locationGroupsChild(['facility'], ['facility_query' => false, 'coterminous_facility' => ['bld1']]);
    $unlinked = makeLocationEntry('loc9', null, ['facility_query' => false]);

    $resolver = locationAddressResolver();

    expect($resolver->ownsCoterminousLink($parent))->toBeTrue()
        ->and($resolver->ownsCoterminousLink($overriding))->toBeTrue()
        ->and($resolver->ownsCoterminousLink($inheriting))->toBeFalse()
        ->and($resolver->resolveCoterminousFacilityId($inheriting))->toBe('bld1')
        ->and($resolver->ownsCoterminousLink($unlinked))->toBeFalse();
});

it('leads a contained location to its facility main entrance, then the facility map point', function (): void {
    coterminousBuilding('bld1', ['lat' => 34.7, 'lng' => -92.3], ['lat' => 1.0, 'lng' => 1.0]);
    coterminousBuilding('bld2', null, ['lat' => 2.0, 'lng' => 2.0]);
    coterminousBuilding('bld3', null, null);

    $resolver = locationAddressResolver();

    $withEntrance = makeLocationEntry('loc1', null, ['facility_query' => true, 'facility' => ['bld1'], 'map' => ['lat' => 9.0, 'lng' => 9.0]]);
    $withMap = makeLocationEntry('loc2', null, ['facility_query' => true, 'facility' => ['bld2']]);
    $withNone = makeLocationEntry('loc3', null, ['facility_query' => true, 'facility' => ['bld3']]);

    expect($resolver->resolvePlacePoint($withEntrance))->toBe(['lat' => 34.7, 'lng' => -92.3])
        ->and($resolver->resolvePlacePoint($withMap))->toBe(['lat' => 2.0, 'lng' => 2.0])
        ->and($resolver->resolvePlacePoint($withNone))->toBeNull();
});

it('leads a standalone location to its own pin, and to nothing without one', function (): void {
    $resolver = locationAddressResolver();

    $pinned = makeLocationEntry('loc1', null, ['map' => ['lat' => 9.0, 'lng' => 8.0]]);
    $bare = makeLocationEntry('loc2');

    expect($resolver->resolvePlacePoint($pinned))->toBe(['lat' => 9.0, 'lng' => 8.0])
        ->and($resolver->resolvePlacePoint($bare))->toBeNull();
});

it("plots the clinic on a parking map by its own pin or its parent's, even inside a facility", function (): void {
    coterminousBuilding('bld1', ['lat' => 34.7, 'lng' => -92.3], ['lat' => 1.0, 'lng' => 1.0]);
    $resolver = locationAddressResolver();
    $contained = ['facility_query' => true, 'facility' => ['bld1']];

    $own = makeLocationEntry('loc1', null, [...$contained, 'map' => ['lat' => 9.0, 'lng' => 8.0]]);
    $parent = makeLocationParentPage('loc1');
    EntryFacade::shouldReceive('find')->with('loc1')->andReturn($own);
    $child = makeLocationEntry('loc2', $parent, ['map' => ['lat' => 5.0, 'lng' => 5.0]]);
    $bare = makeLocationEntry('loc3', null, $contained);
    $linked = makeLocationEntry('loc4', null, ['coterminous_facility' => ['bld1'], 'map' => ['lat' => 9.0, 'lng' => 8.0]]);

    expect($resolver->resolveParkingClinicPoint($own))->toBe(['lat' => 9.0, 'lng' => 8.0])
        ->and($resolver->resolveParkingClinicPoint($child))->toBe(['lat' => 9.0, 'lng' => 8.0])
        ->and($resolver->resolveParkingClinicPoint($bare))->toBeNull()
        ->and($resolver->resolveParkingClinicPoint($linked))->toBe(['lat' => 34.7, 'lng' => -92.3]);
});
