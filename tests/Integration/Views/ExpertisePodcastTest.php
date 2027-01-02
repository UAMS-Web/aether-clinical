<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Fields\LabeledValue;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The UAMS Health Talk podcast section of an area of expertise page (UAMS-Web/aether-clinical#487).
 *
 * The episodes are given as the list the computed returns, already filtered and sorted.
 * `ExpertiseHealthTalkEpisodesResolverTest` covers both.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertisePodcastTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);
});

/**
 * Render an area of expertise view with two episodes, unless the scope says otherwise.
 *
 * @param  array<string, mixed>  $area
 * @param  array<string, mixed>  $settings
 */
function areaPodcastHtml(array $area = [], array $settings = [], string $view = 'partial:clinical_expertise/podcast'): string
{
    $episode = static fn (string $title, string $url, string $date): array => [
        'title' => $title, 'url' => $url, 'date' => Carbon::parse($date.' 18:00', 'UTC'),
    ];

    return trim((string) Antlers::parse('{{ '.$view.' }}', $area + [
        'title' => 'Lung Cancer Care',
        'podcast_topic_name_uams_health_talk' => 'Lung Cancer',
        'health_talk_episodes' => [
            $episode('Space Lungs', '/health/resources/space-lungs', '2026-02-20'),
            $episode('Breathing on Vulcan', '/health/resources/vulcan', '2025-06-01'),
        ],
        'uams_fad_settings' => $settings + ['health_talk_query' => new LabeledValue(true, 'Yes')],
    ], true));
}

it('lists each episode with its title, link and date, in the order given', function (): void {
    $html = areaPodcastHtml();

    expect($html)->toContain('featuring the topic of Lung Cancer Care.')
        ->toContain('<a href="/health/resources/space-lungs">Space Lungs</a>')
        ->toContain('<time datetime="2026-02-20">February 20, 2026</time>')
        ->toContain('<a href="/health/resources/vulcan">Breathing on Vulcan</a>')
        ->toContain('<time datetime="2025-06-01">June 1, 2025</time>')
        ->and((int) strpos($html, 'Space Lungs'))->toBeLessThan((int) strpos($html, 'Breathing on Vulcan'));
});

it('has a heading the jump links list', function (): void {
    expect(areaPodcastHtml())->toMatch('/<h2[^>]* id="podcast-title" data-jump-link="Podcast"><span class="title">UAMS Health Talk Podcast<\/span><\/h2>/');
});

it('loads nothing from RadioMD', function (): void {
    $html = areaPodcastHtml(settings: ['health_talk_script_url' => 'https://radiomd.com/widget/easyXDM.js']);

    expect($html)->toContain('Space Lungs')
        ->and(strtolower($html))->not->toContain('radiomd')
        ->not->toContain('<script')
        ->not->toContain('<iframe');
});

it('renders nothing for an area with no episodes, even with a topic', function (mixed $episodes): void {
    expect(areaPodcastHtml(['health_talk_episodes' => $episodes]))->toBe('');
})->with(['an empty list' => [[]], 'no value' => [null]]);

it('renders nothing when the setting is off, and renders when it was never saved', function (): void {
    expect(areaPodcastHtml(settings: ['health_talk_query' => new LabeledValue(false, 'No')]))->toBe('')
        ->and(areaPodcastHtml(settings: ['health_talk_query' => null]))->toContain('Space Lungs');
});

it('omits the more-episodes link until a destination is configured', function (): void {
    expect(areaPodcastHtml())->not->toContain('Listen to More Episodes')
        ->and(areaPodcastHtml(settings: ['health_talk_more_url' => '/health/podcast']))->toContain('href="/health/podcast" aria-label="Listen to more episodes of the UAMS Health Talk podcast">Listen to More Episodes</a>');
});

it('escapes the area and the episode', function (): void {
    $html = areaPodcastHtml([
        'title' => 'Lungs & <b>Air</b>',
        'health_talk_episodes' => [['title' => 'Cough <img src=x onerror=alert(1)>', 'url' => 'javascript:alert(1)', 'date' => null]],
    ]);

    expect($html)->toContain('the topic of Lungs &amp; Air.')
        ->toContain('Cough &lt;img')
        ->not->toContain('javascript:')
        ->not->toContain('<time');
});

it('stands on the area page inside the jump links', function (): void {
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/show.antlers.html'));
    $between = substr($source, (int) strpos($source, '{{ jump_links }}'), (int) strpos($source, '{{ /jump_links }}') - (int) strpos($source, '{{ jump_links }}'));

    expect($between)->toContain('{{ partial:clinical_expertise/podcast }}')
        ->and(areaPodcastHtml(view: 'partial:clinical_expertise/show'))->toContain('id="podcast-title"');
});
