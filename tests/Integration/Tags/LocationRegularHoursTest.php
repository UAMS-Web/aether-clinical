<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Fields\LabeledValue;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Clinical\Tags\LocationRegularHours;

/**
 * Unit tests for the visitor-facing `location_regular_hours` tag (UAMS-Web/uams-statamic-archive#2390): the
 * human-readable companion to the `schema_location_hours` JSON-LD emission of
 * the same `regular_hours` rules.
 *
 * As on WordPress, every day has its own line, Sunday first, and the telemedicine hours are asked
 * for on their own (UAMS-Web/aether-clinical#630).
 *
 * @command  vendor/bin/pest tests/Integration/Tags/LocationRegularHoursTest.php
 */
const REGULAR_HOURS_TAG = '{{ location_regular_hours :regular_hours="regular_hours" }}';

const TELEMEDICINE_HOURS_TAG = '{{ location_regular_hours :regular_hours="regular_hours" mode="telemedicine" }}';

/**
 * AP-style times carry a non-breaking space before the period, so build the
 * expected copy the same way rather than pasting an invisible character.
 */
function apTime(string $clock, string $period): string
{
    return $clock."\u{00A0}".$period;
}

/**
 * @param  array<int, mixed>  $rules
 */
function renderLocationRegularHours(array $rules): string
{
    return trim((string) Antlers::parse(REGULAR_HOURS_TAG, ['regular_hours' => $rules]));
}

/**
 * @param  array<int, mixed>  $rules
 */
function renderTelemedicineHours(array $rules): string
{
    return trim((string) Antlers::parse(TELEMEDICINE_HOURS_TAG, ['regular_hours' => $rules]));
}

/**
 * One open rule over the given days, 8:00 to 17:00 unless overridden.
 *
 * @param  list<string>  $days
 * @return array<string, mixed>
 */
function openRule(array $days, string $open = '08:00', string $close = '17:00'): array
{
    return [
        'type' => 'custom',
        'days' => $days,
        'service_mode' => 'in_person',
        'status' => 'open',
        'time_span' => [['open' => $open, 'close' => $close]],
    ];
}

/**
 * One open telemedicine rule over the given days.
 *
 * @param  list<string>  $days
 * @return array<string, mixed>
 */
function telemedicineRule(array $days, string $open = '20:00', string $close = '22:00'): array
{
    return [
        'type' => 'custom',
        'days' => $days,
        'service_mode' => 'telemedicine',
        'status' => 'open',
        'time_span' => [['open' => $open, 'close' => $close]],
    ];
}

it('exposes location_regular_hours as the tag handle', function (): void {
    expect(LocationRegularHours::handle())->toBe('location_regular_hours');
});

it('renders nothing when there are no hours rules', function (): void {
    expect(renderLocationRegularHours([]))->toBe('');
});

it('renders no section and no heading when every rule resolves to nothing', function (): void {
    // An open rule whose only span is missing its close time contributes no copy
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => null]],
        ],
    ]);

    expect($html)->toBe('');
});

it('prints one line for each day, Sunday first, whatever order the rules hold', function (): void {
    $html = renderLocationRegularHours([
        openRule(['friday', 'monday', 'tuesday', 'wednesday', 'thursday']),
        ['days' => ['saturday', 'sunday'], 'service_mode' => 'in_person', 'status' => 'closed'],
    ]);
    $open = '<dd>'.apTime('8', 'a.m.').' – '.apTime('5', 'p.m.').'</dd>';

    expect($html)->toBe(
        '<h2>Hours</h2><dl class="hours"><dt>Sunday</dt> <dd>Closed</dd>'
        .'<dt>Monday</dt> '.$open.'<dt>Tuesday</dt> '.$open.'<dt>Wednesday</dt> '.$open
        .'<dt>Thursday</dt> '.$open.'<dt>Friday</dt> '.$open.'<dt>Saturday</dt> <dd>Closed</dd></dl>'
    );
});

it('prints five single-day rules as it prints one weekday rule', function (): void {
    // The reader should not be able to tell which editor affordance was used
    $perDay = renderLocationRegularHours([
        openRule(['monday']),
        openRule(['tuesday']),
        openRule(['wednesday']),
        openRule(['thursday']),
        openRule(['friday']),
    ]);

    expect($perDay)->toBe(renderLocationRegularHours([openRule(['monday', 'tuesday', 'wednesday', 'thursday', 'friday'])]));
});

