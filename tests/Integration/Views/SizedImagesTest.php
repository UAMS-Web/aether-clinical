<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Statamic\Assets\Asset;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The clinical templates request images near the size they show them at
 * (UAMS-Web/aether-clinical#423).
 *
 * @command  vendor/bin/pest tests/Integration/Views/SizedImagesTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('sized-images');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);

    config()->set('filesystems.disks.sized-images', ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-sized-images-'.getmypid(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('sized-images');
    $container->save();
});

/**
 * A saved image asset of a given width, with alternative text.
 */
function sizedImage(string $name, int $width): Asset
{
    $asset = mustBe(Asset::class, mustBe(AssetContainerInstance::class, AssetContainer::findByHandle('images'), 'the asset container')->makeAsset($name), 'an asset');
    $asset->upload(UploadedFile::fake()->image($name, $width, (int) ($width / 2)));
    $asset->set('alt', 'A "clinic" photo');
    $asset->save();

    return $asset;
}

/**
 * The `img` tags a partial prints.
 *
 * @param  array<string, mixed>  $context
 * @return list<string>
 */
function sizedImageTags(string $partial, array $context): array
{
    $html = (string) Antlers::parse('{{ partial:'.$partial.' }}', $context, true);
    preg_match_all('/<img\b[^>]*>/', $html, $tags);

    return $tags[0];
}

/**
 * The widths a tag's `srcset` offers.
 *
 * @return list<int>
 */
function sizedImageWidths(string $tag): array
{
    preg_match_all('/ (\d+)w(?:,|")/', $tag, $widths);

    return array_map(intval(...), $widths[1]);
}

dataset('image templates', [
    'area card' => ['clinical_expertise/card', 'featured_image_16_9', []],
    'resource card' => ['clinical_resources/card', 'featured_image_16_9', ['cover_image_query' => true]],
    'spotlight card' => ['clinical_resources/card', 'spotlight_image_wide', ['blueprint' => 'provider_spotlight']],
    'location card' => ['clinical_locations/card', 'featured_image', []],
    'infographic' => ['clinical_resources/show', 'infographic', ['blueprint' => 'infographic']],
    'wayfinding image' => ['clinical_locations/profile_details', 'interior_wayfinding_image', []],
    'resource row' => ['clinical_resources/row', 'featured_image_16_9', []],
]);

it('offers widths up to the stored one, never cropped', function (string $partial, string $field, array $context): void {
    /** @var array<string, mixed> $context */
    $context[$field] = sizedImage('photo.jpg', 1000);
    $tags = array_values(array_filter(sizedImageTags($partial, $context), fn (string $tag): bool => str_contains($tag, 'srcset=')));

    expect($tags)->toHaveCount(1)
        ->and(sizedImageWidths($tags[0]))->toBe([306, 455, 612, 910, 1000])
        ->and($tags[0])->toContain('width="1000"')
        ->and($tags[0])->toContain('fit=max')
        ->and($tags[0])->not->toContain('&h=')
        ->and($tags[0])->not->toContain('height=');
})->with('image templates');

it('offers nothing wider than 2400, nor than a small image', function (): void {
    $large = sizedImageTags('clinical_resources/show', ['blueprint' => 'infographic', 'infographic' => sizedImage('large.jpg', 3000)])[0];
    $small = sizedImageTags('clinical_resources/show', ['blueprint' => 'infographic', 'infographic' => sizedImage('small.jpg', 200)])[0];

    expect(sizedImageWidths($large))->toBe([306, 455, 612, 910, 1440, 2400])
        ->and($large)->toContain('width="3000"')
        ->and(sizedImageWidths($small))->toBe([200]);
});

it('prints an SVG and a GIF as stored, with escaped alternative text', function (string $name): void {
    $asset = mustBe(Asset::class, mustBe(AssetContainerInstance::class, AssetContainer::findByHandle('images'), 'the asset container')->makeAsset($name), 'an asset');
    $asset->disk()->put($name, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
    $asset->set('alt', 'A "clinic" drawing');
    $asset->save();

    $tag = sizedImageTags('clinical_resources/show', ['blueprint' => 'infographic', 'infographic' => $asset])[0];

    expect($tag)->toContain('src="/images/'.$name.'"')
        ->and($tag)->toContain('alt="A &quot;clinic&quot; drawing"')
        ->and($tag)->not->toContain('srcset');
})->with(['drawing.svg', 'moving.gif', 'LOOP.GIF']);

it('offers a location photo in the shape of each screen width, as on WordPress', function (): void {
    $html = html_entity_decode((string) Antlers::parse('{{ partial:clinical_locations/photos }}', ['resolved_gallery_image' => [sizedImage('photo.jpg', 1000)]], true));

    preg_match_all('/<source[^>]*>/', $html, $sources);
    $shapes = array_map(static fn (string $source): string => preg_match('/w=(\d+)&h=(\d+).*min-width: (\d+)px/s', $source, $found) === 1 ? "{$found[1]}x{$found[2]} from {$found[3]}" : $source, $sources[0]);

    expect($shapes)->toBe(['630x473 from 1350', '572x429 from 992', '992x558 from 768', '768x432 from 576', '576x324 from 1'])
        ->and($html)->toContain('single-image');
});

it("crops a resource row's image square beside the text and wide above it (UAMS-Web/aether-clinical#529)", function (?string $square, string $beside): void {
    $context = ['blueprint' => 'video', 'featured_image_16_9' => sizedImage('wide.jpg', 1600)];
    if ($square !== null) {
        $context['featured_image_1_1'] = sizedImage($square, 1000);
    }

    $html = (string) Antlers::parse('{{ partial:clinical_resources/row }}', $context, true);
    preg_match_all('~<source srcset="\S+/(wide|square)[^/]*\.jpg\?w=(\d+)&h=(\d+)&fit=crop\S* 1x, [^"]+ 2x" media="\(min-width: (\d+)px\)">~', $html, $sources, PREG_SET_ORDER);

    expect(array_map(fn (array $source): string => implode(' ', array_slice($source, 1)), $sources))->toBe([
        $beside.' 243 243 2054',
        $beside.' 184 184 1784',
        $beside.' 243 243 1200',
        $beside.' 184 184 930',
        'wide 580 326 768',
        $beside.' 95 95 576',
        'wide 510 286 1',
    ]);
})->with([
    'with a square image' => ['square.jpg', 'square'],
    'without one' => [null, 'wide'],
]);

it("leaves a row's SVG image, and an upright portrait, whole (UAMS-Web/aether-clinical#529)", function (array $context): void {
    /** @var array<string, mixed> $context */
    $html = (string) Antlers::parse('{{ partial:clinical_resources/row }}', $context, true);

    expect($html)->toContain('<img ')->not->toContain('<source');
})->with([
    'SVG' => [fn (): array => ['blueprint' => 'video', 'featured_image_16_9' => ['id' => 'images::a.svg', 'url' => '/a.svg', 'extension' => 'svg']]],
    'portrait' => [fn (): array => ['blueprint' => 'provider_spotlight', 'featured_provider' => ['portrait' => sizedImage('upright.jpg', 600)]]],
]);
