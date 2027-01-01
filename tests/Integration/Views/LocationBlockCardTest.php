<?php

declare(strict_types=1);

// cspell:ignore itemtitle

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;

/**
 * The card the Find-a-Doc locations block prints, as against the card elsewhere
 * (UAMS-Web/aether-clinical#558).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationBlockCardTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
});

/**
 * Render the card of a location that stores everything the block adds.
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
        'phone_appointment_new' => '+15015550101',
        'phone_appointment_return_query' => true,
        'phone_appointment_return' => '+15015550102',
    ], true);

    return (string) preg_replace('/>\s+</', '><', $html);
}

it('prints in the block what the WordPress block prints', function (): void {
    expect(blockCardHtml('block_card="true" card_align="center" card_heading_level="h3"'))
        ->toContain('<h3 class="card-title h5"><a href="/location/east" itemprop="https://schema.org/name" data-categorytitle="Name" data-itemtitle="East Clinic">')
        ->toContain('<div class="card h-100">')
        ->toContain('<span class="card-address-facility">Tower</span>')
        ->toContain('<span class="card-address-unit">First Floor, Suite E</span>')
        ->toContain('<dt>Appointment Phone Numbers</dt>')
        ->toContain('>New Patients</small>')
        ->toContain('data-typetitle="Appointment Phone Number for Returning Patients"')
        ->toContain('data-categorytitle="View Location" data-itemtitle="East Clinic">View Location</a>')
        ->toContain('data-categorytitle="Get Directions" data-itemtitle="East Clinic"');
});

it('names one number for new and returning patients where no other is stored', function (): void {
    expect(blockCardHtml('block_card="true"', ['phone_appointment_return_query' => false]))
        ->toContain('<dt>Appointment Phone Number</dt>')
        ->toContain('>New and Returning Patients</small>')
        ->not->toContain('+15015550102');
});

it("lists an Arkansas Children's location's primary and specialty care numbers", function (): void {
    $numbers = ['ac_appointments_query' => true, 'ac_appointments_primary' => '+15015550103', 'ac_appointments_specialty' => '+15015550104'];

    expect(blockCardHtml('block_card="true"', $numbers))
        ->toContain('>Primary Care</small>')
        ->toContain('>Specialty Care</small>')
        ->toContain('+15015550104')
        ->not->toContain('+15015550101')
        ->and(blockCardHtml('card_align="left"', $numbers))
        ->not->toContain('+15015550103');
});

it('leaves the card elsewhere as it was', function (): void {
    expect(blockCardHtml('card_align="left"'))
        ->toContain('<h2 class="card-title h5">')
        ->toContain('View location</a>')
        ->not->toContain('data-categorytitle')
        ->not->toContain('Tower')
        ->not->toContain('Suite E')
        ->not->toContain('+15015550102');
});

it('passes the block arguments from both of the block lists', function (): void {
    $block = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_fad_locations.antlers.html');

    expect(substr_count($block, 'block_card="true" card_align="center" card_heading_level="h3"'))->toBe(2);
});
