<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use UAMSWeb\Aether\Clinical\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-clinical');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-clinical-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-clinical.php')])
        ->and(array_values($paths))->toBe([config_path('aether-clinical.php')]);
});

it('merges the Press Ganey credential keys into the config', function (): void {
    // Read the merged config, whose values are null until the environment sets them
    $config = config('press_ganey');

    // Expect both keys the directory client reads, whatever the environment holds
    expect($config)->toBeArray()
        ->and(array_keys($config))->toBe(['app_id', 'app_secret']);
});
