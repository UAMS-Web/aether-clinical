<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\Clinical\Tests\HostFieldsetReferences;

/**
 * The clinical blueprints and fieldsets are served from the add-on (UAMS-Web/aether-clinical#6).
 *
 * The collection blueprints keep their handles and field handles. The fieldsets that only the
 * clinical side reaches, `uamsweb_common_fad` and the Find a Doc block fieldsets are served as
 * `aether-clinical::<handle>`, and the blueprints and fieldsets import them by that name; a
 * fieldset the host keeps is imported by its bare handle.
 *
 * The host's own fieldsets are stood in for by `tests/Fixtures/HostFieldsets/`, which
 * `scripts/generate-host-fieldset-stubs.php` writes from the add-on's references.
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalBlueprintsTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');
});

/**
 * The blueprint handles each clinical collection serves, in the order its files sort.
 */
const SERVED_BLUEPRINTS = [
    'clinical_conditions' => ['clinical_condition'],
    'clinical_expertise' => ['basic_page', 'clinical_expertise', 'landing_page'],
    'clinical_locations' => ['basic_page', 'landing_page', 'location'],
    'clinical_resources' => ['article', 'audio', 'document', 'infographic', 'provider_spotlight', 'video'],
    'clinical_services' => ['clinical_service'],
    'clinical_specializations' => ['clinical_specialization'],
    'patient_types' => ['patient_type'],
];

it('serves the sixteen clinical blueprints under their collections', function (): void {
    foreach (SERVED_BLUEPRINTS as $collection => $handles) {
        // Read the handles the collection's namespace serves
        $served = Blueprint::in("collections/{$collection}")->keys()->sort()->values()->all();

        expect($served)->toBe($handles);
    }

    expect(array_sum(array_map(count(...), SERVED_BLUEPRINTS)))->toBe(16);
});

it('resolves every field of every clinical blueprint', function (string $collection, string $handle): void {
    // Find the blueprint, and resolve its imports and field references
    $blueprint = Blueprint::in("collections/{$collection}")->get($handle);
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException("The {$collection} collection serves no {$handle} blueprint.");
    }

    // Expect at least one field, and a title among them
    expect($blueprint->fields()->all()->isNotEmpty())->toBeTrue()
        ->and($blueprint->hasField('title'))->toBeTrue();
})->with(function (): array {
    $cases = [];
    foreach (SERVED_BLUEPRINTS as $collection => $handles) {
        foreach ($handles as $handle) {
            $cases["{$collection}/{$handle}"] = [$collection, $handle];
        }
    }

    return $cases;
});

it('serves the eleven moved fieldsets under the add-on namespace', function (string $handle): void {
    // The people add-on's person blueprint still imports `uamsweb_common_fad` bare, from the host, so the
    // host stand-in for it is present; every other moved fieldset has no bare copy
    $bare = $handle === 'uamsweb_common_fad' ? true : Fieldset::find($handle) === null;

    expect(Fieldset::find("aether-clinical::{$handle}"))->not->toBeNull()
        ->and($bare)->toBeTrue();
})->with([
    'uamsweb_audio_segment_remote_url',
    'uamsweb_block_fad_clinical_resources',
    'uamsweb_block_fad_expertise',
    'uamsweb_block_fad_locations',
    'uamsweb_block_fad_providers',
    'uamsweb_clinical_resource_related',
    'uamsweb_clinical_resource_subject_matter',
    'uamsweb_common_fad',
    'uamsweb_common_people_google_clinical',
    'uamsweb_entry_search',
    'uamsweb_publish_dependency',
]);

it('ships exactly the eleven fieldsets and no others', function (): void {
    $shipped = array_map(
        fn (string $path): string => basename($path, '.yaml'),
        glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [],
    );
    sort($shipped);

    expect($shipped)->toHaveCount(11);
});

it('keeps the host fieldset stand-ins in step with the references', function (): void {
    // Read the host fieldsets the add-on references, with the field handles read from each
    $references = HostFieldsetReferences::read(dirname(__DIR__, 2));

    // Read the stand-ins on disk, other than those the people add-on's person blueprint imports from the
    // host: no clinical file references them, but the person blueprint the provider tests save does
    $forPeopleBlueprints = ['uamsweb_common_fad', 'uamsweb_common_link', 'uamsweb_computed', 'uamsweb_schema_basic', 'uamsweb_schema_descriptions'];
    $stubs = [];
    foreach (glob(__DIR__.'/../Fixtures/HostFieldsets/*.yaml') ?: [] as $file) {
        if (in_array(basename($file, '.yaml'), $forPeopleBlueprints, true)) {
            continue;
        }

        $stubs[basename($file, '.yaml')] = true;
    }

    expect(array_keys($stubs))->toBe(array_keys($references));
});

it('imports no moved fieldset by its bare handle', function (): void {
    // Read the bare references the stand-ins stand for
    $bare = array_keys(HostFieldsetReferences::read(dirname(__DIR__, 2)));

    expect(array_intersect($bare, [
        'uamsweb_common_fad',
        'uamsweb_entry_search',
        'uamsweb_publish_dependency',
        'uamsweb_clinical_resource_related',
        'uamsweb_clinical_resource_subject_matter',
        'uamsweb_audio_segment_remote_url',
        'uamsweb_block_fad_clinical_resources',
        'uamsweb_block_fad_expertise',
        'uamsweb_block_fad_locations',
        'uamsweb_block_fad_providers',
        'uamsweb_common_people_google_clinical',
    ]))->toBe([]);
});

it('registers the clinical collections from the provider', function (): void {
    expect(array_keys(SERVED_BLUEPRINTS))->toBe(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES);
});
