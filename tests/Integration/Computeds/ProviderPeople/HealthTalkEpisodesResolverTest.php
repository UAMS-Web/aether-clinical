<?php

declare(strict_types=1);

use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Path;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\HealthTalkEpisodesResolver;

covers(HealthTalkEpisodesResolver::class);

/**
 * The UAMS Health Talk episodes a provider is credited on (UAMS-Web/aether-clinical#370).
 *
 * Real stored entries. `credited_content` is the site's computed, so each test registers its own
 * callback for it, returning an `EntryCollection` as the site's does.
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/ProviderPeople/HealthTalkEpisodesResolverTest.php
 */

/**
 * Save the `clinical_resources` collection, with or without a route.
 */
function healthTalkResources(?string $route = '/resources/{slug}'): void
{
    $resources = mustBe(CollectionInstance::class, Collection::make('clinical_resources'), 'the collection');
    $resources->dated(true);
    $resources->futureDateBehavior('private');

    if ($route !== null) {
        $resources->routes($route);
    }

    $resources->save();
}

/**
 * Save one clinical resource, by default a published UAMS Health Talk episode.
 *
 * @param  array<string, mixed>  $data
 */
function healthTalkEpisode(string $id, string $date, array $data = [], string $blueprint = 'audio', bool $published = true): void
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection('clinical_resources');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->blueprint($blueprint);
    $entry->published($published);
    $entry->data($data + ['title' => "Episode {$id}", 'series' => 'uams-health-talk']);
    $entry->date($date);
    $entry->saveQuietly();
}

/**
 * Save the two people.
 */
function healthTalkPeople(): void
{
    foreach (['mccoy', 'chapel'] as $id) {
        $person = mustBe(EntryInstance::class, Entry::make(), 'a person');
        $person->collection('people');
        $person->locale('default');
        $person->id($id);
        $person->slug($id);
        $person->data(['title' => $id]);
        $person->saveQuietly();
    }
}

/**
 * Credit McCoy on the given entries, as the site's `credited_content` computed does.
 *
 * Statamic remembers a collection's computeds, in Blink and on each entry, from the first time one is
 * read. A site registers them at boot, before that. A test does so later, so the people are saved again.
 *
 * @param  list<string>  $ids
 */
function healthTalkCredit(array $ids): void
{
    Collection::computed('people', 'credited_content', static fn (EntryInstance $person): EntryCollection => EntryCollection::make(
        $person->id() === 'mccoy' ? array_map(static fn (string $id): mixed => Entry::find($id), $ids) : []
    ));

    Blink::flush();
    healthTalkPeople();
}

/**
 * The ids of the episodes listed for a person.
 *
 * @return list<mixed>
 */
function healthTalkListed(EntryInstance $person): array
{
    return array_map(
        static fn (EntryInstance $episode): mixed => $episode->id(),
        app(HealthTalkEpisodesResolver::class)->resolve($person)
    );
}

/**
 * The stored person.
 */
function healthTalkPerson(string $id = 'mccoy'): EntryInstance
{
    return mustBe(EntryInstance::class, Entry::find($id), "the person {$id}");
}

beforeEach(function (): void {
    // Keep the Stache out of the shared fixtures directory, one directory per test
    $root = storage_path('framework/testing/stache/'.uniqid('health-talk-', true).'/dev-null');
    Stache::stores()->each(function (Store $store) use ($root): void {
        $store->directory(Path::tidy($root.'/'.$store->key()));
    });
    Stache::clear();

    Collection::make('people')->save();
    healthTalkResources();

    healthTalkPeople();
});

it('lists the episodes a person is credited on, newest first', function (): void {
    healthTalkEpisode('middle', '2025-06-01');
    healthTalkEpisode('oldest', '2024-01-15');
    healthTalkEpisode('newest', '2026-02-20');
    healthTalkCredit(['middle', 'oldest', 'newest']);

    expect(healthTalkListed(healthTalkPerson()))->toBe(['newest', 'middle', 'oldest'])
        ->and(healthTalkListed(healthTalkPerson('chapel')))->toBe([]);
});

it('still finds the episodes when Statamic runs it as a computed', function (): void {
    // The copy a computed callback is handed has its computeds off, so `credited_content` is null
    // on it. Reading the credits from that copy would list nothing on every profile.
    healthTalkEpisode('bones', '2025-06-01');

    $onTheCopy = 'not read';
    Collection::computed('people', 'credits_on_the_copy', static function (EntryInstance $copy) use (&$onTheCopy): bool {
        $onTheCopy = $copy->value('credited_content');

        return true;
    });
    healthTalkCredit(['bones']);

    $person = healthTalkPerson();
    $person->value('credits_on_the_copy');

    $listed = mustBeArray($person->value('health_talk_episodes'), 'the computed');

    expect($onTheCopy)->toBeNull()
        ->and($listed)->toHaveCount(1)
        ->and(mustBe(EntryInstance::class, $listed[0], 'the episode')->id())->toBe('bones');
});

it('reaches a template as a list it can count and loop over', function (): void {
    healthTalkEpisode('first', '2025-06-01');
    healthTalkEpisode('second', '2025-07-01');
    healthTalkCredit(['first', 'second']);

    $out = (string) Antlers::parse(
        '{{ health_talk_episodes | length }}:{{ health_talk_episodes }}[{{ title }} {{ url }}]{{ /health_talk_episodes }}',
        mustBeArray(healthTalkPerson()->toAugmentedArray(['health_talk_episodes']), "the person's values"),
        true
    );

    expect($out)->toBe('2:[Episode second /resources/second][Episode first /resources/first]');
});

it('leaves out what is not a published episode of the series', function (): void {
    healthTalkEpisode('listed', '2025-06-01');
    healthTalkEpisode('other-series', '2025-06-02', ['series' => 'starfleet-medical']);
    healthTalkEpisode('no-series', '2025-06-03', ['series' => null]);
    healthTalkEpisode('video', '2025-06-04', [], 'video');
    healthTalkEpisode('unpublished', '2025-06-05', [], 'audio', false);
    healthTalkEpisode('scheduled', '2999-01-01');
    healthTalkCredit(['listed', 'other-series', 'no-series', 'video', 'unpublished', 'scheduled']);

    expect(healthTalkListed(healthTalkPerson()))->toBe(['listed']);
});

it('reads a series stored as a one-item list', function (): void {
    healthTalkEpisode('imported', '2025-06-01', ['series' => ['uams-health-talk']]);
    healthTalkEpisode('other', '2025-06-02', ['series' => ['starfleet-medical']]);
    healthTalkCredit(['imported', 'other']);

    expect(healthTalkListed(healthTalkPerson()))->toBe(['imported']);
});

it('leaves out an episode with no page to link to', function (): void {
    healthTalkResources(null);
    healthTalkEpisode('no-page', '2025-06-01');
    healthTalkCredit(['no-page']);

    expect(healthTalkListed(healthTalkPerson()))->toBe([]);
});

it('skips a credit whose entry no longer exists', function (): void {
    healthTalkEpisode('kept', '2025-06-01');
    healthTalkCredit(['deleted', 'kept']);

    expect(healthTalkListed(healthTalkPerson()))->toBe(['kept']);
});

it('lists nothing where the site registers no credited content, or for a person not yet saved', function (): void {
    expect(healthTalkListed(healthTalkPerson()))->toBe([]);

    $unsaved = new EntryInstance;
    $unsaved->collection('people');

    expect(healthTalkListed($unsaved))->toBe([]);
});
