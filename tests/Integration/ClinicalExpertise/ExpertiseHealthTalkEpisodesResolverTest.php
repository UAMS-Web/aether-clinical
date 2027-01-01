<?php

declare(strict_types=1);

use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ExpertiseHealthTalkEpisodesResolver;
use UAMSWeb\Aether\Clinical\Support\Resources\HealthTalkEpisodes;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

covers(ExpertiseHealthTalkEpisodesResolver::class, HealthTalkEpisodes::class);

/**
 * The UAMS Health Talk episodes linked to an area of expertise (UAMS-Web/aether-clinical#487).
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalExpertise/ExpertiseHealthTalkEpisodesResolverTest.php
 */

/**
 * Save the `clinical_resources` collection, with or without a route.
 */
function areaEpisodeResources(?string $route = '/resources/{slug}'): void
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
 * Save one clinical resource, by default a published episode linked to the Lung Cancer area.
 *
 * @param  array<string, mixed>  $data
 */
function areaEpisode(string $id, string $date, array $data = [], string $blueprint = 'audio', bool $published = true): void
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection('clinical_resources');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->blueprint($blueprint);
    $entry->published($published);
    $entry->data($data + [
        'title' => "Episode {$id}",
        'series' => 'uams-health-talk',
        'clinical_expertise' => ['lung-cancer'],
    ]);
    $entry->date($date);
    $entry->saveQuietly();
}

/**
 * The stored area.
 */
function episodeArea(string $id): EntryInstance
{
    return mustBe(EntryInstance::class, Entry::find($id), "the area {$id}");
}

/**
 * The ids of the episodes listed for an area.
 *
 * @return list<mixed>
 */
function areaEpisodesListed(string $area = 'lung-cancer'): array
{
    return array_map(
        static fn (EntryInstance $episode): mixed => $episode->id(),
        app(ExpertiseHealthTalkEpisodesResolver::class)->resolve(episodeArea($area))
    );
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');

    Collection::make('clinical_expertise')->save();
    areaEpisodeResources();

    foreach (['lung-cancer' => 'Lung Cancer', 'breast-care' => 'Breast Cancer'] as $id => $topic) {
        $area = mustBe(EntryInstance::class, Entry::make(), 'an area');
        $area->collection('clinical_expertise');
        $area->locale('default');
        $area->id($id);
        $area->slug($id);
        $area->data(['title' => $id, 'podcast_topic_name_uams_health_talk' => $topic]);
        $area->saveQuietly();
    }
});

it('lists the episodes that link the area, newest first', function (): void {
    areaEpisode('middle', '2025-06-01');
    areaEpisode('oldest', '2024-01-15');
    areaEpisode('newest', '2026-02-20', ['clinical_expertise' => ['breast-care', 'lung-cancer']]);

    expect(areaEpisodesListed())->toBe(['newest', 'middle', 'oldest'])
        ->and(areaEpisodesListed('breast-care'))->toBe(['newest']);
});

it('does not match an episode on the topic text alone', function (): void {
    areaEpisode('unlinked', '2025-06-01', ['title' => 'Lung Cancer Screening', 'clinical_expertise' => []]);
    areaEpisode('linked', '2025-05-01');

    expect(areaEpisodesListed())->toBe(['linked']);
});

it('leaves out what is not a published episode of the series', function (): void {
    areaEpisode('listed', '2025-06-01');
    areaEpisode('draft', '2025-06-02', published: false);
    areaEpisode('future', '2099-06-02');
    areaEpisode('other-series', '2025-06-03', ['series' => 'heres-to-your-health']);
    areaEpisode('no-series', '2025-06-04', ['series' => null]);
    areaEpisode('article', '2025-06-05', blueprint: 'article');

    expect(areaEpisodesListed())->toBe(['listed']);
});

it('accepts a series stored as a one-item list', function (): void {
    areaEpisode('listed', '2025-06-01', ['series' => ['uams-health-talk']]);

    expect(areaEpisodesListed())->toBe(['listed']);
});

it('leaves out an episode with no page', function (): void {
    areaEpisodeResources(null);
    areaEpisode('no-page', '2025-06-01');

    expect(mustBe(EntryInstance::class, Entry::find('no-page'), 'the episode')->status())->toBe('published')
        ->and(areaEpisodesListed())->toBe([]);
});

it('lists nothing for an area that is not stored yet', function (): void {
    areaEpisode('listed', '2025-06-01');
    $area = mustBe(EntryInstance::class, Entry::make(), 'an area');
    $area->collection('clinical_expertise');

    expect(app(ExpertiseHealthTalkEpisodesResolver::class)->resolve($area))->toBe([]);
});

it('reaches the page as a computed of the area', function (): void {
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    areaEpisode('older', '2025-06-01');
    areaEpisode('newer', '2025-07-01');

    $render = static fn (string $area): string => trim((string) Antlers::parse(
        '{{ partial:clinical_expertise/podcast }}',
        ['title' => $area, 'health_talk_episodes' => episodeArea($area)->value('health_talk_episodes')],
        true
    ));
    $html = $render('lung-cancer');

    expect($html)->toContain('<a href="/resources/newer">Episode newer</a>')
        ->toContain('<time datetime="2025-07-01">')
        ->and((int) strpos($html, 'Episode newer'))->toBeLessThan((int) strpos($html, 'Episode older'))
        ->and($render('breast-care'))->toBe('');
});
