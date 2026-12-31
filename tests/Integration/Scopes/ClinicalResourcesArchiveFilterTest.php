<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Query\Builder;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Scopes\ClinicalResourcesArchiveFilter;

/**
 * Real-entry behavior of `ClinicalResourcesArchiveFilter` against an isolated Stache
 * (UAMS-Web/aether-clinical#94): the `q`, `location` and `expertise` parameters,
 * alone and combined, blank and malformed values, a slug naming no entry, stored
 * ids as a list or a bare value, and the empty result.
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/ClinicalResourcesArchiveFilterTest.php
 */
uses(MockeryPHPUnitIntegration::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical-resources-archive-filter');

    foreach (['clinical_resources', 'clinical_locations', 'clinical_expertise', 'pages'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->save();
    }

    $downtown = clinicalResourcesArchiveFilterEntry('clinical_locations', 'downtown', ['title' => 'Downtown']);
    $ozark = clinicalResourcesArchiveFilterEntry('clinical_locations', 'ozark', ['title' => 'Ozark']);
    $cardiology = clinicalResourcesArchiveFilterEntry('clinical_expertise', 'cardiology', ['title' => 'Cardiology']);
    $oncology = clinicalResourcesArchiveFilterEntry('clinical_expertise', 'oncology', ['title' => 'Oncology']);
    // A location and an area sharing a slug with a page: each facet reads its own collection.
    clinicalResourcesArchiveFilterEntry('pages', 'pediatrics', ['title' => 'Pediatrics page']);

    clinicalResourcesArchiveFilterEntry('clinical_resources', 'heart-guide', [
        'title' => 'Heart Health Guide',
        'clinical_locations' => [$downtown, $ozark],
        'clinical_expertise' => [$cardiology],
    ]);
    clinicalResourcesArchiveFilterEntry('clinical_resources', 'cancer-guide', [
        'title' => 'Cancer Care Guide',
        'clinical_locations' => $ozark,
        'clinical_expertise' => " {$oncology} ",
    ]);
    clinicalResourcesArchiveFilterEntry('clinical_resources', 'parking-map', [
        'title' => 'Parking Map',
        // Noise before the real id: each item is skipped, and the loop carries on to the id.
        'clinical_locations' => [null, ['nested'], '', '  ', 7, $downtown],
    ]);
    // A page relating to a location: only `clinical_resources` entries are candidates.
    clinicalResourcesArchiveFilterEntry('pages', 'heart-page', [
        'title' => 'Heart Page',
        'clinical_locations' => [$downtown],
    ]);
    clinicalResourcesArchiveFilterEntry('clinical_resources', 'untitled', [
        'title' => 42,
        'clinical_locations' => [$downtown],
        'clinical_expertise' => [$cardiology],
    ]);
});

/**
 * Save one entry quietly and return its id.
 *
 * @param  array<string, mixed>  $data
 */
function clinicalResourcesArchiveFilterEntry(string $collection, string $slug, array $data): string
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

    $id = $entry->id();

    return is_string($id) ? $id : '';
}

/**
 * Apply the scope to a `clinical_resources` query and return the matching slugs, sorted.
 *
 * @param  array<string, mixed>  $values
 * @param  bool  $asBag  Pass the parameters as an `ArrayAccess` bag, as the collection tag does, instead of an array.
 * @return list<string>
 */
function clinicalResourcesArchiveFilterSlugs(array $values, bool $asBag = false): array
{
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', 'clinical_resources');

    app(ClinicalResourcesArchiveFilter::class)->apply($query, $asBag ? new ArrayObject($values) : $values);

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
    expect(clinicalResourcesArchiveFilterSlugs([]))->toBe(['cancer-guide', 'heart-guide', 'parking-map', 'untitled']);
});

it('treats blank, whitespace and non-string parameters as no constraint', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['q' => '  ', 'location' => true, 'expertise' => ['cardiology']]))
        ->toBe(['cancer-guide', 'heart-guide', 'parking-map', 'untitled']);
});

it('matches the title case-insensitively and trims the search term', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['q' => '  GUIDE ']))->toBe(['cancer-guide', 'heart-guide'])
        ->and(clinicalResourcesArchiveFilterSlugs(['q' => 'park']))->toBe(['parking-map']);
});

it('filters by a location slug, from a list or a bare stored id', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['location' => 'downtown']))->toBe(['heart-guide', 'parking-map', 'untitled'])
        ->and(clinicalResourcesArchiveFilterSlugs(['location' => ' ozark ']))->toBe(['cancer-guide', 'heart-guide']);
});

it('filters by an area of expertise slug, trimming a stored id', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['expertise' => 'cardiology']))->toBe(['heart-guide', 'untitled'])
        ->and(clinicalResourcesArchiveFilterSlugs(['expertise' => 'oncology']))->toBe(['cancer-guide']);
});

