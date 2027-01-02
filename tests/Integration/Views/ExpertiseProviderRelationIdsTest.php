<?php

declare(strict_types=1);

use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Modifiers\EntrySlugs;
use UAMSWeb\Aether\Clinical\Modifiers\LoadedEntries;

/**
 * A provider or location field that reaches a page as stored ids gives its filter the entries'
 * slugs (UAMS-Web/aether-clinical#585).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertiseProviderRelationIdsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    mustBe(CollectionInstance::class, Collection::make('clinical_expertise'), 'the collection')->save();
    foreach (['id-heart' => ['heart', true], 'id-draft' => ['draft', false]] as $id => [$slug, $published]) {
        $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
        $entry->collection('clinical_expertise');
        $entry->id($id);
        $entry->slug($slug);
        $entry->published($published);
        $entry->data(['title' => $slug]);
        $entry->save();
    }
});

it('reads a slug for each id of a published entry, and keeps a term slug', function (mixed $value, array $slugs): void {
    expect((new EntrySlugs)->index($value))->toBe($slugs);
})->with([
    'ids' => [['id-heart', 'id-draft'], ['heart']],
    'one id' => ['id-heart', ['heart']],
    'a term slug' => [['adult'], ['adult']],
    'nothing' => [null, []],
]);

it('does not look up a slug read from a loaded term or entry', function (): void {
    $entry = mustBe(EntryInstance::class, Entry::find('id-heart'), 'the entry');
    Entry::shouldReceive('find')->never();

    expect((new EntrySlugs)->index([$entry, ['slug' => 'adult']]))->toBe(['heart', 'adult']);
});

it('prints the slugs in a list on a section page for fields held as ids', function (string $list): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/clinical_expertise/section.antlers.html');
    $start = (int) strpos($source, '<ul class="aoe-section-list aoe-section-'.$list.'">');
    $template = substr($source, $start, (int) strpos($source, '</ul>', $start) - $start + 5);
    $item = [
        'title' => 'Name', 'url' => '/x', 'display_name_full_with_clinical_credentials' => ['text' => 'Name, M.D.'],
        'clinical_specializations' => ['id-heart'], 'expertise' => ['id-heart'], 'patient_types' => ['id-heart'], 'location_types' => ['clinic'],
    ];

    $html = (string) Antlers::parse($template, ['eligible_providers' => [$item], 'listed_locations' => [$item], '$listed_locations' => [$item]], true);

    expect($html)->toContain('data-expertise="heart"')
        ->toContain($list === 'providers' ? 'data-specialty="heart"' : 'data-location_type="clinic"');
})->with(['providers', 'locations']);

it('gives the card tag the slugs of ids', function (): void {
    $html = (string) Antlers::parse('{{ fad_slugs:expertise }}', ['expertise' => ['id-heart', 'id-draft']], true);

    expect($html)->toBe('heart');
});

it('loads the entries behind ids for a filter list', function (): void {
    $items = (new LoadedEntries)->index(['id-heart', 'id-draft', 'id-gone']);

    expect($items)->toHaveCount(1)
        ->and(mustBe(EntryInstance::class, $items[0], 'the entry')->slug())->toBe('heart');
});
