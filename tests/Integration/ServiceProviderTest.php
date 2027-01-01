<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\Clinical\Tags\ListUpdates;
use UAMSWeb\Aether\Clinical\Tags\LocationsDistance;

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

it('publishes each front-end script under the add-on tag', function (string $source, string $target): void {
    // Read the paths published under the add-on's tag
    $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'aether-clinical');

    // Expect the script to publish to where its template tag reads it from
    expect($paths)->toHaveKey($source, public_path($target))
        ->and(is_file($source))->toBeTrue();
})->with([
    'list updates' => [ListUpdates::SCRIPT_SOURCE, ListUpdates::SCRIPT_PATH],
    'sort by distance' => [LocationsDistance::SCRIPT_SOURCE, LocationsDistance::SCRIPT_PATH],
]);

it('merges the Press Ganey credential keys into the config', function (): void {
    // Expect both keys the directory client reads, whatever the environment holds (a value is null until it sets one)
    expect(config('press_ganey'))->toBeArray()->toHaveKeys(['app_id', 'app_secret']);
});
