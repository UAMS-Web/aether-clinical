<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Statamic\Taxonomies\LocalizedTerm;
use UAMSWeb\Aether\Clinical\Scopes\OntologyOverlapRegions;

/**
 * Real-entry behavior of `OntologyOverlapRegions` (UAMS-Web/uams-statamic-archive#1366) against an isolated
 * Stache: not a mocked builder.
 *
 * `regions` is a computed-only aggregate on providers/people, never stored, so it
 * cannot be a `where` target. The scope therefore routes through the authoritative
 * `regions` on `clinical_locations`: it resolves the block's region slugs to the
 * ids of locations in those regions, then constrains the ontology query IN PLACE
 * with `whereJsonOverlaps('clinical_locations', $ids)`.
 *
 * The previous implementation `->get()`-then-filtered-in-PHP and RETURNED a new
 * collection: a silent no-op, since Statamic's `Scope::apply()` is `@return void`
 * and every call site discards the return, so the outer query stayed unfiltered.
 *
 * @covers \UAMSWeb\Aether\Clinical\Scopes\OntologyOverlapRegions
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/OntologyOverlapRegionsScopeTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
});

/**
 * Apply the scope to a `people` query with the given `regions` block param and
 * return the matching slugs (mutating the query IN PLACE, ignoring any return).
 *
 * @return array<int, string>
 */
function ontologyRegionSlugs(mixed $regions): array
{
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', 'people');

    (new OntologyOverlapRegions)->apply($query, ['regions' => $regions]);

    /** @var Collection<int, Statamic\Entries\Entry> $entries */
    $entries = $query->get();

    return $entries
        ->map(function (Statamic\Entries\Entry $entry): string {
            /** @var string $slug */
            $slug = $entry->slug();

            return $slug;
        })
        ->sort()
        ->values()
        ->all();
}

