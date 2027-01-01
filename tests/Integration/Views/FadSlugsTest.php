<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Field;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Value;

beforeEach(function (): void {
    CollectionFacade::make('slug_areas')->save();

    foreach (['heart' => true, 'bone' => true, 'draft' => false] as $slug => $published) {
        /** @var Entry $entry */
        $entry = EntryFacade::make();
        $entry->collection('slug_areas');
        $entry->id("slug-$slug");
        $entry->slug($slug);
        $entry->data(['title' => $slug]);
        $entry->published($published);
        $entry->save();
    }

    Blink::flush();
});

/**
 * The field as a card holds it, which fails if its value is asked for.
 *
 * @param  array<array-key, mixed>  $ids
 */
function slugField(array $ids): Value
{
    $fieldtype = new class extends Fieldtype
    {
        public function augment(mixed $value): never
        {
            throw new RuntimeException('The value was asked for.');
        }
    };
    $fieldtype->setField(new Field('areas', ['type' => 'entries', 'collections' => ['slug_areas'], 'select_across_sites' => true]));

    return new Value($ids, 'areas', $fieldtype);
}

it('names the published entries in stored order without asking for the value', function (): void {
    $names = static fn (array $ids): string => (string) Antlers::parse('{{ fad_slugs:areas }}', ['areas' => slugField($ids)], true);

    expect($names(['slug-bone', 'slug-draft', 'slug-gone', 'slug-heart']))->toBe('bone heart')
        ->and($names([]))->toBe('');
});

it('names items that are already loaded', function (): void {
    $html = (string) Antlers::parse('{{ fad_slugs:areas }}', ['areas' => [['slug' => 'heart'], ['slug' => 'bone']]], true);

    expect($html)->toBe('heart bone');
});

it('reads the slugs once, however many cards ask', function (): void {
    $names = static fn (): string => (string) Antlers::parse('{{ fad_slugs:areas }}', ['areas' => slugField(['slug-heart', 'slug-draft'])], true);

    expect($names())->toBe('heart');

    $draft = mustBe(Entry::class, EntryFacade::find('slug-draft'), 'the draft');
    $draft->published(true);
    $draft->save();

    // A second card reads the same list, so the entry published since is not in it
    expect($names())->toBe('heart');

    Blink::flush();

    expect($names())->toBe('heart draft');
});
