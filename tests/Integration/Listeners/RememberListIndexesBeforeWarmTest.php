<?php

declare(strict_types=1);

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Collection as IlluminateCollection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\CollectionEntriesStore;
use Statamic\Stache\Stores\EntriesStore;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use UAMSWeb\Aether\Clinical\Listeners\RememberListIndexesBeforeWarm;
use UAMSWeb\Aether\Clinical\Support\ListIndexes;

/**
 * The indexes a Stache warm builds for the clinical lists (UAMS-Web/aether-clinical#498).
 *
 * @command  vendor/bin/pest tests/Integration/Listeners/RememberListIndexesBeforeWarmTest.php
 */
covers(RememberListIndexesBeforeWarm::class, ListIndexes::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('remember-list-indexes');
});

/**
 * Announce a command, as Laravel does before it runs one.
 */
function startCommand(string $name): void
{
    event(new CommandStarting($name, new ArrayInput([]), new NullOutput));
}

/**
 * The index names a warm of the collection would build because a query used them.
 *
 * @return list<string>
 */
function rememberedIndexes(string $collection): array
{
    /** @var EntriesStore $entries */
    $entries = Stache::store('entries');
    /** @var CollectionEntriesStore $store */
    $store = $entries->store($collection);
    /** @var IlluminateCollection<int, string> $names */
    $names = $store->indexUsage();

    return array_values($names->all());
}

it('names every list index before a command warms the Stache', function (string $command): void {
    startCommand($command);

    foreach (ListIndexes::names() as $collection => $names) {
        expect(array_values(array_diff($names, rememberedIndexes($collection))))->toBe([], $collection);
    }
})->with(['statamic:stache:warm', 'statamic:stache:refresh']);

it('leaves every other command alone', function (): void {
    startCommand('statamic:stache:clear');

    expect(rememberedIndexes('people'))->not->toContain('clinical_provider_profile_eligible_query');
});

it('skips a collection the site does not have', function (): void {
    Collection::findByHandle('patient_types')?->delete();

    startCommand('statamic:stache:warm');

    expect(rememberedIndexes('people'))->toContain('clinical_provider_profile_eligible_query')
        ->and(rememberedIndexes('patient_types'))->not->toContain('alternate_name');
});

it('names the indexes the area of expertise list reads', function (): void {
    foreach (['', 'heart'] as $term) {
        Antlers::parse('{{ collection:clinical_expertise blueprint:is="clinical_expertise" query_scope="top_level_expertise_unless_searched|expertise_by_associated_ontology_search" q="{{ get:q }}" sort="title:asc" paginate="15" as="areas" }}{{ /collection:clinical_expertise }}', ['get' => ['q' => $term]], true);
    }

    expect(rememberedIndexes('clinical_expertise'))->toContain('blueprint')
        ->and(undeclaredListIndexes())->toBe([]);
});