it('prints no line for a day with no rule', function (): void {
    $html = renderLocationRegularHours([openRule(['monday']), openRule(['wednesday'])]);

    expect(substr_count($html, '<dt'))->toBe(2);
    expect($html)->not->toContain('Tuesday');
});



it('states a closed day rather than omitting it', function (): void {
    $html = renderLocationRegularHours([
        openRule(['monday', 'tuesday', 'wednesday', 'thursday', 'friday']),
        [
            'type' => 'weekend',
            'days' => ['saturday', 'sunday'],
            'service_mode' => 'in_person',
            'status' => 'closed',
        ],
    ]);

    expect($html)
        ->toContain('<dt>Saturday</dt> <dd>Closed</dd>')
        ->toContain('<dt>Sunday</dt> <dd>Closed</dd>');
});

it('renders a round-the-clock rule without times', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'daily',
            'days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
            'service_mode' => 'in_person',
            'status' => 'open_24h',
        ],
    ]);

    expect($html)
        ->toBe('<h2>Hours</h2><strong>Open 24/7</strong>');
});

it('joins multiple spans on one day, such as a midday closure', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [
                ['open' => '08:00', 'close' => '12:00'],
                ['open' => '13:00', 'close' => '17:00'],
            ],
        ],
    ]);

    expect($html)->toContain(
        '<dd>'.apTime('8', 'a.m.').' – noon</dd><dd>1 – '.apTime('5', 'p.m.').'</dd>'
    );
});

it('shows an hours comment on the day and shift it belongs to', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [
                ['open' => '08:00', 'close' => '12:00', 'comment' => '<em>Appointments only</em> & use entrance B'],
                ['open' => '13:00', 'close' => '17:00', 'comment' => ' '],
            ],
        ],
        openRule(['tuesday'], '08:00', '12:00'),
    ]);

    expect($html)
        ->toContain('<dd>'.apTime('8', 'a.m.').' – noon <br><span class="subtitle">Appointments only &amp; use entrance B</span></dd><dd>1 – '.apTime('5', 'p.m.').'</dd>')
        ->toContain('>Tuesday</dt>')
        ->not->toContain('<em>Appointments');
    expect(substr_count($html, 'Appointments only'))->toBe(1);
});

/**
 * Criterion: a location with only telemedicine rules renders a coherent hours
 * section rather than none.
 *
 * This inverts the characterization `UAMS-Web/uams-statamic-archive#2390` left behind, which asserted the
 * empty string here. The skip was deliberate and correct for the JSON-LD; what
 * it left was a stored, editor-entered value with no reader at all, which is
 * the whole of `UAMS-Web/uams-statamic-archive#2405`.
 */
it('prints the telemedicine hours only when asked for them', function (): void {
    expect(renderTelemedicineHours([telemedicineRule(['monday'])]))->toBe(
        '<h3>Hours</h3><dl class="hours"><dt>Monday</dt> <dd>8 – '.apTime('10', 'p.m.').'</dd></dl>'
    )->and(renderLocationRegularHours([telemedicineRule(['monday'])]))->toBe('')
        ->and(renderTelemedicineHours([openRule(['monday'])]))->toBe('');
});


it('keeps the two modes apart, so one day can carry both', function (): void {
    $rules = [openRule(['monday'], '08:00', '17:00'), telemedicineRule(['monday'], '20:00', '22:00')];

    expect(renderLocationRegularHours($rules))->toContain(apTime('8', 'a.m.'))->not->toContain(apTime('10', 'p.m.'))
        ->and(renderTelemedicineHours($rules))->toContain(apTime('10', 'p.m.'))->not->toContain(apTime('8', 'a.m.'));
});

it('says telemedicine is always open when every day is', function (): void {
    $week = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    expect(renderTelemedicineHours([['days' => $week, 'service_mode' => 'telemedicine', 'status' => 'open_24h']]))
        ->toBe('<h3>Hours</h3><strong>Open 24/7</strong>');
});