beforeEach(function (): void {
    /** @var Statamic\Taxonomies\Taxonomy $regionsTaxonomy */
    $regionsTaxonomy = Taxonomy::make('regions');
    $regionsTaxonomy->title('Regions');
    $regionsTaxonomy->save();

    /** @var Statamic\Taxonomies\Term $centralTerm */
    $centralTerm = Term::make();
    $centralTerm->taxonomy('regions');
    $centralTerm->slug('central-arkansas');
    /** @var LocalizedTerm $centralTermLocalized */
    $centralTermLocalized = $centralTerm->inDefaultLocale();
    $centralTermLocalized->data(['title' => 'Central Arkansas']);

    $centralTerm->saveQuietly();

    /** @var Statamic\Taxonomies\Term $northwestTerm */
    $northwestTerm = Term::make();
    $northwestTerm->taxonomy('regions');
    $northwestTerm->slug('northwest-arkansas');
    /** @var LocalizedTerm $northwestTermLocalized */
    $northwestTermLocalized = $northwestTerm->inDefaultLocale();
    $northwestTermLocalized->data(['title' => 'Northwest Arkansas']);

    $northwestTerm->saveQuietly();

    $clinicalLocations = CollectionFacade::make('clinical_locations');
    $clinicalLocations->title('Clinical Locations');
    $clinicalLocations->save();

    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->save();

    // `regions` term field is authoritative on the location; `clinical_locations`
    // entries field points a provider at its locations.
    $locationBlueprint = Blueprint::make('location');
    $locationBlueprint->setNamespace('collections.clinical_locations');
    $locationBlueprint->setContents([
        'tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'regions', 'field' => ['type' => 'terms', 'taxonomies' => ['regions']]],
        ]]]]],
    ]);
    $locationBlueprint->save();

    $personBlueprint = Blueprint::make('person');
    $personBlueprint->setNamespace('collections.people');
    $personBlueprint->setContents([
        'tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'clinical_locations', 'field' => ['type' => 'entries', 'collections' => ['clinical_locations']]],
        ]]]]],
    ]);
    $personBlueprint->save();

    /** @var Statamic\Entries\Entry $locCentral */
    $locCentral = Entry::make();
    /** @var Statamic\Entries\Entry $locCentral */
    $locCentral = $locCentral->collection('clinical_locations');
    /** @var Statamic\Entries\Entry $locCentral */
    $locCentral = $locCentral->slug('loc-central');
    /** @var Statamic\Entries\Entry $locCentral */
    $locCentral = $locCentral->data(['title' => 'Central Clinic', 'regions' => ['central-arkansas']]);
    $locCentral->saveQuietly();

    /** @var Statamic\Entries\Entry $locNw */
    $locNw = Entry::make();
    /** @var Statamic\Entries\Entry $locNw */
    $locNw = $locNw->collection('clinical_locations');
    /** @var Statamic\Entries\Entry $locNw */
    $locNw = $locNw->slug('loc-nw');
    /** @var Statamic\Entries\Entry $locNw */
    $locNw = $locNw->data(['title' => 'NW Clinic', 'regions' => ['northwest-arkansas']]);
    $locNw->saveQuietly();

    /** @var Statamic\Entries\Entry $providerCentral */
    $providerCentral = Entry::make();
    /** @var Statamic\Entries\Entry $providerCentral */
    $providerCentral = $providerCentral->collection('people');
    /** @var Statamic\Entries\Entry $providerCentral */
    $providerCentral = $providerCentral->slug('provider-central');
    /** @var Statamic\Entries\Entry $providerCentral */
    $providerCentral = $providerCentral->data(['title' => 'Dr Central', 'clinical_locations' => [$locCentral->id()]]);
    $providerCentral->saveQuietly();

    /** @var Statamic\Entries\Entry $providerNw */
    $providerNw = Entry::make();
    /** @var Statamic\Entries\Entry $providerNw */
    $providerNw = $providerNw->collection('people');
    /** @var Statamic\Entries\Entry $providerNw */
    $providerNw = $providerNw->slug('provider-nw');
    /** @var Statamic\Entries\Entry $providerNw */
    $providerNw = $providerNw->data(['title' => 'Dr NW', 'clinical_locations' => [$locNw->id()]]);
    $providerNw->saveQuietly();
});

it('narrows providers to those whose locations overlap the requested region', function (): void {
    expect(ontologyRegionSlugs('central-arkansas'))->toBe(['provider-central']);
});

it('accepts a prefixed region reference and a comma-joined string', function (): void {
    expect(ontologyRegionSlugs('regions::central-arkansas,regions::northwest-arkansas'))
        ->toBe(['provider-central', 'provider-nw']);
});

it('accepts a region slug array', function (): void {
    expect(ontologyRegionSlugs(['northwest-arkansas']))->toBe(['provider-nw']);
});

it('returns no providers when no location sits in the requested region', function (): void {
    expect(ontologyRegionSlugs('nonexistent-region'))->toBe([]);
});

it('leaves the query unfiltered when no region is provided', function (): void {
    expect(ontologyRegionSlugs(''))->toBe(['provider-central', 'provider-nw']);
});

it('leaves the query unfiltered for a region reference that names no region', function (): void {
    expect(ontologyRegionSlugs('regions::'))->toBe(['provider-central', 'provider-nw']);
});

it('leaves the query unfiltered for a region value that is neither a string nor a list', function (): void {
    expect(ontologyRegionSlugs(7))->toBe(['provider-central', 'provider-nw']);
});

it('leaves the query unfiltered when every listed region is non-scalar noise', function (): void {
    expect(ontologyRegionSlugs([['central-arkansas'], null]))->toBe(['provider-central', 'provider-nw']);
});

it('reads a scalar region from a list and drops non-scalar noise beside it', function (): void {
    expect(ontologyRegionSlugs([12, ['central-arkansas'], 'regions::northwest-arkansas']))->toBe(['provider-nw']);
});

