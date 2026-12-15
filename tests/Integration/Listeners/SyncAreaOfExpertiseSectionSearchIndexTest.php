<?php

declare(strict_types=1);

use Mockery\MockInterface;
use Statamic\Entries\Collection;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Search;
use Statamic\Search\Index;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
use UAMSWeb\Aether\Clinical\Listeners\SyncAreaOfExpertiseSectionSearchIndex;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionDocument;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionProvider;

/**
 * Coverage for the reindex-on-save/delete sync of the synthetic Area-of-Expertise section
 * search documents (UAMS-Web/uams-statamic-archive#1527). The `local` driver's search JSON lives in shared, non-isolated
 * storage, so this drives the listener with a real AoE entry + the real provider but a mocked
 * search index: asserting the exact delete/insert calls without writing an index file.
 *
 * Accepted equivalents, annotated in the listener: the `instanceof Entry` guard that
 * isAreaOfExpertise() repeats, `continue` turned to `break` in a loop over one index,
 * and the three blank strings a delete document carries but never reads. The one-item
 * index list is a constant, which the mutation runner skips as uncovered; removing
 * the item by hand fails 3 tests here.
 *
 * @command  vendor/bin/pest tests/Integration/Listeners/SyncAreaOfExpertiseSectionSearchIndexTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
});

beforeEach(function (): void {
    /** @var Collection $expertise */
    $expertise = CollectionFacade::make('clinical_expertise');
    /** @var Collection $expertise */
    $expertise = $expertise->title('Areas of Expertise');
    /** @var Collection $expertise */
    $expertise = $expertise->routes('{slug}');
    /** @var Collection $expertise */
    $expertise = $expertise->structureContents(['root' => false]);
    $expertise->save();

    /** @var Collection $locations */
    $locations = CollectionFacade::make('clinical_locations');
    /** @var Collection $locations */
    $locations = $locations->title('Clinical Locations');
    $locations->save();

    /** @var Statamic\Fields\Blueprint $expertiseBlueprint */
    $expertiseBlueprint = Blueprint::make('clinical_expertise');
    /** @var Statamic\Fields\Blueprint $expertiseBlueprint */
    $expertiseBlueprint = $expertiseBlueprint->setNamespace('collections.clinical_expertise');
    /** @var Statamic\Fields\Blueprint $expertiseBlueprint */
    $expertiseBlueprint = $expertiseBlueprint->setContents([
        'tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'clinical_locations', 'field' => ['type' => 'entries', 'collections' => ['clinical_locations']]],
            ['handle' => 'clinical_expertise_related', 'field' => ['type' => 'entries', 'collections' => ['clinical_expertise']]],
        ]]]]],
    ]);
    $expertiseBlueprint->save();

    /** @var Statamic\Fields\Blueprint $locationBlueprint */
    $locationBlueprint = Blueprint::make('location');
    /** @var Statamic\Fields\Blueprint $locationBlueprint */
    $locationBlueprint = $locationBlueprint->setNamespace('collections.clinical_locations');
    /** @var Statamic\Fields\Blueprint $locationBlueprint */
    $locationBlueprint = $locationBlueprint->setContents([
        'tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
        ]]]]],
    ]);
    $locationBlueprint->save();

    $this->listener = new SyncAreaOfExpertiseSectionSearchIndex(app(AreaOfExpertiseSectionProvider::class));
});

/** A published AoE with its `locations` section populated by one real location. */
function aoeWithLocations(): Statamic\Entries\Entry
{
    /** @var Statamic\Entries\Entry $location */
    $location = Entry::make();
    /** @var Statamic\Entries\Entry $location */
    $location = $location->collection('clinical_locations');
    /** @var Statamic\Entries\Entry $location */
    $location = $location->blueprint('location');
    /** @var Statamic\Entries\Entry $location */
    $location = $location->slug('main-campus');
    /** @var Statamic\Entries\Entry $location */
    $location = $location->published(true);
    /** @var Statamic\Entries\Entry $location */
    $location = $location->data(['title' => 'Main Campus']);
    $location->saveQuietly();

    /** @var Statamic\Entries\Entry $aoe */
    $aoe = Entry::make();
    /** @var Statamic\Entries\Entry $aoe */
    $aoe = $aoe->collection('clinical_expertise');
    /** @var Statamic\Entries\Entry $aoe */
    $aoe = $aoe->blueprint('clinical_expertise');
    /** @var Statamic\Entries\Entry $aoe */
    $aoe = $aoe->slug('cancer-care');
    /** @var Statamic\Entries\Entry $aoe */
    $aoe = $aoe->published(true);
    /** @var Statamic\Entries\Entry $aoe */
    $aoe = $aoe->data(['title' => 'Cancer Care', 'clinical_locations' => [$location->id()]]);
    $aoe->saveQuietly();

    return $aoe;
}