it('states a closed telemedicine day rather than omitting it', function (): void {
    $html = renderTelemedicineHours([
        telemedicineRule(['monday']),
        [
            'type' => 'custom',
            'days' => ['tuesday'],
            'service_mode' => 'telemedicine',
            'status' => 'closed',
        ],
    ]);

    expect($html)
        ->toContain('<dt>Tuesday</dt>')
        ->toContain('<dd>Closed</dd>');
});



it('treats an absent service mode as in-person', function (): void {
    // The blueprint defaults the field to in_person and requires it, but stored
    // rows predating that, and raw values read outside augmentation, may carry
    // nothing. Bucketing those with the premises keeps them visible and keeps
    // this tag's reading identical to the JSON-LD's, which skips only an
    // explicit telemedicine.
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => '17:00']],
        ],
    ]);

    expect($html)
        ->toContain('<dt>Monday</dt>');
});

it('treats an unrecognized service mode as in-person rather than dropping it', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'drive_through',
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => '17:00']],
        ],
    ]);

    expect($html)
        ->toContain('<dt>Monday</dt>');
});

it('lets a later rule win for a day an earlier rule already set', function (): void {
    /** @var string $html */
    $html = renderLocationRegularHours([
        [
            'type' => 'daily',
            'days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => '17:00']],
        ],
        [
            'type' => 'custom',
            'days' => ['sunday'],
            'service_mode' => 'in_person',
            'status' => 'closed',
        ],
    ]);

    expect($html)
        ->toContain('<dt>Saturday</dt> <dd>'.apTime('8', 'a.m.'))
        ->toContain('<dt>Sunday</dt> <dd>Closed</dd>');

    // Sunday appears once, as the closed row, not twice
    expect(substr_count($html, 'Sunday'))->toBe(1);
});

it('escapes a day label rather than trusting the option key', function (): void {
    // An unknown key is dropped entirely, so no unescaped value can reach the page
    $html = renderLocationRegularHours([openRule(['<script>alert(1)</script>'])]);

    expect($html)->toBe('');
});

/**
 * The cases below close mutation-testing survivors: each pins behavior that the
 * rest of the file left unasserted, so a mutant that changes it now fails.
 */
it('renders the hours in the markup of the WordPress page', function (): void {
    // Pins the markup itself, so reordering or dropping a concatenated fragment fails
    $html = renderLocationRegularHours([openRule(['monday'])]);

    expect($html)->toBe(
        '<h2>Hours</h2>'
        .'<dl class="hours"><dt>Monday</dt> <dd>'.apTime('8', 'a.m.').' – '.apTime('5', 'p.m.').'</dd></dl>'
    );
});

it('keeps reading rules after skipping a telemedicine one', function (): void {
    // A skipped rule must not end the walk: the in-person rule after it still renders
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'telemedicine',
            'status' => 'open',
            'time_span' => [['open' => '20:00', 'close' => '22:00']],
        ],
        openRule(['tuesday'], '09:00', '10:00'),
    ]);

    expect($html)->toContain('Tuesday');
});

it('keeps reading rules after one that resolves to nothing', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [],
        ],
        openRule(['tuesday'], '09:00', '10:00'),
    ]);

    expect($html)->toContain('Tuesday');
});

it('keeps reading spans after one that is missing a time', function (): void {
    // Both guards must continue rather than abandon the remaining spans
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => ['monday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [
                ['open' => '08:00', 'close' => null],
                ['open' => null, 'close' => '09:00'],
                ['open' => '13:00', 'close' => '17:00'],
            ],
        ],
    ]);

    expect($html)->toContain('<dd>1 – '.apTime('5', 'p.m.').'</dd>');
});

it('reads days from an augmented field value', function (): void {
    // The template passes augmented Statamic values, not the plain arrays above
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => new Value(['monday', 'tuesday', 'wednesday']),
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => '17:00']],
        ],
    ]);

    expect($html)->toContain('Monday')->toContain('Tuesday')->toContain('Wednesday')->not->toContain('Thursday');
});

it('reads day keys from augmented labeled options', function (): void {
    // A checkboxes field augments each selection to a LabeledValue
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => [
                new LabeledValue('saturday', 'Saturday'),
                new Value('sunday'),
            ],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '09:00', 'close' => '12:00']],
        ],
    ]);

    expect($html)->toContain('Saturday')->toContain('Sunday');
});

