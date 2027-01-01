<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * A video or audio segment with no title of its own is named after its clinical resource.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalResourceSegmentsTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsCaptions');
});

/**
 * The heading and the player caption of each segment rendered for a resource titled "Knee Care".
 *
 * @param  list<array<string, mixed>>  $segments
 * @return array{headings: list<string>, captions: list<string>}
 */
function resourceSegments(array $segments, string $mediaType = 'video'): array
{
    $html = (string) Antlers::parse('{{ partial:clinical_resources/segments media_type="'.$mediaType.'" }}', [
        'title' => 'Knee Care',
        'segments' => $segments,
    ], true);

    preg_match_all('~<h3[^>]*>(.*?)</h3>~s', $html, $headings);
    preg_match_all('~\[(?:video|audio) caption="([^"]*)"\]~', $html, $captions);

    return [
        'headings' => array_map(static fn (string $heading): string => str_replace('&nbsp;', ' ', trim($heading)), $headings[1]),
        'captions' => $captions[1],
    ];
}

it('names an untitled video after the resource and prints no heading', function (mixed $title): void {
    expect(resourceSegments([['url' => 'https://youtu.be/a', 'title' => $title]]))->toBe([
        'headings' => [],
        'captions' => ['Video: Knee Care'],
    ]);
})->with(['an empty title' => [''], 'a null title' => [null]]);

it('keeps the heading and caption of each titled segment among untitled ones', function (): void {
    expect(resourceSegments([
        ['url' => 'https://youtu.be/a', 'title' => 'Stretches'],
        ['url' => 'https://youtu.be/b', 'title' => null],
        ['url' => 'https://youtu.be/c', 'title' => 'Braces'],
    ]))->toBe([
        'headings' => ['Stretches', 'Braces'],
        'captions' => ['Video: Stretches', 'Video: Knee Care', 'Video: Braces'],
    ]);
});

it('does not give a video the title of the audio segment before it', function (): void {
    expect(resourceSegments([
        ['type' => 'local_file', 'title' => null, 'file' => ['title' => 'Episode']],
        ['type' => 'video', 'url' => 'https://youtu.be/b', 'title' => 'Stretches'],
        ['type' => 'video', 'url' => 'https://youtu.be/c', 'title' => null],
    ], 'audio'))->toBe([
        'headings' => ['Episode', 'Stretches'],
        'captions' => ['Audio: Episode', 'Video: Stretches', 'Video: Knee Care'],
    ]);
});
