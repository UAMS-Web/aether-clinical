<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Entries\Entry as EntryObject;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;

/**
 * No stored setting leaves a child area out of its parent's lists, or hides a parent's list of
 * areas within it (UAMS-Web/aether-clinical#505).
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalExpertise/AreasWithinListTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
});

/**
 * A parent area with two children, each entry holding the given data besides its title.
 *
 * @param  array<string, bool>  $parent
 * @param  array<string, bool>  $alpha
 */
function areaWithChildren(array $parent, array $alpha): void
{
    /** @var Collection $collection */
    $collection = CollectionFacade::make('clinical_expertise');
    $collection->routes('/expertise/{slug}');
    $collection->structureContents(['root' => false]);
    $collection->save();

    foreach (['parent' => $parent, 'alpha' => $alpha, 'beta' => []] as $slug => $data) {
        /** @var EntryObject $entry */
        $entry = Entry::make();
        $entry->collection('clinical_expertise');
        $entry->blueprint('clinical_expertise');
        $entry->id($slug);
        $entry->slug($slug);
        $entry->data(['title' => ucfirst($slug)] + $data);
        $entry->save();
    }

    $structure = mustBe(CollectionStructure::class, $collection->structure(), 'the structure');
    $tree = mustBe(CollectionTree::class, $structure->in('default'), 'the tree');
    $tree->tree([['entry' => 'parent', 'children' => [['entry' => 'alpha'], ['entry' => 'beta']]]]);
    $tree->save();
}

/**
 * The child query of a template, run for the parent, as the names it lists.
 */
function listedChildren(string $view): string
{
    $source = (string) file_get_contents(servedResourcePath($view));
    if (preg_match('/collection:clinical_expertise blueprint:is="clinical_expertise" :parent:is="[^"]+" (.*?) ?as="(\w+)"/', $source, $match) !== 1) {
        throw new RuntimeException('The template has no child query.');
    }

    [, $params, $alias] = $match;

    return trim((string) Antlers::parse(
        '{{ collection:clinical_expertise blueprint:is="clinical_expertise" :parent:is="parent_id" '.$params.' sort="title:asc" as="'.$alias.'" }}'
        .'{{ '.$alias.' }}[{{ slug }}]{{ /'.$alias.' }}{{ /collection:clinical_expertise }}',
        ['parent_id' => 'parent'],
        true
    ));
}

/**
 * Whether the parent has the section of areas within it.
 */
function hasAreasWithinSection(): bool
{
    $resolver = app(ClinicalExpertiseSectionResolver::class);
    $method = new ReflectionMethod($resolver, 'hasPublishedExpertiseChildren');

    return (bool) $method->invoke($resolver, Entry::find('parent'));
}

it('lists every child whatever the entries hold', function (array $parent, array $alpha): void {
    /** @var array<string, bool> $parent */
    /** @var array<string, bool> $alpha */
    areaWithChildren($parent, $alpha);

    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/_areas_within.antlers.html'));

    expect(listedChildren('views/clinical_expertise/_areas_within.antlers.html'))->toBe('[alpha][beta]')
        ->and(listedChildren('views/clinical_expertise/section.antlers.html'))->toBe('[alpha][beta]')
        ->and(hasAreasWithinSection())->toBeTrue()
        ->and($source)->not->toContain('child_expertise_hidden')->not->toContain('hide_from_parent_list');
})->with([
    'nothing stored' => [[], []],
    'a child stored as hidden' => [[], ['hide_from_parent_list' => true]],
    'the parent stored as hiding its list' => [['child_expertise_hidden' => true], []],
]);