/**
 * An unsaved published entry of a collection, built one call at a time so its class stays known.
 *
 * @param  array<string, mixed>  $data
 */
function publishedEntry(string $collection, string $blueprint, string $slug, array $data): Statamic\Entries\Entry
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection($collection);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->blueprint($blueprint);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($slug);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->published(true);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data($data);

    return $entry;
}

/** The id of a saved entry. */
function savedId(Statamic\Entries\Entry $entry): string
{
    $id = $entry->id();
    if (! is_string($id)) {
        throw new LogicException('The entry has no id.');
    }

    return $id;
}

/**
 * The five `clinical_expertise_section::<id>::<token>` references a full purge deletes.
 *
 * @return array<int, string>
 */
function expectedSectionDeletes(string $id): array
{
    return array_map(
        fn (string $token): string => AreaOfExpertiseSectionDocument::reference($id, $token),
        ClinicalExpertiseSectionResolver::tokens(),
    );
}

it('queues only for an Area-of-Expertise or location save or delete', function (): void {
    $aoe = aoeWithLocations();

    /** @var Statamic\Entries\Entry $other */
    $other = Entry::make();
    /** @var Statamic\Entries\Entry $other */
    $other = $other->collection('clinical_locations');
    /** @var Statamic\Entries\Entry $other */
    $other = $other->blueprint('location');
    /** @var Statamic\Entries\Entry $other */
    $other = $other->slug('other-loc');
    /** @var Statamic\Entries\Entry $other */
    $other = $other->published(true);
    /** @var Statamic\Entries\Entry $other */
    $other = $other->data(['title' => 'Other']);
    $other->saveQuietly();

    /** @var SyncAreaOfExpertiseSectionSearchIndex $listener */
    $listener = $this->listener;

    CollectionFacade::make('pages')->save();
    $page = publishedEntry('pages', 'pages', 'about', ['title' => 'About']);

    // The listener is ShouldQueue but gates itself so an unrelated save never enqueues a no-op job.
    expect($listener->shouldQueue(new EntrySaved($aoe)))->toBeTrue()
        ->and($listener->shouldQueue(new EntryDeleted($aoe)))->toBeTrue()
        ->and($listener->shouldQueue(new EntrySaved($other)))->toBeTrue()
        ->and($listener->shouldQueue(new EntryDeleted($other)))->toBeTrue()
        ->and($listener->shouldQueue(new EntrySaved($page)))->toBeFalse();
});

it('queues nothing for a delete whose payload is not an entry', function (): void {
    /** @var SyncAreaOfExpertiseSectionSearchIndex $listener */
    $listener = $this->listener;

    expect($listener->shouldQueue(new EntryDeleted(new stdClass)))->toBeFalse();
});

it('leaves the index alone for a location that no area lists', function (): void {
    Search::shouldReceive('index')->never();

    /** @var Statamic\Entries\Entry $location */
    $location = Entry::make();
    /** @var Statamic\Entries\Entry $location */
    $location = $location->collection('clinical_locations');
    /** @var Statamic\Entries\Entry $location */
    $location = $location->blueprint('location');
    /** @var Statamic\Entries\Entry $location */
    $location = $location->slug('main-campus');
    /** @var Statamic\Entries\Entry $location */
    $location = $location->published(true);
    /** @var Statamic\Entries\Entry $location */
    $location = $location->data(['title' => 'Main Campus']);
    $location->saveQuietly();

    /** @var SyncAreaOfExpertiseSectionSearchIndex $listener */
    $listener = $this->listener;

    $listener->handle(new EntrySaved($location));
});

it('does nothing until the index has been built', function (): void {
    $index = Mockery::mock(Index::class);
    $index->shouldReceive('exists')->once()->andReturn(false);
    $index->shouldReceive('delete')->never();
    $index->shouldReceive('insert')->never();
    Search::shouldReceive('index')->with('default')->once()->andReturn($index);

    /** @var SyncAreaOfExpertiseSectionSearchIndex $listener */
    $listener = $this->listener;

    $listener->handle(new EntrySaved(aoeWithLocations()));
});

