<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/*
|--------------------------------------------------------------------------
| The profile action bar (UAMS-Web/aether-clinical#344)
|--------------------------------------------------------------------------
|
| One shared partial renders Make an Appointment, Call, Get Directions and Parking Instructions from the
| entry's own data. The views are rendered through Antlers with the data a location resolves to: an
| action without data is left out, and a bar without actions renders nothing.
|
| @command vendor/bin/pest tests/Integration/Views/ProfileActionBarTest.php
*/

beforeEach(function (): void {
    // The host's modifiers, which the partial calls on editor text
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app('statamic.modifiers')->put('without_editors_only', WithoutEditorsOnly::class);
});

/**
 * A location's resolved data, with any field overridden.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function actionBarData(array $overrides = []): array
{
    return $overrides + [
        'title' => 'Heart Clinic',
        'resolved_street_address' => '4301 Example St.',
        'resolved_city' => 'Little Rock',
        'resolved_state' => 'AR',
        'resolved_postal_code' => '72205',
        'phone' => '5015550100',
        'hides_address' => false,
    ];
}

/**
 * Render the shared action bar for a location, with partial parameters.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, string>  $params
 */
function renderActionBar(array $data, array $params = []): string
{
    $title = $data['title'] ?? '';
    $params += ['name' => \is_string($title) ? $title : ''];
    $template = '{{ partial:clinical_locations/action_bar :name="name" :appointment_href="appointment_href" :appointment_name="appointment_name" :show_parking="show_parking" }}';

    return trim((string) Antlers::parse($template, $data + $params + ['appointment_href' => '', 'appointment_name' => '', 'show_parking' => ''], true));
}

it('shows Call and Get Directions for a location with a phone and an address', function (): void {
    $html = renderActionBar(actionBarData());

    expect($html)
        ->toContain('profile-action-bar')
        ->toContain('href="tel:5015550100"')
        ->toContain('>Call</a>')
        ->toContain('google.com/maps/dir')
        ->toContain('>Get Directions</a>')
        ->not->toContain('Parking Instructions')
        ->not->toContain('Make an Appointment');
});

it('names the location in each accessible name, after the visible text', function (): void {
    $html = renderActionBar(actionBarData(['resolved_parking_instructions' => 'Garage B']), ['show_parking' => 'true', 'appointment_href' => '#appointment-info-1', 'appointment_name' => 'Dr. Kirk']);

    expect($html)
        ->toContain('aria-label="Call Heart Clinic at')
        ->toContain('aria-label="Get directions to Heart Clinic"')
        ->toContain('aria-label="Parking instructions for Heart Clinic"')
        ->toContain('aria-label="Make an Appointment with Dr. Kirk"');
});

it('picks the Call number the way the location card does', function (): void {
    $shared = renderActionBar(actionBarData(['shared_phone_number' => true, 'shared_phone' => '5015550111', 'phone_appointment_new' => '5015550122']));
    $appointment = renderActionBar(actionBarData(['shared_phone_number' => false, 'shared_phone' => '5015550111', 'phone_appointment_new' => '5015550122']));
    $general = renderActionBar(actionBarData(['phone_appointment_new' => '']));

    expect($shared)->toContain('tel:5015550111')
        ->and($appointment)->toContain('tel:5015550122')
        ->and($general)->toContain('tel:5015550100');
});

it('leaves out Call when the location has no number, and Get Directions when it has no address', function (): void {
    $noPhone = renderActionBar(actionBarData(['phone' => '']));
    $noAddress = renderActionBar(actionBarData([
        'resolved_street_address' => '',
        'resolved_city' => '',
        'resolved_state' => '',
        'resolved_postal_code' => '',
    ]));

    expect($noPhone)->not->toContain('>Call</a>')->toContain('Get Directions')
        ->and($noAddress)->not->toContain('Get Directions')->toContain('>Call</a>');
});

it('shows no Get Directions for a mobile unit', function (): void {
    $html = renderActionBar(actionBarData(['hides_address' => true]));

    expect($html)->not->toContain('Get Directions')->toContain('>Call</a>');
});

it('shows Parking Instructions only on a location profile that has the Parking section', function (): void {
    $data = actionBarData(['resolved_parking_facility_name' => 'Garage B']);

    expect(renderActionBar($data, ['show_parking' => 'true']))->toContain('href="#parking-info"')
        ->and(renderActionBar($data))->not->toContain('Parking Instructions')
        ->and(renderActionBar(actionBarData(), ['show_parking' => 'true']))->not->toContain('Parking Instructions');
});