it('reads a day key from an augmented option row', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => [['key' => 'friday', 'value' => 'friday']],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '09:00', 'close' => '12:00']],
        ],
    ]);

    expect($html)->toContain('Friday');
});

it('trims whitespace around a day key rather than dropping the day', function (): void {
    $html = renderLocationRegularHours([openRule([' monday '])]);

    expect($html)->toContain('Monday');
});

it('ignores a day named twice rather than repeating it', function (): void {
    $html = renderLocationRegularHours([openRule(['monday', 'monday'])]);

    /** @var string $html */
    expect(substr_count($html, 'Monday'))->toBe(1);
});

it('prefers an option row key over its stored value', function (): void {
    // key and value deliberately differ, so reading the wrong one is observable
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => [['key' => 'friday', 'value' => 'not-a-day']],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '09:00', 'close' => '12:00']],
        ],
    ]);

    expect($html)->toContain('Friday');
});

it('falls back to an option row value when it carries no key', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => [['value' => 'thursday']],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '09:00', 'close' => '12:00']],
        ],
    ]);

    expect($html)->toContain('Thursday');
});

it('trims whitespace around an option row key', function (): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => [['key' => ' saturday ']],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '09:00', 'close' => '12:00']],
        ],
    ]);

    expect($html)->toContain('Saturday');
});

it('reads no days from a days value that is not a list, and keeps reading rules', function (mixed $days): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => $days,
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '08:00', 'close' => '17:00']],
        ],
        openRule(['tuesday'], '09:00', '10:00'),
    ]);

    expect($html)->toContain('Tuesday')->not->toContain('Monday');
})->with([
    'a bare day name' => ['monday'],
    'null' => [null],
    'a field value holding a bare day name' => [new Value('monday')],
]);

it('skips a day option that is not a string, and keeps the other days', function (mixed $option): void {
    $html = renderLocationRegularHours([
        [
            'type' => 'custom',
            'days' => [$option, 'friday'],
            'service_mode' => 'in_person',
            'status' => 'open',
            'time_span' => [['open' => '09:00', 'close' => '12:00']],
        ],
    ]);

    expect($html)->toContain('Friday')->not->toContain('Monday');
})->with([
    'an integer' => [1],
    'null' => [null],
    'an option row with a numeric key' => [['key' => 5]],
    'a field value holding an integer' => [new Value(3)],
]);

it('keeps the a.m. or p.m. of the first time only when the two differ', function (string $open, string $close, string $copy): void {
    expect(renderLocationRegularHours([openRule(['monday'], $open, $close)]))->toContain('<dd>'.$copy.'</dd>');
})->with([
    'both in the morning' => ['08:00', '11:30', "8 – 11:30\u{00A0}a.m."],
    'both in the afternoon' => ['13:15', '17:00', "1:15 – 5\u{00A0}p.m."],
    'across noon' => ['08:00', '17:00', "8\u{00A0}a.m. – 5\u{00A0}p.m."],
    'from noon' => ['12:00', '17:00', "noon – 5\u{00A0}p.m."],
]);

it('calls the hours typical when modified hours come before them', function (): void {
    $html = (string) Antlers::parse('{{ location_regular_hours :regular_hours="regular_hours" typical="true" }}', ['regular_hours' => [openRule(['monday'])]]);

    expect($html)->toStartWith('<h2>Typical Hours</h2>');
});

it('says a location is always open only when every day is open around the clock', function (array $rules, string $expected): void {
    $html = (string) Antlers::parse('{{ location_regular_hours:always_open :regular_hours="regular_hours" }}', ['regular_hours' => $rules]);

    expect($html)->toBe($expected);
})->with(function (): array {
    $week = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    $allDay = ['days' => $week, 'service_mode' => 'in_person', 'status' => 'open_24h'];

    return [
        'every day' => [[$allDay], '1'],
        'all but one day' => [[[...$allDay, 'days' => array_slice($week, 0, 6)]], ''],
        'one day differs' => [[$allDay, openRule(['sunday'])], ''],
        'set hours every day' => [[openRule($week)], ''],
        'telemedicine alone' => [[[...$allDay, 'service_mode' => 'telemedicine']], ''],
        'no hours' => [[], ''],
    ];
});
