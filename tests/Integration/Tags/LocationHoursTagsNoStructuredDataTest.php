<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Statamic\Facades\Antlers;

/**
 * Guard for UAMS-Web/aether-clinical#328 (part of #293): the two location hours tags render the hours a visitor
 * reads and never emit structured data. The opening-hours properties of a location come from the host, which
 * leaves them out of a calendar-driven location's schema; that omission stays a single change there only while
 * neither tag here emits the same properties.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/LocationHoursTagsNoStructuredDataTest.php
 */
beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-07-11 09:00:00'));
});

/**
 * What a location's two hours tags render, for the given rules and special hours.
 *
 * @param  array<int, mixed>  $regular
 * @param  array<int, mixed>  $special
 */
function renderBothLocationHoursTags(array $regular, array $special): string
{
    $template = '{{ location_regular_hours :regular_hours="regular_hours" }}'
        .'{{ location_modified_hours_notice :special_hours="special_hours" }}';

    return (string) Antlers::parse($template, ['regular_hours' => $regular, 'special_hours' => $special]);
}

/**
 * A location with hours rules: weekday hours and an upcoming holiday closure.
 *
 * @return array{0: array<int, mixed>, 1: array<int, mixed>}
 */
function locationWithHoursRules(): array
{
    return [
        [[
            'type' => 'custom',
            'days' => ['monday', 'tuesday', 'wednesday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => '17:00']],
        ]],
        [[
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [['date' => '2026-11-26', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed']],
        ]],
    ];
}

/**
 * A calendar-driven location: no regular hours rules, but the organization-wide closures still reach it as special hours.
 *
 * @return array{0: array<int, mixed>, 1: array<int, mixed>}
 */
function calendarDrivenLocation(): array
{
    return [
        [],
        [[
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [['date' => '2026-11-26', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed']],
        ]],
    ];
}

dataset('structured data markers', [
    'regular hours property' => 'openingHoursSpecification',
    'special hours property' => 'specialOpeningHoursSpecification',
    'JSON-LD script' => 'application/ld+json',
    'schema.org context' => 'schema.org',
]);

it('renders the hours a visitor reads for a location with hours rules', function (): void {
    [$regular, $special] = locationWithHoursRules();

    $html = renderBothLocationHoursTags($regular, $special);

    expect($html)
        ->toContain('<dl class="hours">')
        ->toContain('Thanksgiving');
});

it('renders the closure notice for a calendar-driven location', function (): void {
    [$regular, $special] = calendarDrivenLocation();

    expect(renderBothLocationHoursTags($regular, $special))->toContain('Thanksgiving');
});

it('emits no structured data for a location with hours rules: :dataset', function (string $marker): void {
    [$regular, $special] = locationWithHoursRules();

    expect(renderBothLocationHoursTags($regular, $special))->not->toContain($marker);
})->with('structured data markers');

it('emits no structured data for a calendar-driven location: :dataset', function (string $marker): void {
    [$regular, $special] = calendarDrivenLocation();

    expect(renderBothLocationHoursTags($regular, $special))->not->toContain($marker);
})->with('structured data markers');
