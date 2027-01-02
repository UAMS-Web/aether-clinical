<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Fields\LabeledValue;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatCivilDateStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * A location that is not open and not accepting appointments hides its booking details on every
 * view, and shows them again on the opening date (UAMS-Web/aether-clinical#431).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationBookingDetailsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app('statamic.modifiers')->put('without_editors_only', WithoutEditorsOnly::class);
    app('statamic.modifiers')->put('format_civil_date', FormatCivilDateStandIn::class);
    config([
        'app.timezone' => 'UTC',
        'statamic.system.display_timezone' => 'America/Chicago',
        'statamic.system.localize_dates_in_modifiers' => true,
    ]);
    $this->travelTo(Carbon::parse('2026-07-11 15:00:00', 'UTC'));
});

/**
 * A location with both numbers and the setting-up text, not open until September.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function unopenedLocation(array $overrides = []): array
{
    return [
        'title' => 'Downtown Clinic',
        'url' => '/locations/downtown',
        'phone' => '+15015550100',
        'phone_appointment_query' => true,
        'phone_appointment_new' => '+15015550111',
        'shared_phone_number' => false,
        'shared_phone' => null,
        'appointments_required_query' => true,
        'appointments_schedule_query' => true,
        'setting_up_appointment_info' => 'Ring us to set up a visit.',
        'opening_query' => true,
        'opening_date' => Carbon::parse('2026-09-01', 'UTC'),
        'opening_appointments' => 'not_accepting',
        ...$overrides,
    ];
}

/**
 * Render every view that shows a location's numbers, each on its own.
 *
 * @param  array<string, mixed>  $location
 * @return array<string, string>
 */
function renderBookingViews(array $location): array
{
    $render = fn (string $template, array $data): string => (string) preg_replace('/\s+/', ' ', (string) Antlers::parse($template, $data, true));

    return [
        'profile' => $render('{{ partial:clinical_locations/profile_details }}', $location),
        'card' => $render('{{ partial:clinical_locations/card }}', $location),
        'action bar' => $render('{{ partial:clinical_locations/action_bar }}', $location),
        'table' => $render(
            '{{ partial:page_builder/components/fad_location_table }}',
            ['fad_table_items' => [$location], 'fad_table_columns' => [['value' => 'general_phone'], ['value' => 'appointment_phone']]]
        ),
        'primary location' => $render(
            '{{ partial:people/provider/primary_location }}',
            ['clinical_locations' => [$location]]
        ),
    ];
}

it('shows no appointment number or setting-up text, and calls the general number', function (): void {
    foreach (renderBookingViews(unopenedLocation()) as $view => $html) {
        expect(str_contains($html, 'tel:+15015550100'))->toBeTrue("{$view}: no general number")
            ->and(str_contains($html, '+15015550111'))->toBeFalse("{$view}: appointment number")
            ->and(str_contains($html, 'Ring us to set up a visit.'))->toBeFalse("{$view}: setting-up text");
    }
});

it('shows a shared number once, as Information', function (): void {
    $views = renderBookingViews(unopenedLocation(['shared_phone_number' => true, 'shared_phone' => '+18705550199']));

    // On the profile, once under Contact Information and once on the Call button
    expect(substr_count($views['profile'], 'href="tel:+18705550199"'))->toBe(2)
        ->and(substr_count($views['table'], 'href="tel:+18705550199"'))->toBe(1);

    expect($views['profile'])->toContain('>General Information<')
        ->not->toContain('>Appointments<')
        ->and($views['table'])->toContain('<td></td>');
});

it('renders as before on the opening date, when accepting, and with no opening announced', function (array $overrides): void {
    /** @var array<string, mixed> $overrides */
    $views = renderBookingViews(unopenedLocation($overrides));

    foreach ($views as $view => $html) {
        expect(str_contains($html, 'tel:+15015550111'))->toBeTrue($view);
    }

    expect($views['profile'])->toContain('Ring us to set up a visit.')
        ->toContain('>Appointments<');
})->with([
    'the opening date' => [['opening_date' => Carbon::parse('2026-07-11', 'UTC')]],
    'accepting' => [['opening_appointments' => 'accepting']],
    'no answer' => [['opening_appointments' => null]],
    'the question answered No' => [['opening_query' => false]],
    'no date' => [['opening_date' => null]],
]);

it('shows the setting-up text whatever the two appointment questions say, and no empty block without it', function (array $answers): void {
    /** @var array<string, mixed> $answers */
    $open = unopenedLocation(['opening_query' => false, ...$answers]);

    expect(renderBookingViews($open)['profile'])->toContain('<h2 class="module-title" data-jump-link="Appointment Information"><span class="title">Appointment Information</span></h2> <div class="module-body"> Ring us to set up a visit.')
        ->and(renderBookingViews([...$open, 'setting_up_appointment_info' => null])['profile'])->not->toContain('Ring us to set up a visit.')
        ->not->toContain('id="appointment-info"')
        ->and(renderBookingViews(unopenedLocation($answers))['profile'])->not->toContain('Ring us to set up a visit.');
})->with([
    'never answered' => [['appointments_required_query' => null, 'appointments_schedule_query' => null]],
    'both No' => [['appointments_required_query' => false, 'appointments_schedule_query' => false]],
    'both Yes' => [[]],
]);

it('keeps the details hidden until the date arrives in Central time', function (): void {
    $location = unopenedLocation(['opening_date' => Carbon::parse('2026-08-01', 'UTC')]);

    // 03:00 UTC on August 1 is still July 31 in Chicago
    $this->travelTo(Carbon::parse('2026-08-01 03:00:00', 'UTC'));
    $eve = renderBookingViews($location)['action bar'];

    $this->travelTo(Carbon::parse('2026-08-01 06:00:00', 'UTC'));
    $day = renderBookingViews($location)['action bar'];

    expect($eve)->toContain('tel:+15015550100')
        ->and($day)->toContain('tel:+15015550111');
});

it('reads today in the application timezone when the site sets no display timezone', function (): void {
    config(['statamic.system.display_timezone' => null]);

    // Already August 1 in UTC, the application timezone here
    $this->travelTo(Carbon::parse('2026-08-01 03:00:00', 'UTC'));

    $html = renderBookingViews(unopenedLocation(['opening_date' => Carbon::parse('2026-08-01', 'UTC')]))['action bar'];

    expect($html)->toContain('tel:+15015550111');
});

it('reads the answer inside the labeled value a stored entry augments to', function (): void {
    $html = renderBookingViews(unopenedLocation([
        'opening_appointments' => new LabeledValue('not_accepting', 'Not accepting appointments yet'),
    ]))['action bar'];

    expect($html)->toContain('tel:+15015550100')
        ->not->toContain('+15015550111');
});
