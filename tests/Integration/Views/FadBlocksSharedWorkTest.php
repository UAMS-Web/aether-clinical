<?php

declare(strict_types=1);

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\Event;
use Statamic\Contracts\Entries\Entry;
use Statamic\Entries\Collection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Fields\Field;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Clinical\Support\EntryOptions;

/*
 * What a page of many Find-a-Doc blocks does once rather than once a block (UAMS-Web/aether-clinical#549).
 */

beforeEach(function (): void {
    CollectionFacade::make('shared_areas')->save();
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
    $areas = mustBe(Collection::class, CollectionFacade::find('shared_areas'), 'the collection');
    $areas->sites(['default', 'health']);
    $areas->save();
    Site::setCurrent('default');
});

/**
 * One saved entry of the collection.
 */
function sharedWorkEntry(string $id, string $title, string $site = 'default', ?Entry $origin = null): Entry
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('shared_areas');
    $entry->id($id);
    $entry->slug($id);
    $entry->locale($site);
    $entry->data(['title' => $title]);

    if ($origin instanceof Entry) {
        $entry->origin($origin);
    }

    $entry->save();

    return $entry;
}

it('names a choice with its copy on the current site, without asking for the field value', function (): void {
    $heart = sharedWorkEntry('shared-heart', 'Heart');
    sharedWorkEntry('shared-heart-health', 'Heart', 'health', $heart);
    sharedWorkEntry('shared-bone', 'Bone');

    // A fieldtype that fails if its value is asked for
    $fieldtype = new class extends Fieldtype
    {
        public function augment(mixed $value): never
        {
            throw new RuntimeException('The value was asked for.');
        }
    };
    $fieldtype->setField(new Field('picked', ['type' => 'entries']));

    $field = new Value(['shared-heart', 'shared-bone'], 'picked', $fieldtype);
    $names = static fn (): string => (string) Antlers::parse('{{ fad_chosen:picked }}', ['picked' => $field], true);

    expect($names())->toBe('shared-heart,shared-bone');

    Site::setCurrent('health');

    expect($names())->toBe('shared-heart,shared-bone,shared-heart-health');
});

it('reads a filter list once for a request, apart for each site and visibility', function (): void {
    sharedWorkEntry('shared-heart', 'Heart');
    $titles = static fn (?string $site = null, bool $hide = false): array => array_column(EntryOptions::for('shared_areas', $site, $hide), 'title');

    expect($titles())->toBe(['Heart']);

    sharedWorkEntry('shared-bone', 'Bone');

    // The same list is not read again, and another one is
    expect($titles())->toBe(['Heart'])
        ->and($titles(null, true))->toBe(['Bone', 'Heart'])
        ->and($titles('health'))->toBe([]);

    Site::setCurrent('health');

    expect($titles())->toBe([]);

    Blink::flush();
    Site::setCurrent('default');

    expect($titles())->toBe(['Bone', 'Heart']);
});

it('adds the versions its value would, for an entry stored on another site', function (array $stored, string $site, array $added): void {
    $heart = sharedWorkEntry('shared-heart', 'Heart');
    sharedWorkEntry('shared-heart-health', 'Heart', 'health', $heart);
    $draft = sharedWorkEntry('shared-bone', 'Bone');
    $copy = sharedWorkEntry('shared-bone-health', 'Bone', 'health', $draft);
    $entry = mustBe(Statamic\Entries\Entry::class, $copy, 'the copy');
    $entry->published(false);
    $entry->save();

    Site::setCurrent($site);

    $field = new Field('picked', ['type' => 'entries', 'collections' => ['shared_areas']]);
    $value = new Value($stored, 'picked', $field->fieldtype());
    $named = explode(',', (string) Antlers::parse('{{ fad_chosen:picked }}', ['picked' => $value], true));

    expect($named)->toBe([...$stored, ...$added]);
})->with([
    'a copy, on the site of its original' => [['shared-heart-health'], 'default', ['shared-heart']],
    'an original, on the site of its copy' => [['shared-heart'], 'health', ['shared-heart-health']],
    'an entry whose copy is a draft' => [['shared-bone'], 'health', []],
]);

// Holds since UAMS-Web/aether-clinical#548; it guards against a list reading the whole directory again
it('loads the entries it lists, however many the collection holds', function (): void {
    foreach (['one', 'two', 'three', 'four', 'five', 'six'] as $name) {
        sharedWorkEntry("shared-$name", ucfirst($name));
    }

    $list = static fn (string $ids): string => (string) Antlers::parse(
        '{{ collection:shared_areas sort="title" query_scope="fad_block_choices" fad_collection="clinical_expertise" fad_ids="'.$ids.'" }}[{{ title }}]{{ /collection:shared_areas }}',
        [],
        true,
    );

    // Warm the indexes, as a warm Stache holds them
    $list('shared-one');
    Blink::flush();

    $read = [];
    Event::listen([CacheHit::class, CacheMissed::class], function (CacheHit|CacheMissed $event) use (&$read): void {
        if (str_contains($event->key, 'entries::shared_areas::')) {
            $read[$event->key] = true;
        }
    });

    $html = $list('shared-two').$list('shared-two').$list('shared-five');

    expect($html)->toBe('[Two][Two][Five]')
        ->and(count($read))->toBe(2);
});
