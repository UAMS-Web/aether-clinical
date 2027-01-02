<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\GlobalSet as GlobalSetInstance;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteInstance;
use UAMSWeb\Aether\Clinical\Computeds\Ontology\LocationOntologyLists;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationOntologyListsComputedsRegistrar;

covers(LocationOntologyLists::class, LocationOntologyListsComputedsRegistrar::class);

/**
 * The conditions and treatments a location lists (UAMS-Web/aether-clinical#643), read through the
 * computed fields the location page and a site's structured data use.
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Ontology/LocationOntologyListsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('location-lists');

    foreach (['clinical_locations', 'clinical_conditions', 'clinical_services'] as $handle) {
        CollectionFacade::make($handle)->save();
    }

    app(LocationOntologyListsComputedsRegistrar::class)->register();
});

/**
 * Save one entry.
 *
 * @param  array<string, mixed>  $data
 */
function listedEntry(string $collection, string $id, array $data = [], bool $published = true): EntryInstance
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data + ['title' => ucfirst($id)]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The ids in one of a location's lists.
 *
 * @return list<mixed>
 */
function listedIds(EntryInstance $location, string $list): array
{
    return array_values(mustBe(EntryCollection::class, $location->value($list), 'the list')->map(fn (mixed $entry): mixed => $entry instanceof EntryInstance ? $entry->id() : null)->all());
}

it('lists the published entries stored on the location, in title order', function (string $list, string $field, string $collection): void {
    listedEntry($collection, 'zoster', ['title' => 'asthma']);
    listedEntry($collection, 'migraine');
    listedEntry($collection, 'drafted', published: false);
    listedEntry($collection, 'internal', ['editors_only' => true]);
    listedEntry($collection, 'sharing', ['clinical_expertise' => ['neurology']]);

    $location = listedEntry('clinical_locations', 'sickbay', [
        'expertise' => ['neurology'],
        $field => ['migraine', 'drafted', 'gone', 'internal', 'zoster'],
    ]);

    expect(listedIds($location, $list))->toBe(['zoster', 'migraine']);
})->with([
    'conditions' => ['listed_conditions', 'conditions', 'clinical_conditions'],
    'treatments' => ['listed_treatments', 'treatments', 'clinical_services'],
]);

it('lists nothing for a location that stores nothing, whatever shares its areas of expertise', function (): void {
    listedEntry('clinical_conditions', 'migraine', ['clinical_expertise' => ['neurology']]);
    listedEntry('clinical_services', 'infusion', ['clinical_expertise' => ['neurology']]);

    $location = listedEntry('clinical_locations', 'sickbay', ['expertise' => ['neurology']]);

    expect(listedIds($location, 'listed_conditions'))->toBe([])
        ->and(listedIds($location, 'listed_treatments'))->toBe([]);
});

it('leaves out an entry of another collection', function (): void {
    listedEntry('clinical_services', 'infusion');

    expect(listedIds(listedEntry('clinical_locations', 'sickbay', ['conditions' => ['infusion']]), 'listed_conditions'))->toBe([]);
});

it('answers for a location that is not saved yet', function (): void {
    listedEntry('clinical_conditions', 'migraine');

    $location = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $location->collection('clinical_locations');
    $location->data(['title' => 'Sickbay', 'conditions' => ['migraine']]);

    expect(app(LocationOntologyLists::class)->conditions($location)->count())->toBe(1);
});

it('lists nothing where a removal rule matches the location', function (string $region, array $ids, bool $hidden): void {
    $set = mustBe(GlobalSetInstance::class, GlobalSet::make('uams_fad_settings'), 'the settings');
    $set->save();

    $site = mustBe(SiteInstance::class, Site::default(), 'the default site');
    $settings = mustBe(Variables::class, $set->makeLocalization($site->handle()), 'the settings');
    $settings->data(['remove_ontology_criteria' => [['type' => 'new_removal', 'enabled' => true, 'remove_service_lines' => 'surgery', 'remove_regions' => 'northwest']]]);
    $settings->save();

    listedEntry('clinical_conditions', 'migraine');
    listedEntry('clinical_services', 'infusion');

    $location = listedEntry('clinical_locations', 'sickbay', [
        'service_line' => ['surgery'],
        'regions' => $region,
        'conditions' => ['migraine'],
        'treatments' => ['infusion'],
    ]);

    expect([...listedIds($location, 'listed_conditions'), ...listedIds($location, 'listed_treatments')])->toBe($ids)
        ->and($location->value('hide_medical_ontology'))->toBe($hidden);
})->with([
    'the whole rule' => ['northwest', [], true],
    'a part of the rule' => ['central', ['migraine', 'infusion'], false],
]);
