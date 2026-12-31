<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;

/**
 * The landing entry's blocks above the clinical resources list (UAMS-Web/aether-clinical#353).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ResourcesLandingBlocksTest.php
 */
beforeEach(function (): void {
    $this->views = sys_get_temp_dir().'/landing-blocks-'.uniqid('', true);
    $partials = [
        'layout/_article' => '<h1>{{ title }}</h1>{{ slot }}',
        'clinical_resources/_listing' => '[list]',
        'page_builder/_probe' => '<h2>{{ text }}</h2>',
    ];
    foreach ($partials as $partial => $body) {
        @mkdir(dirname($this->views.'/'.$partial), recursive: true);
        file_put_contents($this->views.'/'.$partial.'.antlers.html', $body);
    }

    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation($this->views);
});

afterEach(function (): void {
    File::deleteDirectory($this->views);
});

/**
 * The archive with the query string and blocks named.
 *
 * @param  mixed  $get  The query string.
 * @param  mixed  $blocks  The landing entry's blocks.
 */
function renderLandingArchive(mixed $get, mixed $blocks, string $url = '/resources'): string
{
    return (string) Antlers::parse(
        '{{ partial:clinical_resources/index }}',
        ['title' => 'Resources', 'get' => $get, 'page_builder' => $blocks, 'current_url' => $url, 'uams_fad_settings' => []],
        true
    );
}

it('shows the blocks between the heading and the list on the unfiltered first page', function (array $get): void {
    $html = renderLandingArchive($get, [['type' => 'probe', 'text' => 'Tiles']]);

    expect($html)->toContain('<h2>Tiles</h2>')
        ->and(strpos($html, '<h1>'))->toBeLessThan((int) strpos($html, '<h2>Tiles'))
        ->and(strpos($html, '<h2>Tiles'))->toBeLessThan((int) strpos($html, '[list]'));
})->with([
    'no query' => [[]],
    'page 1' => [['page' => '1']],
    'a sort only' => [['sort' => 'oldest']],
    'an empty search' => [['q' => '']],
]);

it('leaves the blocks out of a filtered or later page', function (array $get): void {
    expect(renderLandingArchive($get, [['type' => 'probe', 'text' => 'Tiles']]))
        ->not->toContain('Tiles')
        ->toContain('[list]');
})->with([
    'text' => [['q' => 'heart']],
    'the text 0' => [['q' => '0']],
    'provider' => [['provider' => 'ann']],
    'location' => [['location' => 'downtown']],
    'area of expertise' => [['expertise' => 'heart']],
    'one type' => [['type' => 'video']],
    'several types' => [['type' => ['video', 'article']]],
    'condition' => [['condition' => 'gout']],
    'treatment' => [['treatment' => 'surgery']],
    'page 2' => [['page' => '2']],
]);

it('leaves the blocks out of a later page addressed by path', function (): void {
    expect(renderLandingArchive([], [['type' => 'probe', 'text' => 'Tiles']], '/resources/page/2'))->not->toContain('Tiles')
        ->and(renderLandingArchive([], [['type' => 'probe', 'text' => 'Tiles']], '/resources'))->toContain('Tiles');
});

it('adds nothing for a landing entry with no blocks', function (): void {
    // The same output, spacing aside, as with the blocks left out by a filter
    $squeeze = static fn (string $html): string => (string) preg_replace('/\s+/', '', $html);

    expect($squeeze(renderLandingArchive([], [])))->toBe($squeeze(renderLandingArchive(['q' => 'heart'], [])))
        ->not->toContain('<h2>');
});
