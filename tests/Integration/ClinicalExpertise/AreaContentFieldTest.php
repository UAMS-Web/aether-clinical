<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Symfony\Component\Yaml\Yaml;

/**
 * An area of expertise shows its `content` field, and its page builder blocks wait for a later main page
 * (UAMS-Web/aether-clinical#566).
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalExpertise/AreaContentFieldTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('view')->addLocation(dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');
});

/**
 * The fields of the area of expertise blueprint's main tab, in the order the editor sees them.
 *
 * @return list<array<string, mixed>>
 */
function areaBlueprintFields(): array
{
    /** @var array{tabs: array{main: array{sections: list<array{fields: list<array<string, mixed>>}>}}} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_expertise/clinical_expertise.yaml'));

    return array_merge(...array_column($parsed['tabs']['main']['sections'], 'fields'));
}

/**
 * The area page as rendered for an entry of the given blueprint, holding both a content field and a block.
 */
function renderedAreaPage(string $blueprint, mixed $content): string
{
    return (string) Antlers::parse('{{ partial:clinical_expertise/show }}', [
        'blueprint' => $blueprint,
        'title' => 'Knees',
        'content' => $content,
        'page_builder' => [['type' => 'uamsweb_block_cta']],
    ], true);
}

it('offers a content field before the page builder, with the sets an article has', function (): void {
    $fields = areaBlueprintFields();
    $handles = array_map(fn (array $field): mixed => $field['handle'] ?? $field['import'] ?? null, $fields);
    $content = array_search('content', $handles, true);

    expect(array_slice($handles, (int) $content, 1))->toBe(['content'])
        ->and(array_slice($handles, (int) $content + 1))->toContain('aether-page-builder::page_builder')
        ->and($fields[(int) $content]['field'] ?? null)->toBe('aether-page-builder::article_with_sets.article_with_sets');
});

it('says on the page builder field that its blocks are not shown yet', function (): void {
    $import = collect(areaBlueprintFields())->firstWhere('import', 'aether-page-builder::page_builder');

    expect(data_get($import, 'config.page_builder.instructions'))->toContain('not shown yet');
});

it('prints an area of expertise its content and none of its blocks', function (mixed $content): void {
    $html = renderedAreaPage('clinical_expertise', $content);

    expect($html)->toContain('<h2>Knee care</h2>')
        ->toContain('content-width expertise-content')
        ->not->toContain('[call to action:');
})->with([
    'text and sets' => [[['type' => 'text', 'text' => '<h2>Knee care</h2>']]],
    'plain HTML' => ['<h2>Knee care</h2>'],
]);

it('prints nothing for an area of expertise with no content', function (): void {
    expect(renderedAreaPage('clinical_expertise', null))->not->toContain('expertise-content');
});

it('prints a landing or basic page its blocks as before', function (string $blueprint): void {
    $html = renderedAreaPage($blueprint, [['type' => 'text', 'text' => '<h2>Knee care</h2>']]);

    expect($html)->toContain('[call to action:')
        ->not->toContain('Knee care')
        ->not->toContain('expertise-content');
})->with(['landing_page', 'basic_page']);
