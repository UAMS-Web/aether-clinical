<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The Alert section of a location's profile outside the scheduled window of either alert
 * (UAMS-Web/uams-statamic#75), and the two fields that hold the location's window.
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationAlertWindowTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render the profile details of a location with both alerts set.
 *
 * @param  array<string, mixed>  $location  The fields to set over them.
 */
function renderAlertWindowDetails(array $location): string
{
    return (string) Antlers::parse('{{ partial:clinical_locations/profile_details }}', [
        'title' => 'Downtown Clinic',
        'alert_heading' => 'Local Heading',
        'alert_body' => '<p>LOCAL</p>',
        'uams_fad_settings' => [
            'location_alert_heading' => 'System Heading',
            'location_alert_body' => '<p>SYSTEM</p>',
            'location_alert_color' => 'alert-danger',
        ],
        ...$location,
    ], true);
}

it('applies the modification inside its window, and with no window at all', function (array $window): void {
    /** @var array<string, mixed> $window */
    $override = renderAlertWindowDetails(['alert_modification' => 'override', ...$window]);
    $suppress = renderAlertWindowDetails(['alert_modification' => 'suppress', ...$window]);

    expect($override)->toContain('Local Heading')
        ->toContain('LOCAL')
        ->not->toContain('SYSTEM')
        ->and($suppress)->not->toContain('location-alert');
})->with([
    'inside' => [['alert_outside_window' => false, 'system_alert_outside_window' => false]],
    'no window' => [[]],
]);

it('falls back to the system alert outside the location window, whatever the modification', function (string $modification): void {
    $html = renderAlertWindowDetails(['alert_modification' => $modification, 'alert_outside_window' => true]);

    expect($html)->toContain('System Heading')
        ->toContain('SYSTEM')
        ->toContain('location-alert-danger')
        ->not->toContain('LOCAL')
        ->not->toContain('Local Heading');
})->with(['suppress', 'override', 'prepend', 'append']);

it('renders no alert outside the system window for a location with no modification', function (): void {
    $html = renderAlertWindowDetails(['alert_modification' => 'nothing', 'system_alert_outside_window' => true]);

    expect($html)->not->toContain('location-alert');
});

it('keeps the location alert outside the system window, without the system copy', function (string $modification): void {
    $html = renderAlertWindowDetails(['alert_modification' => $modification, 'system_alert_outside_window' => true]);

    expect($html)->toContain('LOCAL')
        ->not->toContain('SYSTEM')
        ->not->toContain('System Heading');
})->with(['override', 'prepend', 'append']);

it('renders no alert when both windows are over', function (): void {
    $html = renderAlertWindowDetails([
        'alert_modification' => 'override',
        'alert_outside_window' => true,
        'system_alert_outside_window' => true,
    ]);

    expect($html)->not->toContain('location-alert');
});

it('declares both bounds as optional Central dates with a time', function (string $handle): void {
    /** @var array{tabs: array{alert: array{sections: list<array{fields: list<array{handle: string, field: array<string, mixed>|string}>}>}}} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $fields = array_column($parsed['tabs']['alert']['sections'][0]['fields'], 'field', 'handle');

    expect($fields[$handle] ?? null)
        ->toHaveKey('type', 'date')
        ->toHaveKey('time_enabled', true)
        ->toHaveKey('timezone', 'America/Chicago')
        ->not->toHaveKey('validate');
})->with(['alert_start', 'alert_end']);
