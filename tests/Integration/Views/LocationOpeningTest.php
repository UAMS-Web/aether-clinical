<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Fields\LabeledValue;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatCivilDateStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * A location with a future opening date says so above its profile and shows its opening
 * information, and one without a future date renders as before (UAMS-Web/uams-statamic#73).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationOpeningTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('format_civil_date', FormatCivilDateStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    config([
        'app.timezone' => 'UTC',
        'statamic.system.display_timezone' => 'America/Chicago',
        'statamic.system.localize_dates_in_modifiers' => true,
    ]);
    $this->travelTo(Carbon::parse('2026-07-11 15:00:00', 'UTC'));
});

/**
 * Render the status banner and the profile details of a location, with whitespace collapsed.
 *
 * @param  array<string, mixed>  $location
 */
function renderLocationOpening(array $location): string
{
    $html = (string) Antlers::parse(
        '{{ partial:clinical_locations/status_banner }}{{ partial:clinical_locations/profile_details }}',
        ['title' => 'Downtown Clinic', ...$location],
        true
    );

    return (string) preg_replace('/\s+/', ' ', $html);
}

it('announces a future opening with its date and its information', function (): void {
    $html = renderLocationOpening([
        'opening_query' => true,
        'opening_date' => Carbon::parse('2026-09-01', 'UTC'),
        'opening_info' => '<p>Two floors of exam rooms.</p>',
    ]);

    expect($html)->toContain('This location is not open yet. It is scheduled to open on September 1, 2026.')
        ->toContain('href="#opening-info"')
        ->toContain('id="opening-info"')
        ->toContain('<h2 class="module-title" data-jump-link=""><span class="title">Opening Information</span></h2>')
        ->toContain('Two floors of exam rooms.')
        ->not->toContain('not accepting')
        ->not->toContain('Appointments can be made');
});

it('says whether appointments can be made before the opening date', function (mixed $answer, string $expected, string $other): void {
    $html = renderLocationOpening([
        'opening_query' => true,
        'opening_date' => Carbon::parse('2026-09-01', 'UTC'),
        'opening_appointments' => $answer,
    ]);

    expect($html)->toContain($expected)
        ->not->toContain($other)
        ->not->toContain('opening-info');
})->with([
    'not accepting' => ['not_accepting', 'It is not accepting appointments yet.', 'Appointments can be made now'],
    'accepting' => ['accepting', 'Appointments can be made now for visits on or after that date.', 'not accepting'],
    'accepting, as a page reads it' => [new LabeledValue('accepting', 'Accepting'), 'Appointments can be made now for visits on or after that date.', 'not accepting'],
]);

it('renders no opening notice for a location that is already open', function (array $opening): void {
    /** @var array<string, mixed> $opening */
    $html = renderLocationOpening([
        'opening_info' => '<p>Two floors of exam rooms.</p>',
        'opening_appointments' => 'not_accepting',
        ...$opening,
    ]);

    expect($html)->not->toContain('location-opening')
        ->not->toContain('not open yet')
        ->not->toContain('Two floors of exam rooms.');
})->with([
    'nothing set' => [[]],
    'the question answered No' => [['opening_query' => false, 'opening_date' => Carbon::parse('2026-09-01', 'UTC')]],
    'no date' => [['opening_query' => true, 'opening_date' => null]],
    'opening today' => [['opening_query' => true, 'opening_date' => Carbon::parse('2026-07-11', 'UTC')]],
    'opened earlier' => [['opening_query' => true, 'opening_date' => Carbon::parse('2026-07-01', 'UTC')]],
]);

it('opens on its own calendar date in Central time, not at midnight UTC', function (): void {
    $location = ['opening_query' => true, 'opening_date' => Carbon::parse('2026-08-01', 'UTC')];

    // 03:00 UTC on August 1 is still July 31 in Chicago
    $this->travelTo(Carbon::parse('2026-08-01 03:00:00', 'UTC'));
    $eve = renderLocationOpening($location);

    $this->travelTo(Carbon::parse('2026-08-01 06:00:00', 'UTC'));
    $day = renderLocationOpening($location);

    expect($eve)->toContain('scheduled to open on August 1, 2026')
        ->and($day)->not->toContain('location-opening');
});

it('asks for nothing new from a location that is already open', function (): void {
    /** @var array{tabs: array{opening: array{sections: list<array{fields: list<array{handle: string, field: array<string, mixed>|string, config?: array<string, mixed>}>}>}}} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $settings = [];

    foreach ($parsed['tabs']['opening']['sections'][0]['fields'] as $field) {
        $settings[$field['handle']] = is_array($field['field']) ? $field['field'] : ($field['config'] ?? []);
    }

    // The question itself is optional, so a stored location without an answer still validates
    expect($settings['opening_query'] ?? [])->toHaveKey('default', false)
        ->not->toHaveKey('validate');

    // Every other field shows, and is asked for, only after a Yes
    foreach (['opening_date', 'opening_appointments', 'opening_info'] as $handle) {
        expect($settings[$handle]['if'] ?? null)->toBe(['opening_query' => 'equals true']);
    }

    expect(array_keys($settings))->toBe(['opening_query', 'opening_date', 'opening_appointments', 'opening_info']);
});
