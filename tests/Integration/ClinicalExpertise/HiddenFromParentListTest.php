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
 * An area of expertise with `hide_from_parent_list` on is left out of its parent's lists of
 * areas within it (UAMS-Web/aether-clinical#494).
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalExpertise/HiddenFromParentListTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
});

/**
 * A parent area with a child for each given `hide_from_parent_list` value, named after its key.
 *
 * @param  array<string, bool|null>  $children
 */
function areaWithChildren(array $children): void
{
    /** @var Collection $collection */
    $collection = CollectionFacade::make('clinical_expertise');
    $collection->routes('/expertise/{slug}');
    $collection->structureContents(['root' => false]);
    $collection->save();

    foreach (['parent' => null, ...$children] as $slug => $hidden) {
        /** @var EntryObject $entry */
        $entry = Entry::make();
        $entry->collection('clinical_expertise');
        $entry->blueprint('clinical_expertise');
        $entry->id($slug);
        $entry->slug($slug);
        $entry->data(['title' => ucfirst($slug)] + ($hidden === null ? [] : ['hide_from_parent_list' => $hidden]));
        $entry->save();
    }

    $structure = mustBe(CollectionStructure::class, $collection->structure(), 'the structure');
    $tree = mustBe(CollectionTree::class, $structure->in('default'), 'the tree');
    $tree->tree([[
        'entry' => 'parent',
        'children' => array_map(fn (string $slug): array => ['entry' => $slug], array_keys($children)),
    ]]);
    $tree->save();
}

/**
 * The child query of a template, run for the parent, as the names it lists.
 */
function listedChildren(string $view): string
{
    $source = (string) file_get_contents(servedResourcePath($view));
    preg_match('/collection:clinical_expertise blueprint:is="clinical_expertise" :parent:is="[^"]+" (.*?) ?as="(\w+)"/', $source, $match);
    $params = $match[1] ?? throw new RuntimeException('The template has no child query.');
    $alias = $match[2] ?? throw new RuntimeException('The template has no child query.');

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

it('lists the children that are not hidden', function (array $children, string $listed, bool $section): void {
    /** @var array<string, bool|null> $children */
    areaWithChildren($children);

    expect(listedChildren('views/clinical_expertise/_areas_within.antlers.html'))->toBe($listed)
        ->and(listedChildren('views/clinical_expertise/section.antlers.html'))->toBe($listed)
        ->and(hasAreasWithinSection())->toBe($section);
})->with([
    'none hidden' => [['alpha' => null, 'beta' => false], '[alpha][beta]', true],
    'some hidden' => [['alpha' => true, 'beta' => null], '[beta]', true],
    'all hidden' => [['alpha' => true, 'beta' => true], '', false],
]);
