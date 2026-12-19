<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Every icon name this add-on registers has a file in Statamic's icon set, so no picker entry is blank.
 *
 * @command  vendor/bin/pest tests/Integration/RegisteredIconsTest.php
 */

/**
 * The icon names given to the page builder blocks and written in the add-on's YAML.
 *
 * @return list<string>
 */
function registeredIconNames(): array
{
    $registry = new BlockRegistry;
    new ServiceProvider(app())->registerBlocksWith($registry);
    $blocks = new ReflectionProperty($registry, 'entries')->getValue($registry);

    $names = array_column(is_array($blocks) && is_array($blocks[BlockRegistry::BLOCK] ?? null) ? $blocks[BlockRegistry::BLOCK] : [], 'icon');

    foreach (app('files')->allFiles(dirname(__DIR__, 2).'/resources') as $file) {
        if ($file->getExtension() === 'yaml') {
            preg_match_all('/^\s*icon:\s*[\'"]?([A-Za-z0-9_-]+)/m', $file->getContents(), $matches);
            $names = [...$names, ...$matches[1]];
        }
    }

    return array_values(array_unique(array_filter($names, is_string(...))));
}

it('registers only icons Statamic has', function (): void {
    $icons = dirname(__DIR__, 2).'/vendor/statamic/cms/resources/svg/icons';
    $names = registeredIconNames();

    // The block icons and the blueprint set icons are both read, so an empty list cannot pass
    expect($names)->toContain('home-house')
        ->and($names)->toContain('media-music-sound-equalizer')
        ->and(array_values(array_filter($names, fn (string $name): bool => ! is_file($icons.'/'.$name.'.svg'))))->toBe([]);
});
