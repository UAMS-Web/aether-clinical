<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Modifiers\ProviderNameLinks;

/**
 * The provider lists on area of expertise pages name each person by their display name, never by
 * the entry's sorting title (UAMS-Web/aether-clinical#491).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderListNamesTest.php
 */
const LISTED_TITLE = 'McCoy, Leonard (Bones)';

/**
 * A provider entry with the sorting title and the given display name.
 */
function listedProvider(?string $displayName): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('url')->andReturn('/provider/mccoy');
    $entry->shouldReceive('get')->with('title')->andReturn(LISTED_TITLE);
    $entry->shouldReceive('value')->with('display_name_full_with_clinical_credentials')
        ->andReturn($displayName === null ? null : ['text' => $displayName]);

    return mustBe(Entry::class, $entry, 'the provider double');
}

beforeEach(function (): void {
    // A stand-in `related_list` that prints each row it is handed
    $this->views = sys_get_temp_dir().'/provider-names-'.uniqid('', true);
    mkdir($this->views);
    file_put_contents(
        $this->views.'/_related_list.antlers.html',
        '{{ entries }}{{ unless editors_only }}<a href="{{ url }}">{{ title | sanitize }}</a>{{ /unless }}{{ /entries }}'
    );

    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation($this->views);
});

afterEach(function (): void {
    File::deleteDirectory($this->views);
});

it('turns providers into rows named by their display name, leaving out one with none', function (): void {
    $rows = app(ProviderNameLinks::class)->index([
        listedProvider('Leonard McCoy, M.D.'),
        listedProvider(null),
        'not-an-entry',
    ]);

    expect($rows)->toBe([['title' => 'Leonard McCoy, M.D.', 'url' => '/provider/mccoy', 'editors_only' => false]])
        ->and(app(ProviderNameLinks::class)->index(null))->toBe([]);
});

it('returns the entries of the people it would name, for a list of cards', function (): void {
    $named = listedProvider('Leonard McCoy, M.D.');

    expect(app(ProviderNameLinks::class)->index([$named, listedProvider(null)], ['entries']))->toBe([$named]);
});

it('lists the eligible providers by display name on the area page', function (): void {
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/_related.antlers.html'));
    $start = (int) strpos($source, '{{ $provider_links =');
    $call = substr($source, $start, (int) strpos($source, "\n", (int) strpos($source, ':entries="$provider_links"', $start)) - $start);

    // The page's own "Editors Only" switch must not reach the rows
    $html = (string) Antlers::parse($call, ['editors_only' => true, 'eligible_providers' => [listedProvider('Leonard McCoy, M.D.')]], true);

    expect($start)->toBeGreaterThan(0)
        ->and($html)->toContain('<a href="/provider/mccoy">Leonard McCoy, M.D.</a>')
        ->not->toContain('Bones');
});

it('leaves a provider with no display name out of the providers section', function (): void {
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/section.antlers.html'));
    $start = (int) strpos($source, '<ul class="aoe-section-list aoe-section-providers">');
    $list = substr($source, $start, (int) strpos($source, '</ul>', $start) - $start);

    $html = (string) Antlers::parse($list, ['eligible_providers' => [['title' => LISTED_TITLE, 'url' => '/provider/mccoy']]], true);

    expect($html)->not->toContain('<li')->not->toContain('Bones');
});

it('names each provider by display name in the providers section of an area', function (): void {
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/section.antlers.html'));
    $start = (int) strpos($source, '<ul class="aoe-section-list aoe-section-providers">');
    $list = substr($source, $start, (int) strpos($source, '</ul>', $start) - $start);

    $html = (string) Antlers::parse($list, ['eligible_providers' => [[
        'title' => LISTED_TITLE,
        'url' => '/provider/mccoy',
        'display_name_full_with_clinical_credentials' => ['text' => 'Leonard McCoy, M.D.'],
    ]]], true);

    expect($html)->toContain('>Leonard McCoy, M.D.</a>')
        ->toContain('data-name="leonard mccoy, m.d."')
        ->not->toContain('Bones')
        ->not->toContain('bones');
});
