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
        'appointments_schedule_query' => true,
        'phone_appointment_query' => true,
        'phone_appointment_new' => null,
        'phone_appointment_return_query' => true,
        'phone_appointment_return' => null,
        'phone_additional' => [],
        'shared_phone_number' => false,
        'shared_phone' => null,
        'fax' => null,
        ...$location,
    ], true);
    $found = preg_match('/<h2>Contact Information<\/h2>.*?<\/dl>/s', $html, $section);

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
        ->toContain('<dt>Appointments</dt>'
            .'<dd><a href="tel:+15015550111" class="icon-phone" data-categorytitle="Telephone Number" data-typetitle="Appointment Phone Number for New and Returning Patients">501-555-0111</a><br><span class="subtitle">New Patients</span></dd>'
            .'<dd><a href="tel:+15015550122" class="icon-phone" data-categorytitle="Telephone Number" data-typetitle="Appointment Phone Number for Returning Patients">501-555-0122</a><br><span class="subtitle">Returning Patients</span></dd>');
});

it('shows one appointment number, without a note, when there is no other', function (array $location): void {
    /** @var array<string, mixed> $location */
    expect(contactSection($location))
        ->toContain('<dt>Appointments</dt><dd><a href="tel:+15015550111" class="icon-phone" data-categorytitle="Telephone Number" data-typetitle="Appointment Phone Number for New and Returning Patients">501-555-0111</a></dd></dl>')
        ->not->toContain('class="subtitle"');
})->with([
    'no returning-patient number' => [['phone_appointment_new' => '+15015550111']],
    'the same number' => [['phone_appointment_new' => '+15015550111', 'phone_appointment_return' => '+15015550111']],
    'the same number, stored in another format' => [['phone_appointment_new' => '+15015550111', 'phone_appointment_return' => '501-555-0111']],
    'a shared number' => [['shared_phone_number' => true, 'shared_phone' => '+15015550111', 'phone_appointment_new' => '+15015550133', 'phone_appointment_return' => '+15015550122']],
]);

it('shows a returning-patient number that stands alone, once and named', function (): void {
    expect(contactSection(['phone_appointment_return' => '+15015550122']))
        ->toContain('<dt>Appointments</dt><dd><a href="tel:+15015550122" class="icon-phone" data-categorytitle="Telephone Number" data-typetitle="Appointment Phone Number for Returning Patients">501-555-0122</a><br><span class="subtitle">Returning Patients</span></dd></dl>')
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

    expect($html)->toEndWith('<dt>Fax Number</dt><dd>501-555-0100</dd>'
        .'<dt>Referral &lt;Fax&gt;</dt><dd><a href="tel:+15015550144" data-typetitle="Additional Phone Number: Referral ">501-555-0144</a></dd>'
        .'<dt>Nurse Line</dt><dd><a href="tel:+15015550166" data-typetitle="Additional Phone Number: Nurse Line">501-555-0166</a><br><span class="subtitle">After 5 p.m.</span></dd>'
        .'</dl>');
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

it('says the information number takes appointments when there is no number of their own', function (array $location, bool $says): void {
    /** @var array<string, mixed> $location */
    $html = contactSection(['phone' => '+15015550100', 'phone_appointment_new' => '+15015550111', ...$location]);

    expect(str_contains($html, '<dt>General Information and Appointments</dt>'))->toBe($says)
        ->and(str_contains($html, '501-555-0111'))->toBe(! $says && ($location['appointments_schedule_query'] ?? true));
})->with([
    'no separate number' => [['phone_appointment_query' => false], true],
    'a separate number' => [[], false],
    'no scheduling' => [['appointments_schedule_query' => false, 'phone_appointment_query' => false], false],
    "Arkansas Children's" => [['phone_appointment_query' => false, 'brand_organization_query' => true, 'brand_organization' => 'b4446161-809f-48fd-8a58-a9c488e8ce67'], false],
]);

it('shows no returning-patient number that the location no longer says it has', function (): void {
    $html = contactSection(['phone_appointment_new' => '+15015550111', 'phone_appointment_return' => '+15015550122', 'phone_appointment_return_query' => false]);

    expect($html)->toContain('501-555-0111')->not->toContain('501-555-0122')->not->toContain('Patients</span>');
});

it("lists the care numbers of an Arkansas Children's location, and no fax or additional numbers", function (): void {
    $location = [
        'phone' => '+15015550100',
        'brand_organization_query' => true,
        'brand_organization' => 'b4446161-809f-48fd-8a58-a9c488e8ce67',
        'phone_appointment_new' => '+15015550111',
        'ac_appointments_query' => true,
        'ac_appointments_primary' => '+15015550133',
        'ac_appointments_specialty' => '+15015550144',
        'fax' => '+15015550155',
        'phone_additional' => additionalNumbers([['type' => 'new_set', 'text' => 'Nurse Line', 'phone' => '+15015550166']]),
    ];
    $html = contactSection($location);

    expect($html)->toContain('<dt>Appointments</dt>')->toContain('501-555-0133')->toContain('Primary Care</span>')
        ->toContain('501-555-0144')->toContain('Specialty Care</span>')
        ->not->toContain('501-555-0111')->not->toContain('501-555-0155')->not->toContain('Nurse Line')
        // Elsewhere the same answers print as any location's do
        ->and(contactSection([...$location, 'brand_organization_query' => false]))->toContain('501-555-0111')
        ->toContain('501-555-0155')->toContain('Nurse Line')->not->toContain('Primary Care');
});
