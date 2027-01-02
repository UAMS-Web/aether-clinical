<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;
use UAMSWeb\Aether\Clinical\Tests\Support\FilledFadSettings;

/**
 * An area of expertise page and a clinical resource page hand the site's page header the kind of
 * page, and an area its parent, to print with the title (UAMS-Web/aether-clinical#490).
 *
 * The page header is the site's, so a stand-in article prints what it is handed. The site's own
 * tests cover how the header prints it.
 *
 * @command  vendor/bin/pest tests/Integration/Views/HeadingTypeAndParentTest.php
 */
beforeEach(function (): void {
    $this->views = sys_get_temp_dir().'/heading-type-'.uniqid('', true);
    File::makeDirectory($this->views.'/layout', recursive: true);
    file_put_contents(
        $this->views.'/layout/_article.antlers.html',
        '[title={{ title }}][type={{ heading_supertitle }}][parent={{ heading_parent_name }}][url={{ heading_parent_url }}]'
    );

    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation($this->views);

    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);
});

afterEach(function (): void {
    File::deleteDirectory($this->views);
});

/**
 * What a page template hands the site's article.
 *
 * @param  array<string, mixed>  $page
 */
function handedToArticle(string $view, array $page): string
{
    $source = (string) file_get_contents(servedResourcePath("views/{$view}.antlers.html"));

    // The sections follow the article, so only the first line is the article's
    return explode("\n", trim((string) Antlers::parse($source, $page, true)))[0];
}

it('names an area and its parent', function (): void {
    expect(handedToArticle('clinical_expertise/show', [
        'title' => 'Lung Cancer',
        'parent_expertise_name' => 'Cancer Care',
        'parent_expertise_url' => '/expertise/cancer',
    ]))->toBe('[title=Lung Cancer][type=Area of Expertise][parent=Cancer Care][url=/expertise/cancer]');
});

it('hands over no parent for an area without one', function (): void {
    expect(handedToArticle('clinical_expertise/show', [
        'title' => 'Cancer Care',
        'parent_expertise_name' => null,
        'parent_expertise_url' => null,
    ]))->toBe('[title=Cancer Care][type=Area of Expertise][parent=][url=]');
});

it('names neither for a content page under an area', function (string $blueprint): void {
    expect(handedToArticle('clinical_expertise/show', [
        'title' => 'Our Team',
        'blueprint' => $blueprint,
        'parent_expertise_name' => 'Cancer Care',
        'parent_expertise_url' => '/expertise/cancer',
    ]))->toBe('[title=Our Team][type=][parent=][url=]');
})->with(['landing_page', 'basic_page']);

it('names the kind of page as WordPress does, whatever the name settings hold', function (string $view, string $type): void {
    expect(handedToArticle($view, [
        'title' => 'Page',
        'blueprint' => 'article',
        'uams_fad_settings' => FilledFadSettings::all(),
    ]))->toContain("[title=Page][type={$type}]");
})->with([
    'area of expertise' => ['clinical_expertise/show', 'Area of Expertise'],
    'clinical resource' => ['clinical_resources/show', 'Clinical Resource'],
]);

it('names the kind of page of every type of clinical resource', function (string $blueprint, string $type): void {
    expect(handedToArticle('clinical_resources/show', ['title' => 'Page', 'blueprint' => $blueprint]))
        ->toBe("[title=Page][type={$type}][parent=][url=]");
})->with([
    ['article', 'Clinical Resource'],
    ['audio', 'Clinical Resource'],
    ['video', 'Clinical Resource'],
    ['infographic', 'Clinical Resource'],
    ['document', 'Clinical Resource'],
    ['provider_spotlight', 'Provider Spotlight'],
]);
