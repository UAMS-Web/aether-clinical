<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * The text on setting up an appointment is offered whatever the location's two appointment
 * questions say (UAMS-Web/aether-clinical#485). The profile shows it whenever it is filled, and
 * the Control Panel does not save a field its `if` hides, so a condition here would remove the
 * text the next time an editor saved the location.
 *
 * @command  vendor/bin/pest tests/Integration/Blueprints/LocationAppointmentSetupFieldTest.php
 */
it('offers the setting-up text without a condition', function (): void {
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array<string, mixed>>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $configs = [];
    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (($field['handle'] ?? null) === 'setting_up_appointment_info') {
                    $configs[] = $field['config'] ?? [];
                }
            }
        }
    }

    expect($configs)->toHaveCount(1)
        ->and($configs[0])->toHaveKey('display')
        ->not->toHaveKeys(['if'])
        ->not->toHaveKeys(['if_any'])
        ->not->toHaveKeys(['unless']);
});
