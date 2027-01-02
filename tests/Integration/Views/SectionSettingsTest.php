<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Facades\Taxonomy;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;

/**
 * The section title, introduction and image settings of the `uams_fad_settings` global
 * (UAMS-Web/aether-clinical#410).
 */
beforeEach(function (): void {
    // A stand-in `related_list` that prints what it is handed
    $this->views = sys_get_temp_dir().'/section-settings-'.uniqid('', true);
    mkdir($this->views);
    file_put_contents(
        $this->views.'/_related_list.antlers.html',
        '<h2>{{ heading }}</h2>{{ if fad_intro }}<p>{{ fad_intro }}</p>{{ /if }}{{ fad_image }}<img src="{{ url }}">{{ /fad_image }}'
    );

    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation($this->views);
    // The region filter of an area of expertise page lists the regions
    mustBe(TaxonomyInstance::class, Taxonomy::make('regions'), 'the taxonomy')->save();
});

afterEach(function (): void {
    File::deleteDirectory($this->views);
});

/**
 * @param  array<string, mixed>  $settings
 * @param  array<mixed>  $context
 */
function renderSection(string $partial, array $settings, array $context): string
{
    return (string) Antlers::parse(
        '{{ partial:'.$partial.' }}',
        [...$context, 'uams_fad_settings' => $settings],
        true
    );
}

/**
 * @return list<array<string, mixed>>
 */
function oneEntry(): array
{
    return [['title' => 'One', 'url' => '/one', 'published' => true]];
}

dataset('sections', [
    'resource page locations' => ['clinical_resources/related', 'location', 'clinical_resource', ['clinical_locations' => 'entries']],
    'resource page areas' => ['clinical_resources/related', 'expertise', 'clinical_resource', ['clinical_expertise' => 'entries']],
    'expertise page areas' => ['clinical_expertise/related', 'expertise', 'expertise', ['clinical_expertise_related' => 'entries']],
    'expertise page resources' => ['clinical_expertise/related', 'clinical_resource', 'expertise', ['clinical_resources' => 'entries']],
    'expertise page locations' => ['clinical_expertise/related', 'location', 'expertise', ['clinical_locations' => 'entries']],
]);

it('prints the title, introduction and image of a section, except the title on an area of expertise page', function (string $partial, string $kind, string $page, array $context): void {
    $context = array_fill_keys(array_keys($context), oneEntry());

    $html = renderSection($partial, [
        "{$kind}_fpage_title_{$page}" => 'Ours <b>',
        "{$kind}_fpage_intro_{$page}" => 'Read <this>',
        "{$kind}_fpage_featured_image_{$page}" => ['url' => '/assets/s.jpg'],
    ], $context);

    // The heading of an area of expertise page is WordPress's own (UAMS-Web/aether-clinical#593)
    expect(preg_match('~Ours &lt;b&gt;(</span>)?</h2>~', $html))->toBe($page === 'expertise' ? 0 : 1)
        ->and($html)->toContain('Read &lt;this&gt;</p>')
        ->toContain('src="/assets/s.jpg"');
})->with('sections');

it('keeps the built-in heading when the title is empty', function (string $partial, string $kind, string $page, array $context): void {
    $context = array_fill_keys(array_keys($context), oneEntry());

    $html = renderSection($partial, [], $context);

    expect($html)->toContain('</h2>')
        ->not->toContain('fad-section-lede')
        // No placeholder such as `[Area of Expertise Title]` or `[the Location Title]` is left
        ->not->toMatch('/\[(the )?[A-Z]/');
})->with('sections');

/**
 * @param  array<string, mixed>  $settings
 * @param  array<mixed>  $context
 */
function fadText(array $settings, array $context = []): string
{
    return (string) Antlers::parse(
        "{{ fad_name:text setting='location_fpage_title_provider' }}",
        [...$context, 'uams_fad_settings' => $settings],
        true
    );
}

it('fills the placeholders from the page', function (): void {
    $settings = ['location_fpage_title_provider' => '[Area of Expertise Title] [Providers]', 'provider_plural_name' => 'Doctors'];
    $atLocation = ['location_fpage_title_provider' => 'At [the Location Title]'];

    expect(fadText($settings, ['title' => 'Heart', 'collection' => 'clinical_expertise']))->toBe('Heart Doctors')
        ->and(fadText($atLocation, ['title' => 'Heart Clinic', 'collection' => 'clinical_locations']))->toBe('At Heart Clinic')
        // A page of another kind has no title to give
        ->and(fadText($settings, ['title' => 'Managing Diabetes', 'collection' => 'clinical_resources']))->toBe('')
        ->and(fadText($atLocation, ['title' => 'Heart', 'collection' => 'clinical_expertise']))->toBe('')
        ->and(fadText(
            ['location_fpage_title_provider' => "[Provider Short Name], [Provider Short Name's] offices"],
            ['display_name_short_with_prefix' => ['text' => 'Dr. Ross']]
        ))->toBe('Dr. Ross, Dr. Ross&#039; offices');
});

it('shows no placeholder it cannot fill', function (): void {
    expect(fadText(['location_fpage_title_provider' => 'Where [Provider Short Name] works']))->toBe('')
        ->and(fadText(['location_fpage_title_provider' => 'Where [Nobody] works'], ['title' => 'Heart']))->toBe('');
});