it('shows Make an Appointment only when the profile passes the anchor', function (): void {
    $with = renderActionBar(actionBarData(), ['appointment_href' => '#appointment-info-1', 'appointment_name' => 'Dr. Kirk']);
    $without = renderActionBar(actionBarData());

    expect($with)->toContain('href="#appointment-info-1"')->toContain('>Make an Appointment</a>')
        ->and($without)->not->toContain('Make an Appointment');
});

it('renders no bar and no empty container for an entry with none of the data', function (): void {
    $html = renderActionBar(['title' => 'Empty', 'hides_address' => false]);

    expect($html)->toBe('');
});

it('escapes an editor-entered name in an accessible name', function (): void {
    $html = renderActionBar(actionBarData(['title' => 'Heart "Clinic" <b>']));

    expect($html)->not->toContain('<b>');
});

it('renders the bar from the location profile, and from the provider profile above the primary location', function (): void {
    $location = (string) file_get_contents(servedResourcePath('views/clinical_locations/show.antlers.html'));
    $provider = (string) file_get_contents(servedResourcePath('views/people/provider/_profile.antlers.html'));
    $overview = (string) file_get_contents(servedResourcePath('views/clinical_locations/_profile_overview.antlers.html'));

    expect($location)->toContain('partial:clinical_locations/action_bar')
        ->and($location)->toContain('show_parking="true"')
        ->and($overview)->not->toContain('location-actions')
        ->and(strpos($provider, 'partial:people/provider/action_bar'))->toBeLessThan((int) strpos($provider, 'partial:people/provider/primary_location'));
});

/**
 * Render the provider bar for a provider with the given locations.
 *
 * @param  list<array<string, mixed>>  $locations
 */
function renderProviderActionBar(bool $eligible, array $locations): string
{
    $scope = [
        'appointment_context' => ['eligible' => $eligible],
        'display_name_short_with_prefix' => ['text' => 'Dr. Kirk'],
        'clinical_locations' => $locations,
    ];

    return trim((string) Antlers::parse('{{ partial:people/provider/action_bar }}', $scope, true));
}

it('gives a provider the first listed location for Call and Get Directions, and leaves out an Editors Only one', function (): void {
    $html = renderProviderActionBar(true, [
        actionBarData(['title' => 'Staff Place', 'editors_only' => true, 'phone' => '5015550999']),
        actionBarData(['title' => 'Heart Clinic']),
        actionBarData(['title' => 'Second Clinic', 'phone' => '5015550777']),
    ]);

    expect($html)
        ->toContain('Make an Appointment with Dr. Kirk')
        ->toContain('href="#appointment-info-1"')
        ->toContain('Call Heart Clinic')
        ->toContain('tel:5015550100')
        ->toContain('Get directions to Heart Clinic')
        ->not->toContain('Staff Place')
        ->not->toContain('5015550999')
        ->not->toContain('Second Clinic')
        ->not->toContain('Parking');
});

it('leaves out Make an Appointment for a provider who is not eligible', function (): void {
    $html = renderProviderActionBar(false, [actionBarData()]);

    expect($html)->toContain('>Call</a>')->not->toContain('Make an Appointment');
});

it('gives an eligible provider with no usable location the appointment action alone, and an ineligible one no bar', function (): void {
    $onlyStaff = [actionBarData(['editors_only' => true])];

    expect(renderProviderActionBar(true, $onlyStaff))->toContain('Make an Appointment')->not->toContain('>Call</a>')
        ->and(renderProviderActionBar(true, []))->toContain('Make an Appointment')
        ->and(renderProviderActionBar(false, $onlyStaff))->toBe('')
        ->and(renderProviderActionBar(false, []))->toBe('');
});

it('offers no parking for a virtual or in-home location, and keeps it for a mobile unit', function (bool $mobile, bool $offered): void {
    $data = actionBarData(['resolved_parking_facility_name' => 'Garage B', 'hides_address' => true, 'is_mobile_unit' => $mobile]);

    expect(str_contains(renderActionBar($data, ['show_parking' => 'true']), 'href="#parking-info"'))->toBe($offered);
})->with([
    'virtual or in-home' => [false, false],
    'mobile unit' => [true, true],
]);
