<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatCivilDateStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The numbers a location profile lists: new and returning patients' appointment numbers, and the
 * additional numbers under their own labels (UAMS-Web/aether-clinical#484).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationPhoneNumbersTest.php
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
});

/**
 * Render the contact section of a location holding these values, as one line. Empty when it has none.
 *
 * @param  array<string, mixed>  $location
 */
function contactSection(array $location): string
{
    $html = (string) Antlers::parse('{{ partial:clinical_locations/profile_details }}', [
        'title' => 'Downtown Clinic',
        'phone' => null,
        'phone_appointment_new' => null,
        'phone_appointment_return' => null,
        'phone_additional' => [],
        'shared_phone_number' => false,
        'shared_phone' => null,
        'fax' => null,
        ...$location,
    ], true);
    $found = preg_match('/<section class="location-contact">.*?<\/section>/s', $html, $section);

    return $found === 1 ? (string) preg_replace(['/\s+/', '/> </'], [' ', '><'], $section[0]) : '';
}

/**
 * The stored rows of the additional numbers, augmented the way an entry's replicator field does.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function additionalNumbers(array $rows): mixed
{
    $field = new Field('phone_additional', ['type' => 'replicator', 'sets' => ['group' => ['sets' => ['new_set' => ['fields' => [
        ['handle' => 'text', 'field' => ['type' => 'text']],
        ['handle' => 'phone', 'field' => ['type' => 'text']],
        ['handle' => 'description', 'field' => ['type' => 'text']],
    ]]]]]]);

    $filled = mustBe(Field::class, $field->setValue($rows), 'the filled field');
    $value = mustBe(Value::class, mustBe(Field::class, $filled->augment(), 'the augmented field')->value(), 'its value');

    return $value->value();
}

it('names the patients of each appointment number when the two differ', function (): void {
    expect(contactSection(['phone_appointment_new' => '+15015550111', 'phone_appointment_return' => '+15015550122']))
        ->toContain('<dt class="location-contact-label">Appointments</dt>'
            .'<dd><a href="tel:+15015550111">501-555-0111</a><br><span class="location-contact-note">New Patients</span></dd>'
            .'<dd><a href="tel:+15015550122">501-555-0122</a><br><span class="location-contact-note">Returning Patients</span></dd>');
});

it('shows one appointment number, without a note, when there is no other', function (array $location): void {
    /** @var array<string, mixed> $location */
    expect(contactSection($location))
        ->toContain('<dt class="location-contact-label">Appointments</dt><dd><a href="tel:+15015550111">501-555-0111</a></dd></dl>')
        ->not->toContain('location-contact-note');
})->with([
    'no returning-patient number' => [['phone_appointment_new' => '+15015550111']],
    'the same number' => [['phone_appointment_new' => '+15015550111', 'phone_appointment_return' => '+15015550111']],
    'the same number, stored in another format' => [['phone_appointment_new' => '+15015550111', 'phone_appointment_return' => '501-555-0111']],
    'a shared number' => [['shared_phone_number' => true, 'shared_phone' => '+15015550111', 'phone_appointment_new' => '+15015550133', 'phone_appointment_return' => '+15015550122']],
]);

it('shows a returning-patient number that stands alone, once and named', function (): void {
    expect(contactSection(['phone_appointment_return' => '+15015550122']))
        ->toContain('<dt class="location-contact-label">Appointments</dt><dd><a href="tel:+15015550122">501-555-0122</a><br><span class="location-contact-note">Returning Patients</span></dd></dl>')
        ->not->toContain('New Patients');
});

it('hides both appointment numbers while the location is not open and not accepting appointments', function (): void {
    $html = contactSection([
        'phone_appointment_new' => '+15015550111',
        'phone_appointment_return' => '+15015550122',
        'phone_additional' => additionalNumbers([['type' => 'new_set', 'text' => 'Nurse Line', 'phone' => '+15015550144']]),
        'opening_query' => true,
        'opening_date' => now()->addMonth(),
        'opening_appointments' => 'not_accepting',
    ]);

    expect($html)->toContain('501-555-0144')
        ->not->toContain('Appointments')
        ->not->toContain('501-555-0111')
        ->not->toContain('501-555-0122');
});

it('lists each enabled additional number under its own label, after the fax', function (): void {
    $html = contactSection([
        'description' => 'The description of the location',
        'fax' => '+15015550100',
        'phone_additional' => additionalNumbers([
            ['type' => 'new_set', 'text' => 'Referral <Fax>', 'phone' => '+15015550144'],
            ['type' => 'new_set', 'text' => 'Closed Line', 'phone' => '+15015550155', 'enabled' => false],
            ['type' => 'new_set', 'text' => 'Nurse Line', 'phone' => '+15015550166', 'description' => 'After 5 p.m.'],
        ]),
    ]);

    expect($html)->toEndWith('<dt class="location-contact-label">Records Fax</dt><dd>501-555-0100</dd>'
        .'<dt class="location-contact-label">Referral &lt;Fax&gt;</dt><dd><a href="tel:+15015550144">501-555-0144</a></dd>'
        .'<dt class="location-contact-label">Nurse Line</dt><dd><a href="tel:+15015550166">501-555-0166</a><br><span class="location-contact-note">After 5 p.m.</span></dd>'
        .'</dl></section>');
});

it('shows an additional number alone, and never the general number in place of a missing one', function (): void {
    $html = contactSection([
        'phone' => '+15015550100',
        'phone_additional' => additionalNumbers([['type' => 'new_set', 'text' => 'No Number']]),
    ]);

    expect(contactSection(['phone_additional' => additionalNumbers([['type' => 'new_set', 'text' => 'Nurse Line', 'phone' => '+15015550166']])]))->toContain('Nurse Line')
        ->and($html)->not->toContain('No Number')
        ->and(contactSection([]))->toBe('');
});