it('matches a location whose stored region is a prefixed term reference', function (): void {
    /** @var Statamic\Entries\Entry $locSe */
    $locSe = Entry::make();
    /** @var Statamic\Entries\Entry $locSe */
    $locSe = $locSe->collection('clinical_locations');
    /** @var Statamic\Entries\Entry $locSe */
    $locSe = $locSe->slug('loc-se');
    /** @var Statamic\Entries\Entry $locSe */
    $locSe = $locSe->data(['title' => 'SE Clinic', 'regions' => ['regions::southeast-arkansas']]);
    $locSe->saveQuietly();

    /** @var Statamic\Entries\Entry $providerSe */
    $providerSe = Entry::make();
    /** @var Statamic\Entries\Entry $providerSe */
    $providerSe = $providerSe->collection('people');
    /** @var Statamic\Entries\Entry $providerSe */
    $providerSe = $providerSe->slug('provider-se');
    /** @var Statamic\Entries\Entry $providerSe */
    $providerSe = $providerSe->data(['title' => 'Dr SE', 'clinical_locations' => [$locSe->id()]]);
    $providerSe->saveQuietly();

    expect(ontologyRegionSlugs('southeast-arkansas'))->toBe(['provider-se']);
});

it('finds an entry by the region its location takes from its parent or keeps in a building with none (UAMS-Web/aether-clinical#606)', function (string $collection): void {
    if (CollectionFacade::findByHandle($collection) === null) {
        $made = mustBe(Statamic\Entries\Collection::class, CollectionFacade::make($collection), 'the collection');
        $made->save();
    }

    $save = static function (string $in, string $id, array $data): void {
        $entry = mustBe(Statamic\Entries\Entry::class, Entry::make(), 'an entry');
        $entry->collection($in);
        // Only a location inherits, and which blueprint is the default depends on the platform
        if ($in === 'clinical_locations') {
            $entry->blueprint('location');
        }

        $entry->id($id);
        $entry->slug($id);
        $entry->data(['title' => $id, ...$data]);
        $entry->saveQuietly();
    };
    $save('points_of_interest', 'plain-building', []);
    $save('clinical_locations', 'parent', ['regions' => ['delta']]);
    $save('clinical_locations', 'child', []);
    $save('clinical_locations', 'in-building', ['facility_query' => true, 'facility' => 'plain-building', 'regions' => ['delta']]);
    $save('clinical_locations', 'elsewhere', ['regions' => ['ozarks']]);

    $locations = mustBe(Statamic\Entries\Collection::class, CollectionFacade::findByHandle('clinical_locations'), 'the locations');
    $locations->structureContents(['root' => false]);
    $locations->save();

    $tree = mustBe(CollectionTree::class, mustBe(CollectionStructure::class, $locations->structure(), 'the structure')->in('default'), 'the tree');
    $tree->tree([['entry' => 'parent', 'children' => [['entry' => 'child']]], ['entry' => 'in-building'], ['entry' => 'elsewhere']]);
    $tree->saveQuietly();
    Blink::flush();

    $save($collection, 'at-child', ['clinical_locations' => ['child']]);
    $save($collection, 'at-building', ['clinical_locations' => ['in-building']]);
    $save($collection, 'at-elsewhere', ['clinical_locations' => ['elsewhere']]);

    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', $collection);
    (new OntologyOverlapRegions)->apply($query, ['regions' => 'delta']);

    $ids = mustBe(Collection::class, $query->pluck('id'), 'the ids');

    expect($ids->sort()->values()->all())->toBe(['at-building', 'at-child']);
})->with(['providers' => 'people', 'areas of expertise' => 'clinical_expertise']);

it('returns the query it was given', function (): void {
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', 'people');

    expect((new OntologyOverlapRegions)->apply($query, ['regions' => 'central-arkansas']))->toBe($query);
});
