<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\YAML;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;

/**
 * The sitemap rules and switches of the clinical locations and resources (UAMS-Web/aether-clinical#384).
 *
 * @command  vendor/bin/pest tests/Integration/SitemapRulesTest.php
 */

/**
 * A location with the values named.
 *
 * @param  mixed  $values  The stored values, by handle.
 */
function sitemapLocation(mixed $values): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('value')->andReturnUsing(static fn (string $handle): mixed => is_array($values) ? ($values[$handle] ?? null) : null);

    return mustBe(Entry::class, $entry, 'an entry');
}

it('lists a location visitors can open and leaves the others out', function (array $values, bool $listed): void {
    $rule = app(SitemapInclusionRules::class)->all()['clinical_locations'];

    expect($rule(sitemapLocation($values), null))->toBe($listed);
})->with([
    'public' => [[], true],
    'Editors Only' => [['editors_only' => true], false],
    'password protected' => [['password_protected' => true], false],
    'toggled off' => [['include_in_xml_sitemap' => false], false],
]);

it('gives every blueprint of both collections the sitemap switch', function (string $file): void {
    $contents = (array) YAML::file($file)->parse();

    expect(json_encode($contents, JSON_THROW_ON_ERROR))->toContain('"import":"aether-seo::uamsweb_entry_sitemap"');
})->with(function (): array {
    $root = dirname(__DIR__, 2).'/resources/collection-blueprints';
    $files = [...glob("{$root}/clinical_locations/*.yaml") ?: [], ...glob("{$root}/clinical_resources/*.yaml") ?: []];

    return array_combine(array_map(static fn (string $file): string => basename(dirname($file)).'/'.basename($file), $files), array_map(static fn (string $file): array => [$file], $files));
});