it('requires every given parameter to match', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['q' => 'guide', 'location' => 'downtown']))->toBe(['heart-guide'])
        ->and(clinicalResourcesArchiveFilterSlugs(['location' => 'ozark', 'expertise' => 'oncology']))->toBe(['cancer-guide'])
        ->and(clinicalResourcesArchiveFilterSlugs(['q' => 'heart', 'location' => 'downtown', 'expertise' => 'oncology']))->toBe([]);
});

it('matches nothing when a facet slug names no entry in its collection', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['location' => 'nowhere']))->toBe([])
        ->and(clinicalResourcesArchiveFilterSlugs(['expertise' => 'pediatrics']))->toBe([])
        ->and(clinicalResourcesArchiveFilterSlugs(['location' => 'cardiology']))->toBe([])
        ->and(clinicalResourcesArchiveFilterSlugs(['q' => 'guide', 'expertise' => 'downtown']))->toBe([]);
});

it('empties the listing when a search term matches no title', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['q' => 'no such resource']))->toBe([]);
});

it('reads the parameters from an ArrayAccess bag', function (): void {
    expect(clinicalResourcesArchiveFilterSlugs(['location' => 'ozark', 'expertise' => 'cardiology'], true))
        ->toBe(['heart-guide']);
});

/**
 * The id of the entry with a slug in a collection.
 */
function clinicalResourcesArchiveFilterId(string $collection, string $slug): string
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
function clinicalResourcesArchiveFilterApply(Builder $query, array $values): void
{
    app(ClinicalResourcesArchiveFilter::class)->apply($query, $values);
}

it('adds no id constraint at all when no parameter is given', function (): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldNotReceive('whereIn');

    clinicalResourcesArchiveFilterApply($query, ['q' => '', 'location' => '', 'expertise' => '']);
});

it('constrains to the no-match sentinel when nothing matches', function (): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->with('id', ['__no_matching_clinical_resource__']);

    clinicalResourcesArchiveFilterApply($query, ['location' => 'nowhere']);
});

it('constrains to the ids of matching resources only, not to entries in other collections', function (): void {
    $expected = [
        clinicalResourcesArchiveFilterId('clinical_resources', 'heart-guide'),
        clinicalResourcesArchiveFilterId('clinical_resources', 'parking-map'),
        clinicalResourcesArchiveFilterId('clinical_resources', 'untitled'),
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

    clinicalResourcesArchiveFilterApply($query, ['location' => 'downtown']);
});

it('resolves a facet slug only within its own collection', function (): void {
    // `pediatrics` is a page, not a location: a resource relating to that page is not at a location of that name.
    clinicalResourcesArchiveFilterEntry('clinical_resources', 'odd-link', [
        'title' => 'Odd Link',
        'clinical_locations' => [clinicalResourcesArchiveFilterId('pages', 'pediatrics')],
    ]);

    expect(clinicalResourcesArchiveFilterSlugs(['location' => 'pediatrics']))->toBe([]);
});

it('compares stored ids as exact strings, never loosely', function (): void {
    // `'10' == '1e1'` is true under a loose comparison, so a loose match would include this resource.
    foreach ([['clinical_locations', 'ten', '10'], ['clinical_expertise', 'two-hundred', '200']] as [$collection, $slug, $id]) {
        /** @var Statamic\Entries\Entry $entry */
        $entry = Entry::make();
        /** @var Statamic\Entries\Entry $entry */
        $entry = $entry->id($id);
        /** @var Statamic\Entries\Entry $entry */
        $entry = $entry->collection($collection);
        /** @var Statamic\Entries\Entry $entry */
        $entry = $entry->slug($slug);
        /** @var Statamic\Entries\Entry $entry */
        $entry = $entry->data(['title' => $slug]);
        $entry->saveQuietly();
    }
    clinicalResourcesArchiveFilterEntry('clinical_resources', 'loose', [
        'title' => 'Loose',
        'clinical_locations' => ['1e1'],
        'clinical_expertise' => ['2e2'],
    ]);
    clinicalResourcesArchiveFilterEntry('clinical_resources', 'exact', [
        'title' => 'Exact',
        'clinical_locations' => [10],
        'clinical_expertise' => ['200'],
    ]);

    expect(clinicalResourcesArchiveFilterSlugs(['location' => 'ten']))->toBe(['exact'])
        ->and(clinicalResourcesArchiveFilterSlugs(['expertise' => 'two-hundred']))->toBe(['exact']);
});

it('constrains to ids as strings, a numeric one included', function (): void {
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->id('77');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection('clinical_resources');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug('numbered');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data(['title' => 'Numbered']);
    $entry->saveQuietly();

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->with('id', Mockery::on(fn (mixed $ids): bool => $ids === ['77']));

    clinicalResourcesArchiveFilterApply($query, ['q' => 'numbered']);
});
