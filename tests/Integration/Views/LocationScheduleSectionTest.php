<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * A location whose hours are shown on a calendar renders a Schedule section after About and no Hours
 * section (UAMS-Web/aether-clinical#292).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationScheduleSectionTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render the overview (About and Schedule) and the details (Hours) partials over one location.
 *
 * @param  array<string, mixed>  $location  The location's fields.
 * @return array{overview: string, details: string} The two rendered partials.
 */
function renderLocationHours(array $location): array
{
    $scope = ['title' => 'Downtown Clinic', 'name_in_phrase' => 'Downtown Clinic', 'about' => '<p>About the clinic.</p>', ...$location];

    return [
        'overview' => (string) Antlers::parse('{{ partial:clinical_locations/profile_overview }}', $scope, true),
        'details' => (string) Antlers::parse('{{ partial:clinical_locations/profile_details }}', $scope, true),
    ];
}

it('renders the Schedule section after About, with the widget for the ID, and no Hours section', function (): void {
    $html = renderLocationHours([
        'hours_variable_query' => true,
        'hours_calendar_query' => true,
        'hours_calendar_id' => '1234',
        'variable_hours_description' => '<p>Hours change weekly.</p>',
    ]);

    expect($html['overview'])->toContain('Downtown Clinic Schedule')
        ->and($html['overview'])->toContain('data-options="id=1234&amp;format=html"')
        ->and($html['overview'])->toContain('calendar.uams.edu/livewhale/theme/core/scripts/lwcw.js')
        ->and($html['overview'])->toMatch('/About Downtown Clinic.*Downtown Clinic Schedule/s')
        ->and($html['details'])->not->toContain('Hours</h2>')
        ->and($html['details'])->not->toContain('Hours change weekly.');
});

it('renders neither section for a calendar location with no ID', function (mixed $id): void {
    $html = renderLocationHours([
        'hours_variable_query' => true,
        'hours_calendar_query' => true,
        'hours_calendar_id' => $id,
        'variable_hours_description' => '<p>Hours change weekly.</p>',
    ]);

    expect($html['overview'])->not->toContain('Schedule')
        ->and($html['details'])->not->toContain('Hours</h2>')
        ->and($html['details'])->not->toContain('Hours change weekly.');
})->with([
    'unset' => [null],
    'empty' => [''],
]);

it('renders the written description and no Schedule when the calendar answer is No', function (mixed $answer): void {
    $html = renderLocationHours([
        'hours_variable_query' => true,
        'hours_calendar_query' => $answer,
        'hours_calendar_id' => '1234',
        'variable_hours_description' => '<p>Hours change weekly.</p>',
    ]);

    expect($html['overview'])->not->toContain('Schedule')
        ->and($html['overview'])->not->toContain('lwcw')
        ->and($html['details'])->toContain('Hours change weekly.')
        ->and($html['details'])->toContain('<h2>Hours Vary</h2>');
})->with([
    'No' => [false],
    'never answered' => [null],
]);

it('renders no Schedule for a location whose hours do not vary', function (): void {
    $html = renderLocationHours([
        'hours_variable_query' => false,
        'hours_calendar_query' => true,
        'hours_calendar_id' => '1234',
    ]);

    expect($html['overview'])->not->toContain('Schedule')
        ->and($html['overview'])->not->toContain('lwcw');
});