it('purges every section document then re-inserts the valid ones on save', function (): void {
    $aoe = aoeWithLocations();
    /** @var string $aoeId */
    $aoeId = $aoe->id();
    $deletes = expectedSectionDeletes($aoeId);

    $index = Mockery::mock(Index::class);
    $index->shouldReceive('exists')->once()->andReturn(true);
    // Every possible section document for this AoE is deleted (an idempotent purge).
    $index->shouldReceive('delete')
        ->with(Mockery::on(fn ($doc): bool => $doc instanceof AreaOfExpertiseSectionDocument
            && in_array($doc->getSearchReference(), $deletes, true)))
        ->times(count($deletes));
    // Then only the currently valid section reference (the populated `locations`) is re-inserted.
    $index->shouldReceive('insert')->with('clinical_expertise_section::'.$aoeId.'::locations')->once();
    Search::shouldReceive('index')->with('default')->once()->andReturn($index);

    /** @var SyncAreaOfExpertiseSectionSearchIndex $listener */
    $listener = $this->listener;

    $listener->handle(new EntrySaved($aoe));
});

it('purges every section document and inserts nothing on delete', function (): void {
    $aoe = aoeWithLocations();
    /** @var string $aoeId */
    $aoeId = $aoe->id();
    $deletes = expectedSectionDeletes($aoeId);

    $index = Mockery::mock(Index::class);
    $index->shouldReceive('exists')->once()->andReturn(true);
    $index->shouldReceive('delete')
        ->with(Mockery::on(fn ($doc): bool => $doc instanceof AreaOfExpertiseSectionDocument
            && in_array($doc->getSearchReference(), $deletes, true)))
        ->times(count($deletes));
    $index->shouldReceive('insert')->never();
    Search::shouldReceive('index')->with('default')->once()->andReturn($index);

    /** @var SyncAreaOfExpertiseSectionSearchIndex $listener */
    $listener = $this->listener;

    $listener->handle(new EntryDeleted($aoe));
});

/** A mocked index that expects the five deletes of each area, and no other delete. */
function indexPurging(string ...$areaIds): MockInterface
{
    $deletes = array_merge(...array_map(expectedSectionDeletes(...), $areaIds));
    $index = Mockery::mock(Index::class);
    $index->shouldReceive('exists')->once()->andReturn(true);
    $index->shouldReceive('delete')
        ->with(Mockery::on(fn ($doc): bool => $doc instanceof AreaOfExpertiseSectionDocument
            && in_array($doc->getSearchReference(), $deletes, true)))
        ->times(count($deletes));
    Search::shouldReceive('index')->with('default')->once()->andReturn($index);

    return $index;
}

/** The location an area from `aoeWithLocations()` lists. */
function locationOf(Statamic\Entries\Entry $aoe): Statamic\Entries\Entry
{
    /** @var array<int, string> $locationIds */
    $locationIds = $aoe->get('clinical_locations');
    /** @var Statamic\Entries\Entry $location */
    $location = Entry::find($locationIds[0]);

    return $location;
}

it('drops the section of an area whose only location turns "Editors Only"', function (): void {
    $aoe = aoeWithLocations();
    $location = locationOf($aoe);
    $location->set('editors_only', true);
    $location->saveQuietly();

    indexPurging(savedId($aoe))->shouldReceive('insert')->never();

    $this->listener->handle(new EntrySaved($location));
});

it('resyncs the areas that list a saved location', function (): void {
    $aoe = aoeWithLocations();

    indexPurging(savedId($aoe))
        ->shouldReceive('insert')->with('clinical_expertise_section::'.savedId($aoe).'::locations')->once();

    $this->listener->handle(new EntrySaved(locationOf($aoe)));
});

it('resyncs the area that lists a saved related area', function (): void {
    $related = publishedEntry('clinical_expertise', 'clinical_expertise', 'oncology', ['title' => 'Oncology', 'editors_only' => true]);
    $related->saveQuietly();

    $aoe = publishedEntry('clinical_expertise', 'clinical_expertise', 'cancer', [
        'title' => 'Cancer',
        'clinical_expertise_related' => [savedId($related)],
    ]);
    $aoe->saveQuietly();

    // Both areas are purged, and neither has a section left to insert
    indexPurging(savedId($related), savedId($aoe))->shouldReceive('insert')->never();

    $this->listener->handle(new EntrySaved($related));
});
