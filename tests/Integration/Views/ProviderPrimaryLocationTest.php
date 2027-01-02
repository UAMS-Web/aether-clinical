<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * A provider profile's primary location block prints the building and the labeled numbers the
 * location card prints (UAMS-Web/aether-clinical#627).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderPrimaryLocationTest.php
 */
beforeEach(function (): void {
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
});

/**
 * The block for one location, as one line.
 *
 * @param  array<string, mixed>  $location
 */
function primaryLocationBlock(array $location): string
{
    $html = (string) Antlers::parse('{{ partial:people/provider/primary_location }}', [
        'clinical_locations' => [['title' => 'Urology Clinic', 'url' => '/location/urology', 'resolved_street_address' => '449 Jack Stephens Drive', ...$location]],
    ], true);

    return (string) preg_replace(['/\s+/', '/> </'], [' ', '><'], $html);
}

const BOOKING = ['appointments_schedule_query' => true, 'phone_appointment_query' => true, 'phone_appointment_new' => '5012961200'];

it('prints the building, the floor and both labeled numbers', function (): void {
    $html = primaryLocationBlock([...BOOKING, 'resolved_facility_name' => 'Cancer Institute', 'resolved_facility_level' => 'Sixth Floor', 'resolved_suite' => 'Suite 2', 'phone_appointment_return_query' => true, 'phone_appointment_return' => '5016865655']);

    expect($html)
        ->toContain('<span class="primary-location-facility">Cancer Institute</span>')
        ->toContain('<span class="primary-location-unit">Sixth Floor, Suite 2</span>')
        ->toContain('<dt>Appointment Phone Numbers</dt>')
        ->toMatch('~5012961200.{0,300}<span class="subtitle">New Patients</span>~')
        ->toMatch('~data-typetitle="Appointment Phone Number for Returning Patients">[^<]*</a><br><span class="subtitle">Returning Patients</span>~');
});

it('prints no empty line or second label for one number and no building', function (): void {
    expect(primaryLocationBlock(BOOKING))
        ->toContain('<dt>Appointment Phone Number</dt>')
        ->toContain('New and Returning Patients')
        ->not->toContain('primary-location-facility')
        ->not->toContain('primary-location-unit')
        ->not->toContain('>Returning Patients<');
});

it('labels the general number where patients cannot schedule', function (): void {
    expect(primaryLocationBlock(['phone' => '5016861000']))
        ->toContain('<dt>General Information</dt>')
        ->toContain('data-typetitle="Clinic Phone Number"')
        ->not->toContain('subtitle');
});

it("lists the Arkansas Children's care numbers in place of the others", function (): void {
    expect(primaryLocationBlock([...BOOKING, 'ac_appointments_query' => true, 'ac_appointments_primary' => '5013640000', 'ac_appointments_specialty' => '5013641111']))
        ->toContain('>Primary Care<')
        ->toContain('>Specialty Care<')
        ->not->toContain('5012961200');
});
