<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Search;
use Statamic\Search\Index;
use Statamic\Search\UpdateItemIndexes;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Structures\Page;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionDocument;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionProvider;

/**
 * Keeps the synthetic Area-of-Expertise section documents (UAMS-Web/uams-statamic-archive#1527) fresh when their
 * source AoE entry changes, because the `local` driver's own reindex
 * ({@see UpdateItemIndexes}) only tracks the saved Entry: never the
 * derived {@see AreaOfExpertiseSectionDocument}s that {@see AreaOfExpertiseSectionProvider}
 * synthesizes from it.
 *
 * On every AoE save it removes all of that entry's section documents and re-inserts the
 * currently valid ones, so adding/removing a section's source items, toggling `searchable`,
 * or (un)publishing the AoE is reflected in search; on delete it removes them. Saving or
 * deleting a location or an area that other AoEs list resyncs those AoEs too, because
 * "Editors Only" on the related entry can empty their section. Each resync is a
 * delete-then-reinsert: idempotent and bounded (five sections an AoE), and the actual index
 * write happens off the request via the driver's queued insert job.
 *
 * Saving a child AoE also resyncs its parent, whose `specialties` section lists it through the
 * collection structure. {@see SyncParentAreaSectionsOnTreeSave} covers a change to the
 * structure itself: a move, a new child, or a delete, which takes the entry out of the tree first.
 */
final class SyncAreaOfExpertiseSectionSearchIndex implements ShouldQueue
{
    /**
     * The search indexes this provider is registered into (config/statamic/search.php). Extend
     * this if the `clinical_expertise_section:*` searchable is added to another index.
     *
     * @var list<string>
     */
    // A constant expression is never a covered line, so the mutation runner skips it as
    // uncovered. Applied by hand, removing the one item fails 3 tests in
    // SyncAreaOfExpertiseSectionSearchIndexTest.
    // @pest-mutate-ignore: RemoveArrayItem
    private const array INDEXES = ['default'];

    /**
     * The collection of the locations an AoE lists.
     */
    private const string LOCATIONS = 'clinical_locations';

    /**
     * @param  AreaOfExpertiseSectionProvider  $provider  Computes an AoE's valid section references.
     */
    public function __construct(
        private readonly AreaOfExpertiseSectionProvider $provider
    ) {}

    /**
     * Only queue this listener for an Area-of-Expertise or location save/delete. `EntrySaved` and
     * `EntryDeleted` fire for every collection site-wide, so gating here (Laravel consults
     * `shouldQueue()` before enqueuing) keeps any other save, including bulk imports, from
     * pushing a no-op `CallQueuedListener` job, while a qualifying save still reindexes
     * off-request.
     */
    public function shouldQueue(EntrySaved|EntryDeleted $event): bool
    {
        return $this->relationshipField($event->entry) !== null;
    }

    /**
     * Resync or purge the section documents an edited entry affects, across the indexes.
     */
    public function handle(EntrySaved|EntryDeleted $event): void
    {
        $entry = $event->entry;
        $field = $this->relationshipField($entry);
        // relationshipField() names nothing for anything that is not an entry, so the first
        // operand is for phpstan.
        // @pest-mutate-ignore: InstanceOfToTrue
        if (! $entry instanceof Entry || $field === null) {
            return;
        }

        $id = $entry->id();
        if (! \is_string($id)) {
            return;
        }

        // An edited AoE has its own documents rewritten, or purged on delete, and its parent's
        $areas = [];
        if ($this->isAreaOfExpertise($entry)) {
            $areas[$id] = [$entry, $event instanceof EntryDeleted];

            $parent = $entry->parent();
            $parentArea = $parent instanceof Page ? $this->area($parent->id()) : null;
            if ($parentArea !== null) {
                $areas[$parentArea[0]] = [$parentArea[1], false];
            }
        }

        // Every AoE that lists the entry has its documents rewritten
        foreach ($this->areasListing($field, $id) as $areaId => $area) {
            $areas[$areaId] ??= [$area, false];
        }

        $this->write($areas);
    }

