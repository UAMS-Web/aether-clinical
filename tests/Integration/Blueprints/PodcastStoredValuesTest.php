<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Hidden;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Integer;

/**
 * The stored values of the podcast fields on the `audio` blueprint (UAMS-Web/aether-clinical#64).
 *
 * In a host, `aether-fieldtypes` takes over Statamic's `integer` and `hidden` handles, so a change
 * there changes what these fields store. The add-on is not in the test manifest, so the two
 * fieldtypes are registered here.
 *
 * @command  vendor/bin/pest tests/Integration/Blueprints/PodcastStoredValuesTest.php
 */
beforeEach(function (): void {
    // Take over the two core handles, as the add-on does in a host
    Integer::register();
    Hidden::register();
});

/**
 * The `audio` blueprint of the clinical resources collection.
 */
function podcastBlueprint(): StatamicBlueprint
{
    $blueprint = Blueprint::in('collections/clinical_resources')->get('audio');
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The clinical_resources collection serves no audio blueprint.');
    }

    return $blueprint;
}

/**
 * The fieldtype that handles one field of the `audio` blueprint.
 */
function podcastFieldtype(string $handle): mixed
{
    $field = podcastBlueprint()->field($handle);
    if (! $field instanceof Field) {
        throw new LogicException("The audio blueprint has no {$handle} field.");
    }

    return $field->fieldtype();
}

/**
 * The value stored for a field when the Control Panel submits the given string.
 */
function storedPodcastValue(string $handle, string $submitted): mixed
{
    $fields = podcastBlueprint()->fields()->addValues([$handle => $submitted]);
    $processed = $fields instanceof Fields ? $fields->process() : null;
    $values = $processed instanceof Fields ? $processed->values() : null;
    if (! $values instanceof Collection) {
        throw new LogicException("The audio blueprint processed no value for {$handle}.");
    }

    return $values->get($handle);
}

it('stores the episode and season numbers as integers', function (string $handle): void {
    // Expect the add-on's fieldtype, not Statamic's, to be the one under test
    expect(podcastFieldtype($handle))->toBeInstanceOf(Integer::class)
        ->and(storedPodcastValue($handle, '12'))->toBe(12);
})->with(['episode_number', 'season_number']);

it('stores a non-numeric source item id unchanged', function (): void {
    // A feed item id of the kind the sync writes
    $id = 'tag:feed.example,2026:episode-12';

    // Expect the add-on's fieldtype, not Statamic's, to be the one under test
    expect(podcastFieldtype('source_item_id'))->toBeInstanceOf(Hidden::class)
        ->and(storedPodcastValue('source_item_id', $id))->toBe($id);
});
