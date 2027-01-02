<?php

declare(strict_types=1);

use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Event;
use Statamic\Entries\Collection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Scopes\ClinicalResourcesArchiveFilter;
use UAMSWeb\Aether\Clinical\Scopes\ExpertiseByAssociatedOntologySearch;
use UAMSWeb\Aether\Clinical\Scopes\FadBlockChoices;
use UAMSWeb\Aether\Clinical\Scopes\OntologyOverlapRegions;
use UAMSWeb\Aether\Clinical\Tags\ClinicalResourceFacets;

/**
 * The id lookups inside the clinical scopes read the Stache indexes, so none of them loads
 * the entries it looks through (UAMS-Web/aether-clinical#388).
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/ScopeLookupsReadTheIndexTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');

    foreach (['clinical_expertise', 'clinical_conditions', 'clinical_services', 'clinical_locations', 'clinical_resources', 'people'] as $handle) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->save();
    }

    scopeLookupEntry('clinical_resources', 'guide', ['title' => 'Guide', 'clinical_locations' => ['main']]);
    scopeLookupEntry('clinical_conditions', 'asthma', ['title' => 'Asthma']);
    scopeLookupEntry('clinical_services', 'knee', ['title' => 'Knee Replacement']);
    scopeLookupEntry('clinical_locations', 'main', ['title' => 'Main', 'regions' => ['central'], 'location_types' => ['clinic']]);
});

/**
 * Save one published entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function scopeLookupEntry(string $collection, string $slug, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($slug);
    $entry->slug($slug);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Apply a scope to a fresh query over a collection.
 *
 * @param  array<string, mixed>  $values
 */
function applyScopeLookup(Scope $scope, string $collection, array $values): EntryQueryBuilder
{
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', $collection);

    $scope->apply($query, $values);

    return $query;
}

it('looks up its ids without loading an entry', function (Scope $scope, string $collection, array $values, string $lookedThrough): void {
    /** @var array<string, mixed> $values */
    // The first run builds the indexes, which does read entries
    applyScopeLookup($scope, $collection, $values);

    $loaded = 0;
    Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$loaded, $lookedThrough): void {
        if (str_starts_with($event->key, 'stache::items::entries::'.$lookedThrough.'::')) {
            $loaded++;
        }
    });

    applyScopeLookup($scope, $collection, $values);

    expect($loaded)->toBe(0);

    // Control: the listener does see an entry being loaded
    /** @var EntryQueryBuilder $control */
    $control = Entry::query();
    $control->where('collection', $lookedThrough);
    $control->get();

    expect($loaded)->toBeGreaterThan(0);
})->with([
    'archive search, conditions' => [new ExpertiseByAssociatedOntologySearch, 'clinical_expertise', ['q' => 'asthma'], 'clinical_conditions'],
    'archive search, services' => [new ExpertiseByAssociatedOntologySearch, 'clinical_expertise', ['q' => 'knee'], 'clinical_services'],
    'block filters' => [new FadBlockChoices, 'clinical_locations', ['fad_collection' => 'clinical_locations', 'fad_types' => 'clinic'], 'clinical_locations'],
    'block region filter' => [new FadBlockChoices, 'clinical_locations', ['fad_collection' => 'clinical_locations', 'fad_regions' => 'central'], 'clinical_locations'],
    'resource filters' => [fn () => app(ClinicalResourcesArchiveFilter::class), 'clinical_resources', ['q' => 'guide', 'location' => 'main'], 'clinical_resources'],
    'region filter' => [new OntologyOverlapRegions, 'people', ['regions' => 'central'], 'clinical_locations'],
]);

it('builds the resource filter options without loading an entry (UAMS-Web/aether-clinical#383)', function (): void {
    // The first run builds the indexes, which does read entries
    new ClinicalResourceFacets()->locations();

    $loaded = 0;
    Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$loaded): void {
        if (str_starts_with($event->key, 'stache::items::entries::clinical_locations::')) {
            $loaded++;
        }
    });

    expect(new ClinicalResourceFacets()->locations())->toBe([['slug' => 'main', 'title' => 'Main']])
        ->and($loaded)->toBe(0);
});
