<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/*
|--------------------------------------------------------------------------
| A mobile unit shows no address, map pin or Get Directions (UAMS-Web/aether-clinical#231)
|--------------------------------------------------------------------------
|
| A location carrying the `mobile-unit` term has `is_mobile_unit` true, and every surface that
| prints the stored address reads it. The views are rendered through Antlers with the flag set
| and unset: the flag set must print none of the address, the flag unset must print all of it.
| Fragments the full partials cannot be rendered without (a loop's captured variables, the map
| partial) are cut out by their landmark text.
|
| @command vendor/bin/pest tests/Integration/Views/MobileUnitHidesAddressTest.php
*/

/**
 * The address parts a location resolves to, plus the mobile-unit flag.
 *
 * @return array<string, mixed>
 */
function mobileUnitAddressData(bool $mobileUnit): array
{
    return [
        'is_mobile_unit' => $mobileUnit,
        'title' => 'Mobile Clinic',
        'resolved_street_address' => '4301 Example St.',
        'resolved_city' => 'Little Rock',
        'resolved_state' => 'AR',
        'resolved_postal_code' => '72205',
        'resolved_map' => ['lat' => 34.7, 'lng' => -92.3],
    ];
}

/**
 * A view's source, read from the add-on's served resources.
 */
function mobileUnitViewSource(string $view): string
{
    return (string) file_get_contents(servedResourcePath("views/{$view}.antlers.html"));
}

/**
 * The part of a view between two landmark strings, the start included.
 */
function mobileUnitViewFragment(string $view, string $from, string $to): string
{
    $source = mobileUnitViewSource($view);
    $start = strpos($source, $from);
    $end = strpos($source, $to, (int) $start);

    expect($start)->not->toBeFalse()->and($end)->not->toBeFalse();

    return substr($source, (int) $start, (int) $end - (int) $start);
}

/**
 * @param  array<string, mixed>  $data
 */
function renderMobileUnitSource(string $source, array $data): string
{
    return trim((string) Antlers::parse($source, $data));
}

it('offers Get Directions to a location, and not to a mobile unit', function (): void {
    $source = mobileUnitViewSource('clinical_locations/_directions_link');

    expect(renderMobileUnitSource($source, mobileUnitAddressData(false)))
        ->toContain('google.com/maps/dir')
        ->toContain('4301')
        ->and(renderMobileUnitSource($source, mobileUnitAddressData(true)))->toBe('');
});

it('prints the address section for a location, and not for a mobile unit', function (): void {
    $fragment = mobileUnitViewFragment('clinical_locations/_profile_details', '{{ if ! is_mobile_unit && (resolved_street_address', '{{# Serves');

    expect(renderMobileUnitSource($fragment, mobileUnitAddressData(false)))
        ->toContain('>Address</h2>')
        ->toContain('4301 Example St.')
        ->and(renderMobileUnitSource($fragment, mobileUnitAddressData(true)))->toBe('');
});

it('draws the map pin for a location, and not for a mobile unit', function (): void {
    $source = mobileUnitViewSource('clinical_locations/_profile_details');

    // The map section is gated on the flag beside the pin
    expect($source)->toContain('{{ if resolved_map && ! is_mobile_unit }}');
});

it('prints the card address for a location, and not for a mobile unit', function (): void {
    $fragment = mobileUnitViewFragment('clinical_locations/_card', '{{ if (resolved_city || resolved_street_address) && ! is_mobile_unit }}', '{{ if $card_phone }}');

    expect(renderMobileUnitSource($fragment, mobileUnitAddressData(false) + ['$address_region' => 'AR']))
        ->toContain('card-address')
        ->toContain('4301 Example St.')
        ->and(renderMobileUnitSource($fragment, mobileUnitAddressData(true)))->toBe('');
});

it('keeps the profile directions block from counting a mobile unit address', function (): void {
    $source = mobileUnitViewSource('clinical_locations/_action_bar');

    expect($source)->toContain('&& ! is_mobile_unit }}');
});

it('prints the provider primary-location address for a location, and only the name for a mobile unit', function (): void {
    $fragment = mobileUnitViewFragment('people/provider/_primary_location', '<p class="primary-location-address"', '{{ if $primary_phone }}');

    $location = renderMobileUnitSource($fragment, mobileUnitAddressData(false));
    $mobile = renderMobileUnitSource($fragment, mobileUnitAddressData(true));

    expect($location)
        ->toContain('schema.org/PostalAddress')
        ->toContain('4301 Example St.')
        ->and($mobile)
        ->toContain('primary-location-address')
        ->not->toContain('PostalAddress')
        ->not->toContain('4301')
        ->not->toContain('Little Rock');
});

it('prints the provider card city for a location, and not for a mobile unit', function (): void {
    $source = mobileUnitViewSource('page_builder/components/_fad_provider_card');

    expect($source)->toContain('{{ if resolved_city && ! is_mobile_unit }}');
});
