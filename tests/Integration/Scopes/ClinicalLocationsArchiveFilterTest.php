<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Query\Builder;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Locations\LocationInheritedAddressService;
use UAMSWeb\Aether\Clinical\Scopes\ClinicalLocationsArchiveFilter;

/**
 * Real-entry behavior of `ClinicalLocationsArchiveFilter` against an isolated Stache
 * (UAMS-Web/aether-clinical#94): the `q`, `region` and `type` parameters, alone and
 * combined, blank and malformed values, prefixed slugs, and the empty result.
 *
 * Regions come from the real `LocationInheritedAddressService`, which reads a
 * location's stored `regions` when it is not contained within a facility.
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/ClinicalLocationsArchiveFilterTest.php
 */
uses(MockeryPHPUnitIntegration::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical-locations-archive-filter');

    $collection = CollectionFacade::make('clinical_locations');
    $collection->title('Clinical Locations');
    $collection->save();

    $other = CollectionFacade::make('pages');
    $other->title('Pages');
    $other->save();

    clinicalLocationsArchiveFilterEntry('clinical_locations', 'downtown-clinic', [
        'title' => 'Downtown Family Clinic',
        'regions' => ['central-arkansas'],
        'location_types' => ['clinic', 'location_types::pharmacy'],
    ]);
    clinicalLocationsArchiveFilterEntry('clinical_locations', 'ozark-hospital', [
        'title' => 'Ozark Hospital',
        'regions' => ['regions::northwest-arkansas'],
        'location_types' => ' hospital ',
    ]);
    clinicalLocationsArchiveFilterEntry('clinical_locations', 'river-clinic', [
        'title' => 'River Clinic',
        'regions' => ['northwest-arkansas', 'central-arkansas'],
        // Noise before the real type: each item is skipped, and the loop carries on to the type.
        'location_types' => [7, '', '  ', 'clinic'],
    ]);
    clinicalLocationsArchiveFilterEntry('clinical_locations', 'untitled', [
        'title' => ['not', 'a', 'string'],
        'regions' => ['central-arkansas'],
    ]);
    // Same title words in another collection: the scope reads only `clinical_locations`.
    clinicalLocationsArchiveFilterEntry('pages', 'clinic-page', [
        'title' => 'Clinic Page',
        'regions' => ['central-arkansas'],
        'location_types' => ['clinic'],
    ]);
});

/**
 * Save one entry quietly.
 *
 * @param  array<string, mixed>  $data
 */
function clinicalLocationsArchiveFilterEntry(string $collection, string $slug, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection($collection);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($slug);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Apply the scope to a `clinical_locations` query and return the matching slugs, sorted.
 *
 * @param  array<string, mixed>  $values
 * @param  bool  $asBag  Pass the parameters as an `ArrayAccess` bag, as the collection tag does, instead of an array.
 * @return list<string>
 */
function clinicalLocationsArchiveFilterSlugs(array $values, bool $asBag = false): array
{
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', 'clinical_locations');

    new ClinicalLocationsArchiveFilter(app(LocationInheritedAddressService::class))->apply($query, $asBag ? new ArrayObject($values) : $values);

    /** @var Collection<int, Statamic\Entries\Entry> $entries */
    $entries = $query->get();

    /** @var list<string> $slugs */
    $slugs = $entries->map(function (Statamic\Entries\Entry $entry): string {
        $slug = $entry->slug();

        return is_string($slug) ? $slug : '';
    })->sort()->values()->all();

    return $slugs;
}

it('leaves the query unfiltered with no parameters', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs([]))->toBe(['downtown-clinic', 'ozark-hospital', 'river-clinic', 'untitled']);
});

it('treats blank, whitespace and non-string parameters as no constraint', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['q' => '   ', 'region' => true, 'type' => ['clinic']]))
        ->toBe(['downtown-clinic', 'ozark-hospital', 'river-clinic', 'untitled']);
});

it('matches the title case-insensitively and trims the search term', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['q' => '  CLINIC ']))->toBe(['downtown-clinic', 'river-clinic']);
});

it('matches part of a title', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['q' => 'hosp']))->toBe(['ozark-hospital']);
});

it('filters by a resolved region alone', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['region' => 'northwest-arkansas']))->toBe(['ozark-hospital', 'river-clinic']);
});

