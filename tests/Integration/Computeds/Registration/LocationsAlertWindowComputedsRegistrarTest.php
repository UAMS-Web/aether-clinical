<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Stache\Repositories\CollectionRepository;
use UAMSWeb\Aether\Clinical\Computeds\Registration\LocationsAlertWindowComputedsRegistrar;
use UAMSWeb\Aether\Clinical\Locations\AlertWindow;

covers(LocationsAlertWindowComputedsRegistrar::class);

/**
 * The alert window registrar adds one computed for the location's own alert and one for the
 * system-wide alert, each reading its own pair of dates (UAMS-Web/uams-statamic#75).
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Registration/LocationsAlertWindowComputedsRegistrarTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
    $this->travelTo(Carbon::parse('2026-07-11 15:00:00', 'UTC'));
});

/**
 * Resolve both computeds for a location, from the callbacks this registrar alone adds.
 *
 * @param  array<string, mixed>  $location  The location's stored fields.
 * @return array<string, mixed> The values by scoped key.
 */
function alertWindowComputedValues(array $location): array
{
    $repository = mustBe(CollectionRepository::class, Collection::getFacadeRoot(), 'the collection repository');
    $callbacks = new ReflectionProperty($repository, 'computedFieldCallbacks');
    $callbacks->setValue($repository, []);

    new LocationsAlertWindowComputedsRegistrar(new AlertWindow)->register();

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->andReturnUsing(fn (string $key): mixed => $location[$key] ?? null);

    return array_map(
        fn (mixed $callback): mixed => is_callable($callback) ? $callback($entry, null) : 'not callable',
        mustBeStringKeyed($callbacks->getValue($repository), 'the computed callbacks')
    );
}

/**
 * Save the Find-a-Doc Settings global with the given values.
 *
 * @param  array<string, mixed>  $values
 */
function saveAlertWindowSettings(array $values): void
{
    /** @var Statamic\Globals\GlobalSet $set */
    $set = GlobalSet::make('uams_fad_settings');
    $set->title('Find-a-Doc Settings');
    $set->save();

    /** @var Statamic\Sites\Site $site */
    $site = Site::default();

    /** @var Variables $variables */
    $variables = $set->makeLocalization($site->handle());
    $variables->data($values);
    $variables->save();
}

it('reads the location and the system-wide windows from their own fields', function (array $location, array $settings, bool $local, bool $system): void {
    /** @var array<string, mixed> $settings */
    saveAlertWindowSettings($settings);

    /** @var array<string, mixed> $location */
    expect(alertWindowComputedValues($location))->toBe([
        'clinical_locations.alert_outside_window' => $local,
        'clinical_locations.system_alert_outside_window' => $system,
    ]);
})->with([
    'no windows' => [[], [], false, false],
    'location not started' => [['alert_start' => '2026-07-12 00:00'], [], true, false],
    'location ended' => [['alert_end' => '2026-07-10 00:00'], [], true, false],
    'system not started' => [[], ['location_alert_start' => '2026-07-12 00:00'], false, true],
    'system ended' => [[], ['location_alert_end' => '2026-07-10 00:00'], false, true],
]);

it('leaves the system-wide alert in its window on a site without the settings global', function (): void {
    expect(alertWindowComputedValues([])['clinical_locations.system_alert_outside_window'] ?? null)->toBeFalse();
});
