<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseStructureComputedsRegistrar;

/**
 * End-to-end coverage for the clinical_expertise structure-tree parent computeds
 * ({@see ClinicalExpertiseStructureComputedsRegistrar},
 * UAMS-Web/uams-statamic-archive#1467): `parent_expertise_name` / `parent_expertise_url` resolve a child Area
 * of Expertise's tree parent, and the index card renders them as the
 * "Part of {parent}" subtitle.
 *
 * Built in an isolated Stache with a real structured collection + tree so the
 * `$entry->parent()` resolution runs against the real structure: the card's
 * rendering from injected scope is covered separately in ClinicalExpertiseCardTest.
 *
 * @command vendor/bin/pest tests/Integration/Views/ClinicalExpertiseParentComputedTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
});

/**
 * Persist a published `clinical_expertise` entry anchored to a controlled term (UAMS-Web/uams-statamic-archive#1066).
 */
function makeExpertiseTreeEntry(string $id, string $slug, string $title): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection('clinical_expertise');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->blueprint('clinical_expertise');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->id($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($slug);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->published(true);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data(['title' => $title, 'clinical_specializations' => ['207RC0000X']]);
    $entry->save();
}

beforeEach(function (): void {
    /** @var Collection $collection */
    $collection = CollectionFacade::make('clinical_expertise');
    $collection->title('Areas of Expertise');
    $collection->routes('/expertise/{slug}');
    $collection->structureContents(['root' => false]);
    $collection->save();

    // Minimal AoE blueprint omitting the real `featured_image_16_9` assets field, so the
    // card renders its fallback rather than augmenting an assets field with no container.
    /** @var Statamic\Fields\Blueprint $blueprint */
    $blueprint = Blueprint::make('clinical_expertise');
    $blueprint->setNamespace('collections.clinical_expertise');
    $blueprint->setContents([
        'tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
        ]]]]],
    ]);
    $blueprint->save();

    // Published AoE entries must be anchored to a controlled term (UAMS-Web/uams-statamic-archive#1066), inert to the
    // parent computeds. The `clinical_expertise` blueprint matches the listing's blueprint:is.
    makeExpertiseTreeEntry('aoe-parent', 'cardiology', 'Cardiology');
    makeExpertiseTreeEntry('aoe-child', 'interventional-cardiology', 'Interventional Cardiology');

    /** @var Collection $expertiseCollection */
    $expertiseCollection = CollectionFacade::find('clinical_expertise');
    /** @var CollectionStructure $structure */
    $structure = $expertiseCollection->structure();
    /** @var CollectionTree $tree */
    $tree = $structure->makeTree('default', [
        ['entry' => 'aoe-parent', 'children' => [
            ['entry' => 'aoe-child'],
        ]],
    ]);
    $tree->save();
});

/**
 * Render the AoE listing partial for a query string.
 *
 * @param  array<string, string>  $get
 */
function renderExpertiseListingWithParent(array $get = []): string
{
    return (string) Antlers::parse('{{ partial:clinical_expertise/listing }}', ['get' => $get], true);
}

it('renders "Part of {parent}" linking to the parent Area on the child card', function (): void {
    $out = renderExpertiseListingWithParent(['q' => 'cardiology']);
    /** @var Statamic\Entries\Entry $parentEntry */
    $parentEntry = Entry::find('aoe-parent');
    /** @var string $parentUrl */
    $parentUrl = $parentEntry->url();

    expect($out)
        ->toContain('Interventional Cardiology')
        ->toContain('Part of')
        // The parent name resolves to the parent entry's title, linked to its URL.
        ->toContain('<a href="'.$parentUrl.'">Cardiology</a>');
});

it('renders no "Part of" subtitle for the top-level parent Area', function (): void {
    $out = renderExpertiseListingWithParent(['q' => 'cardiology']);

    // Both Areas render, but only the child carries a parent subtitle: the
    // top-level Area resolves null parent computeds, so exactly one card-parent.
    expect(substr_count($out, 'card-parent'))->toBe(1);
});

it('lists only the top-level areas until a search is made (UAMS-Web/aether-clinical#460)', function (): void {
    expect(renderExpertiseListingWithParent())
        ->toContain('>Cardiology</a></h3>')
        ->toContain('col-12 col-md-6 col-lg-4')
        ->not->toContain('Interventional Cardiology')
        ->and(renderExpertiseListingWithParent(['q' => '   ']))->not->toContain('Interventional Cardiology')
        ->and(renderExpertiseListingWithParent(['q' => 'interventional']))->toContain('>Interventional Cardiology</a></h3>');
});

it('keeps the last two words of a card description together, escaped (UAMS-Web/aether-clinical#460)', function (): void {
    $html = (string) Antlers::parse('{{ partial:clinical_expertise/card }}', ['title' => 'Knees', 'excerpt' => '<b>Knee</b> and hip care'], true);

    expect($html)->toContain('&lt;b&gt;Knee&lt;/b&gt; and hip&nbsp;care</div>');
});

it('cuts a card description over 160 characters to 23 words (UAMS-Web/aether-clinical#460)', function (string $excerpt, string $shown): void {
    $html = (string) Antlers::parse('{{ partial:clinical_expertise/card }}', ['title' => 'Knees', 'excerpt' => $excerpt], true);

    expect($html)->toContain('itemprop="description">'.$shown.'</div>');
})->with([
    'long, over 23 words' => [trim(str_repeat('abcdefg ', 24)), trim(str_repeat('abcdefg ', 23)).'&nbsp;…'],
    'long, 23 words' => [trim(str_repeat('abcdefg ', 22)).' end', trim(str_repeat('abcdefg ', 22)).'&nbsp;end'],
    '160 characters, over 23 words' => [str_repeat('abc ', 39).'abcd', str_repeat('abc ', 38).'abc&nbsp;abcd'],
]);
