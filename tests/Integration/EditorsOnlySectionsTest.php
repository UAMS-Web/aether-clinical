<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;

/**
 * A routed section whose stored related entries are all "Editors Only" is empty.
 *
 * @command  vendor/bin/pest tests/Integration/EditorsOnlySectionsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    Collection::make('clinical_locations')->save();

    foreach (['staffroom' => true, 'sickbay' => false] as $id => $editorsOnly) {
        $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
        $entry->collection('clinical_locations');
        $entry->id($id);
        $entry->slug($id);
        $entry->data(['editors_only' => $editorsOnly]);
        $entry->saveQuietly();
    }
});

it('reads the switch from the stored related entries', function (array $ids, bool $populated): void {
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->allows('handle')->andReturn('clinical_expertise');

    $area = Mockery::mock(EntryInstance::class);
    $area->allows('blueprint')->andReturn($blueprint);
    $area->allows('id')->andReturn('cardiology');
    $area->allows('value')->andReturnUsing(fn (string $handle): mixed => $handle === 'clinical_locations' ? $ids : null);

    $sections = app(ClinicalExpertiseSectionResolver::class)->populatedSections(mustBe(EntryInstance::class, $area, 'the area double'));

    expect(in_array('locations', $sections, true))->toBe($populated);
})->with([
    'only an Editors Only location' => [['staffroom'], false],
    'one listed location too' => [['staffroom', 'sickbay'], true],
    'an id that resolves to nothing still counts' => [['gone'], true],
]);
