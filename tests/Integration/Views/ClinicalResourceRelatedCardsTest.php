<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * Each related card of a clinical resource page shows its own values and none of the page's.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalResourceRelatedCardsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');

    // The host's asset container, which the location blueprint's image fields name
    config()->set('filesystems.disks.images', ['driver' => 'local', 'root' => sys_get_temp_dir().'/related-cards-'.uniqid('', true), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('images');
    $container->save();

    foreach (['clinical_expertise', 'clinical_locations', 'clinical_resources'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
});

/**
 * Save one entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function relatedCardsEntry(string $collection, string $slug, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($slug);
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => 'Title '.$slug, ...$data]);
    $entry->saveQuietly();
}

/**
 * The related section of a resource page listing a collection, with "Page text" as the page's own values.
 */
function relatedCardsHtml(string $collection): string
{
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', $collection);

    return str_replace('&nbsp;', ' ', (string) Antlers::parse('{{ partial:clinical_resources/related }}', [
        $collection => $query,
        'excerpt' => 'Page text',
        'intro' => 'Page text',
        'generic_name' => 'Page text',
    ], true));
}

it("shows each card its own image and none of the page's", function (string $collection, string $field): void {
    $image = static fn (string $name): array => ['id' => "images::{$name}", 'url' => "/images/{$name}", 'extension' => 'svg'];

    $html = (string) Antlers::parse('{{ partial:clinical_resources/related }}', [
        $collection => [
            ['title' => 'Title first', 'url' => '/first', $field => $image('own.svg'), 'cover_image_query' => true],
            ['title' => 'Title second', 'url' => '/second'],
        ],
        $field => $image('page.svg'),
        'cover_image_query' => true,
    ], true);

    expect($html)->toContain('Title second')
        ->not->toContain('page.svg')
        ->and(substr_count($html, 'src="/images/own.svg"'))->toBe(1);
})->with([
    'areas of expertise' => ['clinical_expertise', 'featured_image_16_9'],
    'related resources' => ['clinical_resources', 'featured_image_16_9'],
    'locations' => ['clinical_locations', 'featured_image'],
]);

it("shows each card its own values and none of the page's", function (string $collection, string $field): void {
    relatedCardsEntry($collection, 'first', [$field => 'Own text']);
    relatedCardsEntry($collection, 'second', []);

    $html = relatedCardsHtml($collection);

    expect($html)->toContain('Title second')
        ->not->toContain('Page text')
        ->and(substr_count($html, 'Own text'))->toBeGreaterThan(0);
})->with([
    'areas of expertise' => ['clinical_expertise', 'excerpt'],
    'related resources' => ['clinical_resources', 'intro'],
    'related resources, excerpt' => ['clinical_resources', 'excerpt'],
    'locations' => ['clinical_locations', 'generic_name'],
]);

it('prints the excerpt of a resource as text, before its introduction', function (int $count): void {
    $words = implode(' ', array_map(static fn (int $number): string => 'number'.$number, range(1, 30)));
    relatedCardsEntry('clinical_resources', 'first', ['excerpt' => 'Salt & water', 'intro' => 'Own introduction']);
    relatedCardsEntry('clinical_resources', 'second', ['excerpt' => $words]);
    relatedCardsEntry('clinical_resources', 'third', ['intro' => 'Only introduction']);
    foreach (range(4, $count) as $number) {
        relatedCardsEntry('clinical_resources', "more-{$number}", []);
    }

    $html = (string) preg_replace('/\s*\n\s*/', '', relatedCardsHtml('clinical_resources'));

    expect($html)->toContain('>Salt &amp; water</')
        ->toContain(' number23 …</')
        ->toContain('Only introduction')
        ->not->toContain('number24')
        ->not->toContain('Own introduction')
        ->not->toContain('Page text')
        ->and(substr_count($html, $count > 4 ? '<li class="item">' : 'class="card-title h5"'))->toBe($count);
})->with(['cards' => [4], 'list' => [5]]);

it('lists the related resources from the newest to the oldest', function (): void {
    $collection = mustBe(Collection::class, CollectionFacade::find('clinical_resources'), 'the collection');
    $collection->dated(true);
    $collection->save();
    foreach (['older' => '2024-03-01', 'newest' => '2026-05-01', 'oldest' => '2020-01-01'] as $slug => $date) {
        relatedCardsEntry('clinical_resources', $slug, []);
        $entry = mustBe(Statamic\Entries\Entry::class, Entry::find($slug), 'the entry');
        $entry->date($date);
        $entry->saveQuietly();
    }

    preg_match_all('/<span itemprop="https:\/\/schema.org\/name">Title (\w+)</', relatedCardsHtml('clinical_resources'), $titles);

    expect($titles[1])->toBe(['newest', 'older', 'oldest']);
});
