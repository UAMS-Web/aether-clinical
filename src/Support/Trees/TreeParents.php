<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Trees;

use Statamic\Entries\Collection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\Page;
use Statamic\Structures\Tree;

/**
 * Which entry each entry of a collection sits inside, read from the collection's trees, so no
 * entry is loaded (UAMS-Web/aether-clinical#510).
 */
final class TreeParents
{
    /**
     * The parent's id of each entry inside another one, in every site's tree.
     *
     * @param  string  $handle  The collection handle.
     * @return array<array-key, string> Keyed by the inner entry's id, which is an integer key where the id is numeric.
     */
    public static function of(string $handle): array
    {
        $collection = CollectionFacade::findByHandle($handle);
        $structure = $collection instanceof Collection ? $collection->structure() : null;
        if (! $structure instanceof CollectionStructure) {
            return [];
        }

        $parents = [];
        /** @var iterable<string, Tree|null> $trees */
        $trees = $structure->trees();
        foreach ($trees as $tree) {
            // A site the collection has no tree in gives null
            if (! $tree instanceof Tree) {
                continue;
            }

            /** @var iterable<int, Page> $pages */
            $pages = $tree->flattenedPages();
            foreach ($pages as $page) {
                $id = $page->reference();
                $parent = $page->parent()?->reference();
                if (\is_scalar($id) && \is_scalar($parent)) {
                    $parents[(string) $id] = (string) $parent;
                }
            }
        }

        return $parents;
    }
}
