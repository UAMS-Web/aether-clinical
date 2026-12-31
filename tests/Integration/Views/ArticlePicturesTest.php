<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as BlueprintInstance;
use Statamic\Fields\Field;
use Statamic\Fieldtypes\Bard;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PictureWithAltStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * Pictures inside a clinical resource's article (UAMS-Web/aether-clinical#511). The picture tag is
 * the host's, so a stand-in prints the values it was given.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ArticlePicturesTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('article-pictures');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('view')->addNamespace('aether-page-builder', dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('picture_with_alt', PictureWithAltStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);

    config()->set('filesystems.disks.article-pictures', ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-article-pictures-'.getmypid(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('article-pictures');
    $container->save();

    $asset = mustBe(AssetContainerInstance::class, AssetContainer::findByHandle('images'), 'the asset container')->makeAsset('scan.jpg');
    $asset->upload(UploadedFile::fake()->image('scan.jpg', 400, 300));
    $asset->set('alt', 'A scan');
    $asset->save();
});

/**
 * The article blueprint.
 */
function articleBlueprint(): BlueprintInstance
{
    return mustBe(BlueprintInstance::class, Blueprint::in('collections/clinical_resources')->get('article'), 'the article blueprint');
}

/**
 * A paragraph as the editor stores it.
 *
 * @return array<string, mixed>
 */
function articleParagraph(string $text): array
{
    return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
}

/**
 * A picture set as the editor and the importer store it.
 *
 * @return array<string, mixed>
 */
function articlePicture(string $image): array
{
    return ['type' => 'set', 'attrs' => ['id' => 'picture-1', 'values' => ['type' => 'image', 'image' => $image, 'align' => 'alignright', 'caption' => 'Fig. 1', 'alt_override' => 'A chest scan', 'display_media_credit' => false]]];
}

/**
 * The article field of the article blueprint.
 */
function articleField(): Field
{
    return mustBe(Field::class, articleBlueprint()->field('article'), 'the article field');
}

/**
 * The article body the resource page prints for a stored value.
 */
function articleBody(mixed $stored): string
{
    $augmented = mustBe(Field::class, articleField()->setValue($stored), 'the article field')->augment();
    $article = mustBe(Field::class, $augmented, 'the augmented field')->value();
    $html = (string) Antlers::parse('{{ partial:clinical_resources/show }}', ['blueprint' => 'article', 'article' => $article], true);
    preg_match('/<div class="clinical-resource-body">(.*?)<\/div>/s', $html, $body);

    return $body[1] ?? '';
}

it('offers the picture set and no other', function (): void {
    $field = articleField();
    $sets = collect((array) ($field->config()['sets'] ?? []))->flatMap(fn (mixed $group): array => (array) data_get($group, 'sets'));

    expect($sets->keys()->all())->toBe(['image'])
        ->and((array) data_get(mustBe(Bard::class, $field->fieldtype(), 'a Bard field')->flattenedSetsConfig(), 'image.fields'))->not->toBeEmpty();
});

it('prints the picture in its place, with its alignment, caption and alternative text', function (): void {
    $body = articleBody([articleParagraph('Before.'), articlePicture('scan.jpg'), articleParagraph('After.')]);

    expect($body)->toContain('class="alignright"', '<img src="scan.jpg" alt="A chest scan"', '<span class="caption-text">Fig.&nbsp;1</span>')
        ->and(preg_replace('/\s+/', ' ', strip_tags($body)))->toContain('Before.', 'Fig.&nbsp;1', 'After.')
        ->and(strpos($body, 'Before.'))->toBeLessThan((int) strpos($body, '<figure'))
        ->and(strpos($body, 'After.'))->toBeGreaterThan((int) strpos($body, '</figure>'));
});

it('prints an article without a picture as before', function (): void {
    expect(trim(articleBody([articleParagraph('One.'), articleParagraph('Two.')])))->toBe('<p>One.</p><p>Two.</p>')
        ->and(trim(articleBody('<p>Stored as text.</p>')))->toBe('<p>Stored as text.</p>');
});

it('prints nothing for a picture whose file is missing', function (): void {
    $body = articleBody([articleParagraph('Before.'), articlePicture('gone.jpg'), articleParagraph('After.')]);

    expect(preg_replace('/\s+/', '', $body))->toBe('<p>Before.</p><p>After.</p>');
});

it('leaves the location description fields without a set', function (): void {
    $blueprint = mustBe(BlueprintInstance::class, Blueprint::in('collections/clinical_locations')->get('location'), 'the location blueprint');
    $about = mustBe(Field::class, $blueprint->field('about'), 'the about field');

    expect($about->type())->toBe('bard')
        ->and($about->config()['sets'] ?? null)->toBeNull();
});
