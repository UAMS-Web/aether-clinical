<?php

declare(strict_types=1);

use Statamic\Facades\Term;
use Statamic\Taxonomies\LocalizedTerm;
use Statamic\Taxonomies\TermCollection;
use UAMSWeb\Aether\Clinical\Locations\CountyRegionMap;
use UAMSWeb\Aether\Clinical\ServiceProvider;

/**
 * Coverage for the county -> region inversion of the `regions` taxonomy
 * (UAMSWeb\Aether\Clinical\Locations\CountyRegionMap, UAMS-Web/uams-statamic-archive#962). Asserts the spot
 * samples the acceptance criteria require against region terms built here with the counties each region
 * covers: representative Arkansas counties resolve to the region their `counties_covered` membership
 * defines. The host's `regions` taxonomy is not read; its terms are doubles.
 *
 * @command  vendor/bin/pest tests/Integration/Locations/CountyRegionMapTest.php
 */
covers(CountyRegionMap::class, ServiceProvider::class);

/**
 * Serve the region terms the sample counties belong to.
 */
function serveSampleRegions(): void
{
    Term::shouldReceive('whereTaxonomy')->once()->with('regions')->andReturn(TermCollection::make([
        countyRegionTerm('central-arkansas', ['Pulaski County', 'Saline County']),
        countyRegionTerm('northeast-arkansas', ['Clay County']),
        countyRegionTerm('northwest-arkansas', ['Baxter County']),
        countyRegionTerm('southeast-arkansas', ['Arkansas County']),
        countyRegionTerm('southwest-arkansas', ['Calhoun County']),
    ]));
}

it('shares one map across the process, so a bulk import builds it once', function (): void {
    expect(app(CountyRegionMap::class))->toBe(app(CountyRegionMap::class));
});

it('maps representative Arkansas counties to their region term', function (): void {
    serveSampleRegions();

    $map = new CountyRegionMap;

    expect($map->regionSlugForCountyName('Pulaski County'))->toBe('central-arkansas')
        ->and($map->regionSlugForCountyName('Clay County'))->toBe('northeast-arkansas')
        ->and($map->regionSlugForCountyName('Baxter County'))->toBe('northwest-arkansas')
        ->and($map->regionSlugForCountyName('Arkansas County'))->toBe('southeast-arkansas')
        ->and($map->regionSlugForCountyName('Calhoun County'))->toBe('southwest-arkansas');
});

it('matches county names case- and whitespace-insensitively', function (): void {
    serveSampleRegions();

    expect((new CountyRegionMap)->regionSlugForCountyName('  pulaski   COUNTY '))->toBe('central-arkansas');
});

it('returns null for a county not covered by any region', function (): void {
    serveSampleRegions();

    expect((new CountyRegionMap)->regionSlugForCountyName('Nowhere County'))->toBeNull();
});

/**
 * A region term double with the given slug and covered counties.
 */
function countyRegionTerm(mixed $slug, mixed $counties): LocalizedTerm
{
    $term = Mockery::mock(LocalizedTerm::class);
    $term->shouldReceive('slug')->andReturn($slug);
    $term->shouldReceive('get')->with('counties_covered')->andReturn($counties);

    return $term;
}

it('builds the map only from region terms with a slug and a county list', function (): void {
    Term::shouldReceive('whereTaxonomy')->once()->with('regions')->andReturn(TermCollection::make([
        'not a term',
        countyRegionTerm(42, ['Pulaski']),
        countyRegionTerm('', ['Saline']),
        countyRegionTerm('no-counties', 'Faulkner'),
        countyRegionTerm('central', ['  Lonoke  ', '', '   ', 7, 'Perry']),
    ]));

    $map = new CountyRegionMap;

    expect($map->regionSlugForCountyName('Lonoke'))->toBe('central')
        ->and($map->regionSlugForCountyName('perry'))->toBe('central')
        ->and($map->regionSlugForCountyName('Pulaski'))->toBeNull()
        ->and($map->regionSlugForCountyName('Saline'))->toBeNull()
        ->and($map->regionSlugForCountyName('Faulkner'))->toBeNull()
        // A blank county is skipped, so a blank lookup finds nothing.
        ->and($map->regionSlugForCountyName(''))->toBeNull()
        ->and($map->regionSlugForCountyName('   '))->toBeNull();
});
