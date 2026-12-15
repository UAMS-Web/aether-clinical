<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Search;
use Statamic\Search\Index;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Listeners\SyncAreaOfExpertiseSectionSearchIndex;
use UAMSWeb\Aether\Clinical\Listeners\SyncParentAreaSectionsOnTreeSave;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionDocument;
use UAMSWeb\Aether\Clinical\ServiceProvider;

covers(SyncParentAreaSectionsOnTreeSave::class, SyncAreaOfExpertiseSectionSearchIndex::class, ServiceProvider::class);

/**
 * A change to a child area rewrites its parent's section search documents (#202).
 *
 * The tests run the listeners the add-on registers, against a mocked search index that records
 * which areas' documents were inserted.
 *
 * @command  vendor/bin/pest tests/Integration/Listeners/SyncParentAreaSectionsTest.php
 */

/**
 * Save an area of expertise without firing any listener.
 */
function childSyncArea(string $id): EntryInstance
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection('clinical_expertise');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->data(['title' => $id, 'blueprint' => 'clinical_expertise']);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The areas' tree, holding the branches given when there are any.
 *
 * @param  list<array<array-key, mixed>>|null  $branches
 */
function childSyncTree(?array $branches = null): CollectionTree
{
    Blink::flush();
    $collection = mustBe(Collection::class, CollectionFacade::findByHandle('clinical_expertise'), 'the collection');
    $structure = mustBe(CollectionStructure::class, $collection->structure(), 'the structure');
    $tree = mustBe(CollectionTree::class, $structure->in('default') ?? $structure->makeTree('default'), 'the tree');

    if ($branches !== null) {
        $tree->tree($branches);
    }

    return $tree;
}

/**
 * Put `child` under the parent given, or take it out of the tree for none.
 *
 * @return list<array<string, mixed>>
 */
function childSyncBranches(?string $parent): array
{
    $branches = [];
    foreach (['cardiology', 'neurology'] as $id) {
        $branches[] = $id === $parent ? ['entry' => $id, 'children' => [['entry' => 'child']]] : ['entry' => $id];
    }

    return $branches;
}

/**
 * The section references inserted since the last change began, noting one when given.
 *
 * @return list<string>
 */
function childSyncInserted(?string $reference = null, bool $reset = false): array
{
    static $inserted = [];

    if ($reset) {
        $inserted = [];
    }
    if ($reference !== null) {
        $inserted[] = $reference;
    }

    return $inserted;
}

/**
 * Whether the change left an area with a `specialties` section, which here only a child gives it.
 */
function childSyncListsSpecialties(string $id): bool
{
    return in_array(AreaOfExpertiseSectionDocument::reference($id, 'specialties'), childSyncInserted(), true);
}

/**
 * Record the areas whose section documents are rewritten while the change runs.
 *
 * @return list<string> The areas rewritten, without repeats
 */
function childSyncRewritten(Closure $change): array
{
    $rewritten = [];
    $index = Mockery::mock(Index::class);
    $index->shouldReceive('exists')->andReturnTrue();
    // Every resync purges an area's documents first, whether or not it has sections left
    $index->shouldReceive('delete')->andReturnUsing(function (mixed $item) use (&$rewritten): void {
        if ($item instanceof AreaOfExpertiseSectionDocument) {
            $rewritten[] = explode('::', $item->getSearchReference())[1] ?? '';
        }
    });
    $index->shouldReceive('update');
    $index->shouldReceive('insert')->andReturnUsing(function (mixed $item): void {
        if (is_string($item)) {
            childSyncInserted($item);
        }
    });
    Search::shouldReceive('index')->andReturn($index);
    Search::shouldReceive('indexes')->andReturn(collect());
    Search::shouldReceive('updateWithinIndexes', 'deleteFromIndexes');

    childSyncInserted(reset: true);
    $change();

    $rewritten = array_values(array_unique($rewritten));
    sort($rewritten);

    return $rewritten;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');

    $expertise = mustBe(Collection::class, CollectionFacade::make('clinical_expertise'), 'the collection');
    $expertise->title('Areas of Expertise');
    $expertise->structureContents(['root' => false]);
    $expertise->save();

    foreach (['cardiology', 'neurology', 'child'] as $id) {
        childSyncArea($id);
    }

    childSyncTree(childSyncBranches('cardiology'))->saveQuietly();
});

it('rewrites both parents when a child moves from one to another', function (): void {
    $rewritten = childSyncRewritten(function (): void {
        childSyncTree(childSyncBranches('neurology'))->save();
    });

    expect($rewritten)->toContain('cardiology', 'neurology')
        ->and(childSyncListsSpecialties('cardiology'))->toBeFalse()
        ->and(childSyncListsSpecialties('neurology'))->toBeTrue();
});

it('rewrites the parent a child leaves or joins in the tree', function (?string $from, ?string $to): void {
    childSyncTree(childSyncBranches($from))->saveQuietly();

    $rewritten = childSyncRewritten(function () use ($to): void {
        childSyncTree(childSyncBranches($to))->save();
    });

    expect($rewritten)->toBe(['cardiology'])
        ->and(childSyncListsSpecialties('cardiology'))->toBe($to !== null);
})->with([
    'joins' => [null, 'cardiology'],
    'leaves' => ['cardiology', null],
]);

it('rewrites nothing for a tree save that moves no area', function (): void {
    $rewritten = childSyncRewritten(function (): void {
        childSyncTree(array_reverse(childSyncBranches('cardiology')))->save();
    });

    expect($rewritten)->toBe([]);
});

it('rewrites the parent when a child is published or unpublished', function (bool $published): void {
    $rewritten = childSyncRewritten(function () use ($published): void {
        $child = mustBe(EntryInstance::class, Entry::find('child'), 'the child');
        $child->published($published);
        $child->save();
    });

    expect($rewritten)->toContain('cardiology')
        ->and($rewritten)->not->toContain('neurology')
        ->and(childSyncListsSpecialties('cardiology'))->toBe($published);
})->with(['published' => true, 'unpublished' => false]);

it('rewrites the parent when a child is deleted', function (): void {
    $rewritten = childSyncRewritten(function (): void {
        mustBe(EntryInstance::class, Entry::find('child'), 'the child')->delete();
    });

    expect($rewritten)->toContain('cardiology')
        ->and($rewritten)->not->toContain('neurology')
        ->and(childSyncListsSpecialties('cardiology'))->toBeFalse();
});
