<?php

declare(strict_types=1);

use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\Clinical\Tests\TestCase;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * A list address with WordPress filter names is redirected (UAMS-Web/aether-clinical#621).
 */
function listFilterEntry(string $collection, string $slug, string $title, ?int $wordPressId = null): void
{
    $found = mustBe(EntryCollection::class, CollectionFacade::findByHandle($collection) ?? CollectionFacade::make($collection), 'a collection');
    $found->save();

    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    $entry->slug($slug);
    $entry->data(['title' => $title, ...($wordPressId === null ? [] : ['wordpress_source' => ['id' => $wordPressId]])]);
    $entry->saveQuietly();
}

/**
 * The status and, for a redirect, the path and query string an address answers with.
 *
 * @return array{0: int, 1: ?string, 2: array<array-key, mixed>}
 */
function listFilterAnswer(string $address): array
{
    $test = mustBe(TestCase::class, TestCase::$running, 'a running test');
    $response = $test->call('GET', $address);
    $location = $response->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    return [$response->getStatusCode(), $location === null ? null : (string) parse_url($location, PHP_URL_PATH), $query];
}

it('answers with the names and slugs the list reads', function (): void {
    listFilterEntry('clinical_expertise', 'heart-care', 'Heart Care', 12);
    listFilterEntry(PeopleCollection::handle(), 'jane-a-doe', 'Doe, Jane A.');

    expect(listFilterAnswer('/location/?_location_aoe=12&_location_type=primary-care'))
        ->toBe([301, '/location', ['expertise' => 'heart-care', 'type' => 'primary-care']])
        ->and(listFilterAnswer('/clinical-resource?_resource_provider=doe-jane-a'))
        ->toBe([301, '/clinical-resource', ['provider' => 'jane-a-doe']])
        ->and(listFilterAnswer('/location?_location_aoe=99'))
        ->toBe([301, '/location', []]);
});

it('passes on an address that already has the names here', function (): void {
    expect(listFilterAnswer('/location?type=primary-care')[1])->toBeNull();
});
