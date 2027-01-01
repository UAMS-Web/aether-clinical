<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;

/**
 * The archive headline and featured image settings of the `uams_fad_settings` global
 * (UAMS-Web/aether-clinical#412).
 */
beforeEach(function (): void {
    // A stand-in `layout/article` that prints the title it is given, as the site's page header does
    $this->views = sys_get_temp_dir().'/archive-settings-'.uniqid('', true);
    // The listings need a whole site behind them, so each gets an empty stand-in
    foreach (['layout/_article' => '<h1>{{ title }}</h1>{{ slot }}', 'clinical_locations/_listing' => '', 'people/provider/_listing' => '', 'clinical_resources/_listing' => ''] as $partial => $body) {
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
 * @param  array<string, mixed>  $settings
 */
function renderArchive(string $partial, array $settings): string
{
    return (string) Antlers::parse(
        '{{ partial:'.$partial.' }}',
        ['title' => 'Our Page Title', 'uams_fad_settings' => $settings],
        true
    );
}

dataset('archives with a page title', [
    'providers' => ['people/provider/index', 'provider'],
    'locations' => ['clinical_locations/index', 'location'],
    'resources' => ['clinical_resources/index', 'clinical_resource'],
]);

it('prints the headline setting in place of the page title', function (string $partial, string $key): void {
    $html = renderArchive($partial, [$key.'_archive_headline' => 'Find <b> care']);

    expect($html)->toContain('<h1>Find &lt;b&gt; care</h1>')
        ->not->toContain('Our Page Title');
})->with('archives with a page title');

it('keeps the page title when the headline setting is empty', function (string $partial, string $key): void {
    expect(renderArchive($partial, [$key.'_archive_headline' => '']))->toContain('<h1>Our Page Title</h1>');
})->with('archives with a page title');

it('prints the featured image with its alt text', function (string $partial, string $key): void {
    $html = renderArchive($partial, [
        $key.'_archive_featured_image' => ['url' => '/assets/a.jpg', 'alt' => 'A "clinic"', 'width' => 1280, 'height' => 720],
    ]);

    expect($html)->toContain('src="/assets/a.jpg" alt="A &quot;clinic&quot;" width="1280" height="720"');
})->with('every archive');

it('marks an image with no alt text as decorative', function (string $partial, string $key): void {
    $html = renderArchive($partial, [$key.'_archive_featured_image' => ['url' => '/assets/a.jpg']]);

    expect($html)->toContain('src="/assets/a.jpg" alt="">');
})->with('every archive');

it('prints no image when the setting is empty', function (string $partial, string $key): void {
    expect(renderArchive($partial, [$key.'_archive_featured_image' => null]))->not->toContain('fad-featured-image');
})->with('every archive');

dataset('every archive', [
    'providers' => ['people/provider/index', 'provider'],
    'locations' => ['clinical_locations/index', 'location'],
    'expertise' => ['clinical_expertise/archive_header', 'expertise'],
    'resources' => ['clinical_resources/archive_header', 'clinical_resource'],
]);

it('prints the expertise heading only when the page has no header of its own (UAMS-Web/aether-clinical#460)', function (): void {
    $render = fn (array $data): string => (string) Antlers::parse('{{ partial:clinical_expertise/archive_header }}', $data, true);

    expect($render([]))->toContain('<h1 class="page-title text-center"')
        ->and($render(['title_options' => 'none']))->toContain('<h1 ')
        ->and($render(['title_options' => 'graphic']))->not->toContain('<h1')
        ->not->toContain('<section')
        ->and($render(['title_options' => 'graphic', 'uams_fad_settings' => ['expertise_archive_intro_text' => '<p>Intro</p>']]))
        ->toContain('<section class="archive-description container-fluid">')
        ->toContain('<p>Intro</p>');
});
