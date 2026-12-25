<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * An audio episode page renders its show notes and its transcript (UAMS-Web/aether-clinical#308).
 *
 * @command  vendor/bin/pest tests/Integration/Views/EpisodeNotesTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render the episode notes partial over an episode's fields.
 *
 * @param  array<string, mixed>  $episode  The episode's fields, as the entry augments them.
 * @return string The rendered notes.
 */
function renderEpisodeNotes(array $episode): string
{
    return (string) Antlers::parse('{{ partial:clinical_resources/episode_notes }}', [
        'title' => 'Episode 36',
        'source_item_id' => 'feed-item-0036',
        'source_speaker_names' => ['Dr. Example Speaker'],
        ...$episode,
    ], true);
}

it('renders the show notes and the transcript of an episode that has both', function (): void {
    $html = renderEpisodeNotes([
        'show_notes' => '<h2>Topics</h2><ul><li>Sleep</li></ul>',
        'episode_transcript' => '<p>Welcome to the show.</p>',
    ]);

    expect($html)->toContain('Show Notes')
        ->and($html)->toContain('<li>Sleep</li>')
        ->and($html)->toContain('Welcome to the show.')
        ->and($html)->toContain('<details')
        ->and($html)->toContain('aria-label="View Transcript for Episode 36"')
        ->and($html)->not->toContain(' open');
});

it('renders no transcript region for an episode without a transcript', function (mixed $transcript): void {
    $html = renderEpisodeNotes(['show_notes' => '<p>Notes only.</p>', 'episode_transcript' => $transcript]);

    expect($html)->toContain('Notes only.')
        ->and($html)->not->toContain('<details')
        ->and($html)->not->toContain('View Transcript');
})->with([
    'unset' => [null],
    'empty string' => [''],
    'empty list' => [[]],
]);

it('renders no show notes region for an episode without show notes', function (): void {
    $html = renderEpisodeNotes(['show_notes' => null, 'episode_transcript' => '<p>Spoken words.</p>']);

    expect($html)->toContain('Spoken words.')
        ->and($html)->not->toContain('Show Notes');
});

it('never renders the provenance fields', function (): void {
    $html = renderEpisodeNotes(['show_notes' => '<p>Notes.</p>', 'episode_transcript' => '<p>Words.</p>']);

    expect($html)->not->toContain('feed-item-0036')
        ->and($html)->not->toContain('Dr. Example Speaker');
});
