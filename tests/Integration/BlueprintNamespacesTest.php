<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use UAMSWeb\Aether\Clinical\ServiceProvider;

/**
 * The clinical collection blueprints and fieldsets are served from the add-on.
 *
 * The collection blueprints keep their handles, each read from its own directory
 * under `resources/collection-blueprints/`. The fieldsets are served as
 * `aether-clinical::<handle>`, the namespace Statamic gives an add-on's
 * `resources/fieldsets/`.
 *
 * That the registered directories serve the blueprints and fieldsets is
 * `ClinicalBlueprintsTest`'s; this file pins the registration.
 *
 * @command  vendor/bin/pest tests/Integration/BlueprintNamespacesTest.php
 */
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
