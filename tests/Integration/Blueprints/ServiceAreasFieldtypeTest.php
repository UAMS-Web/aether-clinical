<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;

/*
|--------------------------------------------------------------------------
| A service-area list saved before the grid opens in the Control Panel (UAMS-Web/aether-clinical#319)
|--------------------------------------------------------------------------
|
| The location blueprint's `service_areas` field is a grid of name, place ID and checked-date rows.
| A mobile unit saved earlier holds plain strings, which the stock Grid fieldtype cannot read as rows.
|
| @command vendor/bin/pest tests/Integration/Blueprints/ServiceAreasFieldtypeTest.php
*/

/**
 * The location blueprint's `service_areas` field.
 *
 * @return Field The field.
 */
function serviceAreasField(): Field
{
    $blueprint = Blueprint::in('collections/clinical_locations')->get('location');
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new RuntimeException('The location blueprint is not served.');
    }

    $field = $blueprint->field('service_areas');
    if (! $field instanceof Field) {
        throw new RuntimeException('The location blueprint has no service_areas field.');
    }

    return $field;
}

/**
 * The location blueprint's `service_areas` field, holding a stored value, as the Control Panel prepares it.
 *
 * @param  array<array-key, mixed>  $stored  The value as saved.
 * @return list<array<string, mixed>> The rows the edit form receives.
 */
function serviceAreaRowsAsEdited(array $stored): array
{
    $field = serviceAreasField();

    $field->setValue($stored);

    $prepared = $field->preProcess();
    if (! $prepared instanceof Field) {
        throw new RuntimeException('The field did not return itself.');
    }

    /** @var list<array<string, mixed>> $rows */
    $rows = $prepared->value();

    return $rows;
}

it('opens a location holding plain strings as rows named for them, with no place ID', function (): void {
    $rows = serviceAreaRowsAsEdited(['Pulaski County', '72205']);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['name'])->toBe('Pulaski County')
        ->and($rows[1]['name'])->toBe('72205')
        ->and($rows[0]['place_id'] ?? null)->toBeNull()
        ->and($rows[0]['_id'])->toBeString();
});

it('leaves a location already in the grid shape as it is', function (): void {
    $rows = serviceAreaRowsAsEdited([
        ['name' => 'Pulaski County', 'place_id' => 'ChIJ-example', 'place_id_checked' => '2026-12-01'],
        'Saline County',
    ]);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['name'])->toBe('Pulaski County')
        ->and($rows[0]['place_id'])->toBe('ChIJ-example')
        ->and($rows[1]['name'])->toBe('Saline County');
});

it('drops a blank string rather than opening a row that cannot be saved', function (): void {
    expect(serviceAreaRowsAsEdited(['', 'Pulaski County']))->toHaveCount(1);
});

it('opens a location with no service areas as an empty grid', function (): void {
    expect(serviceAreaRowsAsEdited([]))->toBe([]);
});

it('saves the rows in the grid shape', function (): void {
    $field = serviceAreasField();
    $field->setValue(serviceAreaRowsAsEdited(['Pulaski County']));

    $done = $field->process();
    if (! $done instanceof Field) {
        throw new RuntimeException('The field did not return itself.');
    }

    /** @var list<array<string, mixed>> $processed */
    $processed = $done->value();

    expect($processed)->toHaveCount(1)
        ->and($processed[0]['name'])->toBe('Pulaski County');
});
