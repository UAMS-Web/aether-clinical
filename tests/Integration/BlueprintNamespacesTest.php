<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\Clinical\ServiceProvider;

/**
 * The clinical collection blueprints and fieldsets are served from the add-on.
 *
 * The collection blueprints keep their handles, each read from its own directory
 * under `resources/collection-blueprints/`. The fieldsets are served as
 * `aether-clinical::<handle>`, the namespace Statamic gives an add-on's
 * `resources/fieldsets/`.
 *
 * The directories hold the blueprints and fieldsets the later move tickets bring in,
 * so each test writes one file under a name no other worker uses and removes it.
 *
 * @command  vendor/bin/pest tests/Integration/BlueprintNamespacesTest.php
 */

/**
 * Write a file into a directory of the add-on, run a callback, and remove the file.
 *
 * @param  string  $directory  The add-on directory to write into.
 * @param  string  $name  The file's name, unique to the calling worker.
 * @param  string  $contents  The file's contents.
 * @param  Closure(): mixed  $callback  The code to run while the file exists.
 */
function withAddonFile(string $directory, string $name, string $contents, Closure $callback): mixed
{
    // Write the file
    $path = $directory.'/'.$name;
    file_put_contents($path, $contents);

    try {
        return $callback();
    } finally {
        // Remove the file even when the callback fails
        @unlink($path);
    }
}

it('registers the seven clinical collections', function (): void {
    expect(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES)->toBe([
        'clinical_conditions',
        'clinical_expertise',
        'clinical_locations',
        'clinical_resources',
        'clinical_services',
        'clinical_specializations',
        'patient_types',
    ]);
});

it('reads each collection blueprint from the add-on directory', function (string $collection): void {
    // Read the directory registered for the collection
    $registered = Blueprint::getAdditionalNamespaces()->get("collections.{$collection}");
    if (! is_string($registered)) {
        throw new LogicException("No directory is registered for the {$collection} collection.");
    }

    expect(realpath($registered))->toBe(realpath(__DIR__."/../../resources/collection-blueprints/{$collection}"))
        ->and(ServiceProvider::collectionBlueprintPath($collection))->toBe($registered);
})->with(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES);

it("serves each collection blueprint under the collection's own namespace", function (string $collection): void {
    // Make the collection, as the host's content does
    Collection::make($collection)->save();

    // Add a blueprint under a handle only this worker uses
    $handle = 'probe_'.str_replace('.', '_', uniqid('', true));
    $served = withAddonFile(
        ServiceProvider::collectionBlueprintPath($collection),
        "{$handle}.yaml",
        "title: Probe\nsections:\n  main:\n    fields:\n      -\n        handle: title\n        field:\n          type: text\n",
        fn (): bool => Blueprint::in("collections/{$collection}")->has($handle),
    );

    expect($served)->toBeTrue();
})->with(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES);

it('serves the add-on fieldsets under the add-on namespace', function (): void {
    // Add a fieldset under a handle only this worker uses
    $handle = 'probe_'.str_replace('.', '_', uniqid('', true));
    $found = withAddonFile(
        __DIR__.'/../../resources/fieldsets',
        "{$handle}.yaml",
        "title: Probe\nfields:\n  -\n    handle: probe\n    field:\n      type: text\n",
        fn (): array => [Fieldset::find("aether-clinical::{$handle}") !== null, Fieldset::find($handle) === null],
    );

    expect($found)->toBe([true, true]);
});