    /**
     * Rewrite the section documents of the AoEs with the ids given.
     *
     * @param  list<string>  $ids
     */
    public function resync(array $ids): void
    {
        $areas = [];
        foreach ($ids as $id) {
            $area = $this->area($id);
            if ($area !== null) {
                $areas[$area[0]] = [$area[1], false];
            }
        }

        $this->write($areas);
    }

    /**
     * The AoE with an id, as its id and entry, or null when there is none.
     *
     * @return array{string, Entry}|null
     */
    private function area(mixed $id): ?array
    {
        if (! \is_string($id)) {
            return null;
        }

        $area = EntryFacade::find($id);

        return $area instanceof Entry && $this->isAreaOfExpertise($area) ? [$id, $area] : null;
    }

    /**
     * Rewrite, or purge, the section documents of each AoE in every index.
     *
     * @param  array<string, array{Entry, bool}>  $areas  Each AoE and whether it is being removed, keyed by id
     */
    private function write(array $areas): void
    {
        if ($areas === []) {
            return;
        }

        foreach (self::INDEXES as $indexHandle) {
            /** @var Index $index */
            $index = Search::index($indexHandle);

            // Only maintain an already-built index incrementally; if it has not been built yet,
            // the next query's ensureExists() rebuilds it in full from the provider.
            // The list holds one index, so ending the loop and going on to the next end it
            // alike.
            // @pest-mutate-ignore: ContinueToBreak
            if (! $index->exists()) {
                continue;
            }

            foreach ($areas as $areaId => [$area, $removing]) {
                $this->sync($index, (string) $areaId, $area, $removing);
            }
        }
    }

    /**
     * Remove every section document of one AoE from an index, then, unless the AoE is being
     * removed, insert the currently valid ones.
     */
    private function sync(Index $index, string $id, Entry $area, bool $removing): void
    {
        // Remove every possible section document for this AoE (idempotent) so an emptied
        // section, a toggled-off `searchable`, an unpublish, or a delete drops its stale docs.
        foreach (ClinicalExpertiseSectionResolver::tokens() as $token) {
            // A delete reads only the reference, built from the id and the token, so the
            // title, URL and site are never read.
            $index->delete(new AreaOfExpertiseSectionDocument(
                $id,
                $token,
                // @pest-mutate-ignore: EmptyStringToNotEmpty
                '',
                // @pest-mutate-ignore: EmptyStringToNotEmpty
                '',
                // @pest-mutate-ignore: EmptyStringToNotEmpty
                '',
            ));
        }

        if ($removing) {
            return;
        }

        foreach ($this->provider->sectionReferencesFor($area) as $reference) {
            $index->insert($reference);
        }
    }

    /**
     * The AoEs whose relationship field lists the entry, keyed by id.
     *
     * @return array<string, Entry>
     */
    private function areasListing(string $field, string $id): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', AreaOfExpertiseSectionProvider::COLLECTION);
        $query->whereJsonContains($field, $id);

        /** @var EntryCollection<int, Entry> $entries */
        $entries = $query->get();

        $areas = [];
        foreach ($entries as $area) {
            $areaId = $area->id();
            if (\is_string($areaId)) {
                $areas[$areaId] = $area;
            }
        }

        return $areas;
    }

    /**
     * The AoE field that lists entries of the event entry's collection, or null when AoEs list
     * none of them.
     */
    private function relationshipField(mixed $entry): ?string
    {
        if ($this->isAreaOfExpertise($entry)) {
            return 'clinical_expertise_related';
        }

        return $this->collectionHandle($entry) === self::LOCATIONS ? 'clinical_locations' : null;
    }

    /**
     * Whether an event's entry is an Area of Expertise.
     */
    private function isAreaOfExpertise(mixed $entry): bool
    {
        return $this->collectionHandle($entry) === AreaOfExpertiseSectionProvider::COLLECTION;
    }

    /**
     * The handle of an event entry's collection: the collection facade is loosely typed, so it
     * is narrowed before the handle is read.
     */
    private function collectionHandle(mixed $entry): ?string
    {
        if (! $entry instanceof Entry) {
            return null;
        }

        /** @var Collection|null $collection */
        $collection = $entry->collection();
        $handle = $collection?->handle();

        return \is_string($handle) ? $handle : null;
    }
}
