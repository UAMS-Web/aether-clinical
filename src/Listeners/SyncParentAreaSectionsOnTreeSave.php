<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\CollectionTreeSaving;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionProvider;

/**
 * Rewrites the section search documents of every Area of Expertise that gains or loses a child
 * when the collection structure is saved: a move rewrites both parents.
 *
 * The old parents are read before the save, because the save re-reads the tree and its original
 * state then matches the new one. Bound as a singleton so both events reach one instance. Not
 * queued: only the affected parents are rewritten.
 */
final class SyncParentAreaSectionsOnTreeSave
{
    /**
     * The parents a save in progress affects.
     *
     * @var list<string>
     */
    private array $affected = [];

    /**
     * @param  SyncAreaOfExpertiseSectionSearchIndex  $sections  Writes an AoE's section documents.
     */
    public function __construct(
        private readonly SyncAreaOfExpertiseSectionSearchIndex $sections
    ) {}

    /**
     * Note the parents a save changes, then resync them once it is written.
     */
    public function handle(CollectionTreeSaving|CollectionTreeSaved $event): void
    {
        $tree = $event->tree;
        if (! $tree instanceof CollectionTree || $tree->handle() !== AreaOfExpertiseSectionProvider::COLLECTION) {
            return;
        }

        if ($event instanceof CollectionTreeSaving) {
            $this->affected = $this->changedParents($this->parents($tree->getOriginal('tree')), $this->parents($tree->tree()));

            return;
        }

        $ids = $this->affected;
        $this->affected = [];

        if ($ids !== []) {
            $this->sections->resync($ids);
        }
    }

    /**
     * The old and new parents of each area whose parent differs.
     *
     * @param  array<string, string|null>  $old  Each area's parent before the save
     * @param  array<string, string|null>  $new  Each area's parent after it
     * @return list<string>
     */
    private function changedParents(array $old, array $new): array
    {
        $affected = [];
        foreach (array_keys($old + $new) as $child) {
            $from = $old[$child] ?? null;
            $to = $new[$child] ?? null;

            if ($from !== $to) {
                $affected[] = $from;
                $affected[] = $to;
            }
        }

        return array_values(array_unique(array_filter($affected, is_string(...))));
    }

    /**
     * Each entry of a tree with the id of its parent, null at the top level.
     *
     * @param  mixed  $branches  The tree's branches, each an `entry` and its `children`
     * @return array<string, string|null>
     */
    private function parents(mixed $branches, ?string $parent = null): array
    {
        $parents = [];

        foreach (\is_array($branches) ? $branches : [] as $branch) {
            $id = \is_array($branch) ? $branch['entry'] ?? null : null;

            if (! \is_string($id)) {
                continue;
            }

            $parents[$id] = $parent;
            $parents += $this->parents($branch['children'] ?? [], $id);
        }

        return $parents;
    }
}
