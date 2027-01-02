<?php

declare(strict_types=1);

// cspell:ignore itemtitle

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;

/**
 * Every location card prints what WordPress's card prints, wherever it is listed
 * (UAMS-Web/aether-clinical#558, UAMS-Web/aether-clinical#593).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationBlockCardTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
});

/**
 * Render the card of a location that stores everything a card can print.
 *
 * @param  string  $arguments  Partial arguments, as written in a template.
 * @param  array<string, mixed>  $location  Values over the defaults.
 * @return string The card, with the space between tags removed.
 */
function blockCardHtml(string $arguments, array $location = []): string
{
    $html = (string) Antlers::parse('{{ partial:clinical_locations/card '.$arguments.' }}', $location + [
        'title' => 'East Clinic',
        'url' => '/location/east',
        'resolved_street_address' => '4301 W Markham St',
        'resolved_city' => 'Little Rock',
        'resolved_facility_name' => 'Tower',
        'resolved_facility_level' => 'First Floor',
        'resolved_suite' => 'Suite E',
        'phone' => '+15015550100',
        'appointments_schedule_query' => true,
        'phone_appointment_query' => true,
        'phone_appointment_new' => '+15015550101',
        'phone_appointment_return_query' => true,
        'phone_appointment_return' => '+15015550102',
    ], true);

    return (string) preg_replace('/>\s+</', '><', $html);
}

it('prints what the WordPress card prints, in the block and elsewhere', function (string $arguments, string $tag, string $class): void {
    expect(blockCardHtml($arguments))
        ->toContain('<'.$tag.' class="card-title h5"><a href="/location/east" itemprop="https://schema.org/name" data-categorytitle="Name" data-itemtitle="East Clinic">')
        ->toContain('<div class="'.$class.'">')
        ->toContain('<span class="card-address-facility">Tower</span>')
        ->toContain('<span class="card-address-unit">First Floor, Suite E</span>')
        ->toContain('<dt>Appointment Phone Numbers</dt>')
        ->toContain('>New Patients</small>')
        ->toContain('data-typetitle="Appointment Phone Number for Returning Patients"')
        ->toContain('data-categorytitle="View Location" data-itemtitle="East Clinic">View Location</a>')
        ->toContain('aria-label="View location page for East Clinic"')
        ->toContain('data-categorytitle="Get Directions" data-itemtitle="East Clinic"');
})->with([
    'in the locations block' => ['card_align="center" card_heading_level="h3"', 'h3', 'card h-100'],
    'in a list' => ['card_align="left"', 'h2', 'card h-100 card-align-left'],
]);

it('names one number for new and returning patients where no other is stored', function (): void {
    expect(blockCardHtml('', ['phone_appointment_return_query' => false]))
        ->toContain('<dt>Appointment Phone Number</dt>')
        ->toContain('>New and Returning Patients</small>')
        ->not->toContain('+15015550102');
});

it("lists an Arkansas Children's location's primary and specialty care numbers", function (): void {
    $numbers = ['ac_appointments_query' => true, 'ac_appointments_primary' => '+15015550103', 'ac_appointments_specialty' => '+15015550104'];

    expect(blockCardHtml('', $numbers))
        ->toContain('>Primary Care</small>')
        ->toContain('>Specialty Care</small>')
        ->toContain('+15015550104')
        ->not->toContain('+15015550101');
});

it('labels the number by whether patients can schedule at the location', function (array $location, string $label, string $number, ?string $patients): void {
    /** @var array<string, mixed> $location */
    $html = blockCardHtml('', $location);

    expect($html)->toContain('<dt>'.$label.'</dt>')
        ->toContain('href="tel:'.$number.'"')
        ->and(substr_count($html, 'href="tel:'))->toBe(1)
        ->and(str_contains($html, '>New and Returning Patients</small>'))->toBe($patients !== null);
})->with([
    'the general number takes appointments' => [
        ['phone_appointment_query' => false, 'phone_appointment_new' => null],
        'Appointment Phone Number', '+15015550100', 'New and Returning Patients',
    ],
    'a stored separate number is switched off' => [
        ['phone_appointment_query' => false],
        'Appointment Phone Number', '+15015550100', 'New and Returning Patients',
    ],
    'no scheduling at the location' => [
        ['appointments_schedule_query' => false],
        'General Information', '+15015550100', null,
    ],
    "no scheduling, whatever Arkansas Children's numbers are stored" => [
        ['appointments_schedule_query' => false, 'ac_appointments_query' => true, 'ac_appointments_primary' => '+15015550103'],
        'General Information', '+15015550100', null,
    ],
]);

it('prints no building or unit line for a location without them', function (): void {
    expect(blockCardHtml('', ['resolved_facility_name' => null, 'resolved_facility_level' => null, 'resolved_suite' => null]))
        ->not->toContain('card-address-facility')
        ->not->toContain('card-address-unit');
});
