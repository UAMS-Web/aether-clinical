<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Fields\LabeledValue;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\CspNonceStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * Render coverage for the UAMS Health Talk podcast section of the clinical provider lens, which
 * lists the episodes the provider is credited on (UAMS-Web/aether-clinical#370).
 *
 * Rendered as a partial with a synthetic scope: `health_talk_episodes` is given as the list the
 * computed returns, already filtered and sorted. `HealthTalkEpisodesResolverTest` covers both.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderLensPodcastTest.php
 */
beforeEach(function (): void {
    // Render the partials against the host partials they include, stood in by the fixtures: the
    // rendering ones ahead of the marker-only ones, so a section's content reaches the output
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');

    // The host's `sanitize_url` modifier and `csp_nonce` tag
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('csp_nonce', CspNonceStandIn::class);
});

/**
 * One listed episode.
 *
 * @return array<string, mixed>
 */
function healthTalkListItem(string $title, string $url, string $date): array
{
    return ['title' => $title, 'url' => $url, 'date' => Carbon::parse($date.' 18:00', 'UTC')];
}

/**
 * Render the lens body with the given person scope and Find-a-Doc settings.
 *
 * @param  array<string, mixed>  $person
 * @param  array<string, mixed>  $settings
 */
function renderProviderLensPodcast(array $person, array $settings = []): string
{
    $scope = $person + [
        'title' => 'Leonard McCoy',
        'url' => '/provider/leonard-mccoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy'],
        'health_talk_episodes' => [
            healthTalkListItem('Space Fever', '/health/resources/space-fever', '2026-02-20'),
            healthTalkListItem('Transporter Anxiety', '/health/resources/transporter-anxiety', '2025-06-01'),
        ],
        'uams_fad_settings' => $settings + ['health_talk_query' => new LabeledValue(true, 'Yes')],
    ];

    return (string) Antlers::parse('{{ partial:people/provider/profile }}', $scope, true);
}

it('lists each episode with its title, link and date, in the order given', function (): void {
    $html = renderProviderLensPodcast([]);

    expect($html)->toContain('id="provider-podcast"')
        ->and($html)->toContain('class="lead provider-podcast-lede"')
        // The provider's name, not only the copy around it
        ->and($html)->toContain('Listen to the episodes featuring Dr. McCoy.')
        ->and($html)->toContain('<a href="/health/resources/space-fever">Space Fever</a>')
        ->and($html)->toContain('<time datetime="2026-02-20">February 20, 2026</time>')
        ->and($html)->toContain('<a href="/health/resources/transporter-anxiety">Transporter Anxiety</a>')
        ->and($html)->toContain('<time datetime="2025-06-01">June 1, 2025</time>')
        ->and((int) strpos($html, 'Space Fever'))->toBeLessThan((int) strpos($html, 'Transporter Anxiety'));
});

it('loads nothing from RadioMD, even for a provider with a guest name', function (): void {
    $html = renderProviderLensPodcast(
        ['podcast_guest_name_uams_health_talk' => 'Leonard McCoy'],
        ['health_talk_script_url' => 'https://radiomd.com/widget/easyXDM.js', 'health_talk_client' => 'uams']
    );

    // The section is on the page, so what follows is about its content
    expect($html)->toContain('id="provider-podcast"')
        ->and(strtolower($html))->not->toContain('radiomd');

    $section = substr($html, (int) strpos($html, 'id="provider-podcast"'));
    $section = substr($section, 0, (int) strpos($section, '</section>'));

    expect($section)->toContain('Space Fever')
        ->and($section)->not->toContain('<script')
        ->and($section)->not->toContain('<style')
        ->and($section)->not->toContain('<iframe');
});

it('renders no section for a provider with no episodes, whatever the guest name', function (mixed $episodes, string $guestName): void {
    $html = renderProviderLensPodcast(['health_talk_episodes' => $episodes, 'podcast_guest_name_uams_health_talk' => $guestName]);

    expect($html)->not->toContain('provider-podcast')
        ->and($html)->not->toContain('Listen to the episodes featuring');
})->with([
    'an empty list' => [[], ''],
    'an empty list, with a guest name' => [[], 'Leonard McCoy'],
    'no value' => [null, 'Leonard McCoy'],
]);

it('renders no section when the setting is off', function (): void {
    expect(renderProviderLensPodcast([], ['health_talk_query' => new LabeledValue(false, 'No')]))
        ->not->toContain('provider-podcast');
});

it('renders the section when the setting was never saved', function (): void {
    // The field's own default is on, so only an explicit "No" hides the section
    expect(renderProviderLensPodcast([], ['health_talk_query' => null]))->toContain('id="provider-podcast"');
});

it('omits the more-episodes link until a destination is configured', function (): void {
    $withDestination = renderProviderLensPodcast([], ['health_talk_more_url' => '/health/podcast']);

    expect(renderProviderLensPodcast([]))->not->toContain('Listen to More Episodes')
        ->and($withDestination)->toContain('aria-label="Listen to more episodes of the UAMS Health Talk podcast">Listen to More Episodes</a>')
        ->and($withDestination)->toContain('href="/health/podcast"');
});

it('escapes an episode and the provider name', function (): void {
    $html = renderProviderLensPodcast([
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy<svg/onload=alert(1)></svg>'],
        'health_talk_episodes' => [healthTalkListItem('Fever <img src=x onerror=alert(1)>', 'javascript:alert(1)', '2026-02-20')],
    ]);

    expect($html)->toContain('id="provider-podcast"')
        ->and($html)->toContain('Fever &lt;img')
        ->and($html)->not->toContain('<img src=x')
        ->and($html)->not->toContain('<svg/onload')
        ->and($html)->not->toContain('javascript:');
});