it('accepts a taxonomy-prefixed region', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['region' => 'regions::central-arkansas']))
        ->toBe(['downtown-clinic', 'river-clinic', 'untitled']);
});

it('filters by a location type alone, from a list or a bare value', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['type' => 'clinic']))->toBe(['downtown-clinic', 'river-clinic'])
        ->and(clinicalLocationsArchiveFilterSlugs(['type' => 'hospital']))->toBe(['ozark-hospital']);
});

it('matches a prefixed stored type and a prefixed requested type', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['type' => 'pharmacy']))->toBe(['downtown-clinic'])
        ->and(clinicalLocationsArchiveFilterSlugs(['type' => 'location_types::pharmacy']))->toBe(['downtown-clinic']);
});

it('requires every given parameter to match', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['q' => 'clinic', 'region' => 'northwest-arkansas']))->toBe(['river-clinic'])
        ->and(clinicalLocationsArchiveFilterSlugs(['region' => 'central-arkansas', 'type' => 'clinic']))->toBe(['downtown-clinic', 'river-clinic'])
        ->and(clinicalLocationsArchiveFilterSlugs(['q' => 'downtown', 'region' => 'central-arkansas', 'type' => 'hospital']))->toBe([]);
});

it('empties the listing when nothing matches', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['q' => 'no such place']))->toBe([])
        ->and(clinicalLocationsArchiveFilterSlugs(['region' => 'southeast-arkansas']))->toBe([])
        ->and(clinicalLocationsArchiveFilterSlugs(['type' => 'lab']))->toBe([]);
});

it('reads the parameters from an ArrayAccess bag', function (): void {
    expect(clinicalLocationsArchiveFilterSlugs(['region' => 'northwest-arkansas', 'type' => 'hospital'], true))
        ->toBe(['ozark-hospital']);
});

/**
 * The id of the entry with a slug in a collection.
 */
function clinicalLocationsArchiveFilterId(string $collection, string $slug): string
{
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', $collection);
    $query->where('slug', $slug);

    $entry = $query->first();
    $id = $entry instanceof Statamic\Entries\Entry ? $entry->id() : null;

    return is_string($id) ? $id : '';
}

/**
 * Apply the scope to a query builder mock.
 *
 * @param  array<string, mixed>  $values
 */
function clinicalLocationsArchiveFilterApply(Builder $query, array $values): void
{
    new ClinicalLocationsArchiveFilter(app(LocationInheritedAddressService::class))->apply($query, $values);
}

it('adds no id constraint at all when no parameter is given', function (): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldNotReceive('whereIn');

    clinicalLocationsArchiveFilterApply($query, ['q' => '', 'region' => '', 'type' => '']);
});

it('constrains to the no-match sentinel when nothing matches', function (): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->with('id', ['__no_matching_clinical_location__']);

    clinicalLocationsArchiveFilterApply($query, ['type' => 'lab']);
});

it('constrains to the ids of matching locations only, not to entries in other collections', function (): void {
    $expected = [
        clinicalLocationsArchiveFilterId('clinical_locations', 'downtown-clinic'),
        clinicalLocationsArchiveFilterId('clinical_locations', 'river-clinic'),
    ];
    sort($expected);
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->with('id', Mockery::on(function (mixed $ids) use ($expected): bool {
        if (! is_array($ids)) {
            return false;
        }
        sort($ids);

        return $ids === $expected;
    }));

    clinicalLocationsArchiveFilterApply($query, ['type' => 'clinic']);
});

it('compares regions and types as exact strings, never loosely', function (): void {
    // `'10' == '1e1'` is true under a loose comparison, so a loose match would include this location.
    clinicalLocationsArchiveFilterEntry('clinical_locations', 'numeric-clinic', [
        'title' => 'Numeric Clinic',
        'regions' => ['1e1'],
        'location_types' => ['1e1'],
    ]);

    expect(clinicalLocationsArchiveFilterSlugs(['region' => '10']))->toBe([])
        ->and(clinicalLocationsArchiveFilterSlugs(['type' => '10']))->toBe([])
        ->and(clinicalLocationsArchiveFilterSlugs(['region' => '1e1', 'type' => '1e1']))->toBe(['numeric-clinic']);
});
