<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\GlobalSet as GlobalSetInstance;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\AppointmentContextResolver;

/**
 * How a patient reaches a provider (UAMS-Web/aether-clinical#352).
 *
 * @command  vendor/bin/pest tests/Integration/AppointmentModeTest.php
 */
beforeEach(function (): void {
    // A provider with no listed location is bookable only with a line to call
    $set = mustBe(GlobalSetInstance::class, GlobalSet::make('uams_fad_settings'), 'the settings global');
    $set->save();

    $variables = mustBe(Variables::class, $set->makeLocalization('default'), 'the settings variables');
    $variables->data(['appointment_phone_default' => '501-686-8000', 'appointment_phone_name_default' => 'the Starfleet line']);
    $variables->save();
});

/**
 * The appointment context of a provider holding the values named, who would otherwise be bookable.
 *
 * @param  mixed  $data  The stored values.
 */
function modeContext(mixed $data): mixed
{
    $provider = new Entry;
    $provider->collection('people');
    $provider->id('mccoy');
    $provider->slug('mccoy');
    $provider->data(array_merge(['title' => 'McCoy', 'appointments_query' => true, 'appointments_individual_query' => true], (array) $data));

    return app(AppointmentContextResolver::class)->resolve($provider);
}

it('answers the referral question from the mode, and from the field with no mode', function (array $data, bool $referral, bool $eligible): void {
    expect(modeContext($data))->toMatchArray(['referral_required' => $referral, 'eligible' => $eligible, 'no_booking' => ! $eligible, 'note' => '']);
})->with([
    'no mode, referral' => [['referral_required' => true], true, true],
    'no mode, none' => [['referral_required' => false], false, true],
    'empty mode' => [['appointment_mode' => '', 'referral_required' => true], true, true],
    'unknown mode' => [['appointment_mode' => 'follow_up', 'referral_required' => true], true, true],
    'direct over the field' => [['appointment_mode' => 'direct_booking', 'referral_required' => true], false, true],
    'referral over the field' => [['appointment_mode' => 'referral_required', 'referral_required' => false], true, true],
    'arranged elsewhere, no note' => [['appointment_mode' => 'workflow_referred', 'referral_required' => true], false, false],
    'not bookable, blank note' => [['appointment_mode' => 'not_bookable', 'appointment_note' => '  '], false, false],
]);

it('carries the note for a mode with no booking link, whatever the appointment questions say', function (string $mode): void {
    expect(modeContext(['appointment_mode' => $mode, 'appointment_note' => ' Ask anesthesia. ', 'appointments_query' => false]))
        ->toMatchArray(['eligible' => false, 'no_booking' => true, 'note' => 'Ask anesthesia.']);
})->with(['workflow_referred', 'not_bookable']);

it('carries no note for a bookable provider or a resident', function (array $data): void {
    expect(modeContext($data))->toMatchArray(['note' => '']);
})->with([
    'bookable' => [['appointment_mode' => 'direct_booking', 'appointment_note' => 'Left over']],
    'resident' => [['appointment_mode' => 'not_bookable', 'appointment_note' => 'Note', 'trainee_type' => 'resident']],
]);

it('shows the note as text, with no booking link, and nothing without one', function (): void {
    $render = static fn (string $note): string => trim((string) Antlers::parse(
        '{{ partial:people/provider/appointment_cta instance="1" }}',
        ['appointment_context' => ['eligible' => false, 'note' => $note], 'display_name_short_with_prefix' => ['text' => 'Dr. McCoy']],
        true
    ));

    expect($render('<b>Ask</b> anesthesia'))->toContain('Appointments With Dr. McCoy', '&lt;b&gt;Ask&lt;/b&gt; anesthesia', 'id="appointment-info-1"')
        ->not->toContain('<a ')
        ->not->toContain('Make an Appointment')
        ->and($render(''))->toBe('');
});

it('gives the referral disclaimer the answer the mode gives', function (string $mode, mixed $field): void {
    expect(modeContext(['appointment_mode' => $mode, 'referral_required' => true]))->toMatchArray(['referral_field' => $field]);
})->with([
    'no mode' => ['', null],
    'direct booking' => ['direct_booking', ['value' => false]],
    'referral' => ['referral_required', ['value' => true]],
    'arranged elsewhere' => ['workflow_referred', ['value' => true]],
    'not bookable' => ['not_bookable', ['value' => true]],
]);
