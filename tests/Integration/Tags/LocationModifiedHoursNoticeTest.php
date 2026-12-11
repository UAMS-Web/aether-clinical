<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Clinical\Tags\LocationModifiedHoursNotice;

// Pin "today" so the fixed future/past date fixtures below are deterministic
// against the auto-expiry filter regardless of the real calendar date.
beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-07-11 09:00:00'));
});

/**
 * Unit tests for the visitor-facing `location_modified_hours_notice` tag (UAMS-Web/uams-statamic-archive#1328):
 * the human-readable companion to the `schema_location_hours` JSON-LD emission.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/LocationModifiedHoursNoticeTest.php
 */
const NOTICE_TAG = '{{ location_modified_hours_notice :special_hours="special_hours" }}';

/**
 * @param  array<int, mixed>  $special
 */
function renderHoursNotice(array $special): string
{
    return trim((string) Antlers::parse(NOTICE_TAG, ['special_hours' => $special]));
}

it('exposes location_modified_hours_notice as the tag handle', function (): void {
    expect(LocationModifiedHoursNotice::handle())->toBe('location_modified_hours_notice');
});

it('renders nothing when there are no special hours', function (): void {
    expect(renderHoursNotice([]))->toBe('');
});

it('renders an upcoming holiday closure as a human-readable notice', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [
                ['date' => '2026-11-26', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('location-hours-notice')
        ->toContain('Modified Hours')
        ->toContain('Thanksgiving')
        ->toContain('Closed')
        ->toContain('Nov 26, 2026');
});

it('omits a holiday whose window is entirely in the past', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving 2025',
            'rules' => [
                ['date' => '2025-11-27', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)->toBe('');
});

it('shows only the still-active entry when a block mixes past and future', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Old Holiday',
            'rules' => [
                ['date' => '2025-01-01', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
        [
            'type' => 'holiday',
            'title' => 'Winter Break',
            'rules' => [
                ['date' => '2026-12-24', 'through' => '2026-12-26', 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Winter Break')
        ->toContain('Dec 24 – Dec 26, 2026');
    expect($html)->not->toContain('Old Holiday');
});

it('keeps an ongoing temporary change with a blank valid_through', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Reduced Hours',
            'valid_from' => '2025-06-01',
            'valid_through' => null,
            'rules' => [
                ['type' => 'custom', 'days' => ['monday'], 'service_mode' => 'in_person', 'status' => 'open', 'time_span' => [['open' => '09:00', 'close' => '12:00']]],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Reduced Hours')
        ->toContain('>Modified hours</span>');
});

it('omits a temporary change whose valid_through has passed', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Old Renovation',
            'valid_from' => '2026-06-01',
            'valid_through' => '2026-06-30',
            'rules' => [
                ['type' => 'custom', 'days' => ['monday'], 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)->toBe('');
});

it('summarizes a non-closed holiday as "Modified hours" rather than "Closed"', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Christmas Eve',
            'rules' => [
                ['date' => '2026-12-24', 'through' => null, 'service_mode' => 'in_person', 'status' => 'open', 'time_span' => [['open' => '08:00', 'close' => '12:00']]],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Christmas Eve')
        ->toContain('>Modified hours</span>');
    expect($html)->not->toContain('>Closed</span>');
});

it('formats a single-day holiday as one date, not a range', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'New Year',
            'rules' => [
                ['date' => '2026-12-31', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)->toContain('Dec 31, 2026');
    expect($html)->not->toContain('–');
});

it('spells out both years for a holiday window that crosses the new year', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Winter Closure',
            'rules' => [
                ['date' => '2026-12-30', 'through' => '2027-01-02', 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)->toContain('Dec 30, 2026 – Jan 2, 2027');
});

it('emits one notice per holiday rule rather than folding disjoint dates into one window', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Federal Holidays',
            'rules' => [
                ['date' => '2026-09-07', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
                ['date' => '2026-12-25', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    // Two separate single-day notices: NOT a folded "Sep 7 – Dec 25" window.
    expect(substr_count($html, 'location-hours-notice-item'))->toBe(2);
    expect($html)
        ->toContain('Sep 7, 2026')
        ->toContain('Dec 25, 2026');
    expect($html)->not->toContain('Sep 7, 2026 – Dec 25, 2026');
    expect($html)->not->toContain('Sep 7 – Dec 25, 2026');
});

it('drops only the expired rules of a holiday, keeping the active ones', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Holidays',
            'rules' => [
                ['date' => '2025-01-01', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
                ['date' => '2026-12-25', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    // Only the future rule survives.
    expect(substr_count($html, 'location-hours-notice-item'))->toBe(1);
    expect($html)->toContain('Dec 25, 2026');
});

it('keeps a holiday whose window ends exactly today (boundary, not expired)', function (): void {
    // "today" is pinned to 2026-07-11; a closure ending today must still show.
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Ends Today',
            'rules' => [
                ['date' => '2026-07-09', 'through' => '2026-07-11', 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Ends Today')
        ->toContain('Jul 9 – Jul 11, 2026');
});

it('summarizes an all-closed temporary change as "Closed"', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Full Closure',
            'valid_from' => '2026-08-03',
            'valid_through' => '2026-08-04',
            'rules' => [
                ['type' => 'custom', 'days' => ['monday'], 'service_mode' => 'in_person', 'status' => 'closed'],
                ['type' => 'custom', 'days' => ['tuesday'], 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    // Target the per-item status span; the section's aria-label is always
    // "Modified hours" and would otherwise mask the assertion.
    expect($html)
        ->toContain('Full Closure')
        ->toContain('>Closed</span>');
    expect($html)->not->toContain('>Modified hours</span>');
});

it('trims surrounding whitespace from the notice title', function (): void {
    // A future single-day holiday, because an expired one renders no notice to read.
    $future = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => '   Labor Day   ',
            'rules' => [
                ['date' => '2026-09-07', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($future)->toContain('>Labor Day</strong>');
    expect($future)->not->toContain('   Labor Day   ');
});

/**
 * Service-mode handling (UAMS-Web/uams-statamic-archive#2466). `special_hours` rules carry the same
 * `service_mode` the weekly `regular_hours` rules do, and this tag read it
 * nowhere -- so a telemedicine exception rendered as a premises exception, and
 * `allRulesClosed()` was wrong in BOTH directions.
 *
 * The overstated case is the one that matters most: a closed telemedicine-only
 * entry made premises that were open all week read as "Closed", which sends a
 * reader away from a clinic that would have seen them.
 */
it('does not let an open telemedicine rule soften a premises closure', function (): void {
    // The UNDERSTATED case. Every in-person rule is closed, so the premises are
    // shut; an unscoped array_all sees the open telemedicine rule and reports
    // "Modified hours".
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'System upgrade',
            'valid_from' => '2026-08-01',
            'valid_through' => '2026-08-03',
            'rules' => [
                ['days' => ['monday'], 'service_mode' => 'in_person', 'status' => 'closed'],
                ['days' => ['monday'], 'service_mode' => 'telemedicine', 'status' => 'open'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Closed')
        ->not->toContain('Modified hours<');
});

it('does not report a premises closure for a telemedicine-only temporary change', function (): void {
    // The OVERSTATED case, and the dangerous direction.
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Virtual visits paused',
            'valid_from' => '2026-08-01',
            'valid_through' => '2026-08-03',
            'rules' => [
                ['days' => ['monday'], 'service_mode' => 'telemedicine', 'status' => 'closed'],
            ],
        ],
    ]);

    // It still renders -- the exception is real -- but it is labeled as the
    // remote service rather than presented as the building being shut
    expect($html)
        ->toContain('Virtual visits paused')
        ->toContain('location-hours-notice-mode')
        ->toContain('Telemedicine')
        ->toContain('>Closed Monday</span>')
        ->not->toContain('>Closed</span>');
});

it('names the days closed when a temporary closure covers only part of its date range', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'title' => 'Temporary closure',
        'valid_from' => '2026-12-14',
        'valid_through' => '2026-12-20',
        'rules' => [
            ['type' => 'custom', 'days' => [['key' => 'friday']], 'service_mode' => 'in_person', 'status' => 'closed'],
        ],
    ]]);

    expect($html)->toContain('>Closed Friday</span>', 'Dec 14 – Dec 20, 2026')
        ->not->toContain('>Closed</span>');
});

it('keeps weekly partial closures qualified when the date window has no end', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'title' => 'Weekend closure',
        'valid_from' => '2026-12-14',
        'rules' => [
            ['type' => 'weekend', 'service_mode' => 'in_person', 'status' => 'closed'],
        ],
    ]]);

    expect($html)->toContain('>Closed Saturday, Sunday</span>', 'from Dec 14, 2026');
});

it('does not show a closure when its weekday is outside the date window', function (): void {
    expect(renderHoursNotice([[
        'type' => 'temporary_change',
        'title' => 'Friday closure',
        'valid_from' => '2026-12-14',
        'valid_through' => '2026-12-15',
        'rules' => [['type' => 'custom', 'days' => ['friday'], 'status' => 'closed']],
    ]]))->toBe('');
});

it('ignores an open day outside the date window before deciding whether the clinic is closed', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'valid_from' => '2026-12-14',
        'valid_through' => '2026-12-14',
        'rules' => [
            ['type' => 'custom', 'days' => ['monday'], 'status' => 'closed'],
            ['type' => 'custom', 'days' => ['friday'], 'status' => 'open'],
        ],
    ]]);

    expect($html)->toContain('>Closed</span>', 'Dec 14, 2026');
});

it('chooses the service mode from the days that actually fall within the change', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'valid_from' => '2026-12-15',
        'valid_through' => '2026-12-15',
        'rules' => [
            ['type' => 'custom', 'days' => ['monday'], 'service_mode' => 'in_person', 'status' => 'closed'],
            ['type' => 'custom', 'days' => ['tuesday'], 'service_mode' => 'telemedicine', 'status' => 'closed'],
        ],
    ]]);

    expect($html)->toContain('>Telemedicine</span>', '>Closed</span>', 'Dec 15, 2026');
});

it('drops a change when its last closed weekday has passed even though the date range is still open', function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 16:00:00 UTC'));

    expect(renderHoursNotice([[
        'type' => 'temporary_change',
        'valid_from' => '2026-12-06',
        'valid_through' => '2026-12-12',
        'rules' => [['type' => 'custom', 'days' => ['sunday'], 'status' => 'closed']],
    ]]))->toBe('');
});

it('uses only enabled rules when labeling a temporary closure', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'title' => 'Partial closure',
        'valid_from' => '2026-12-14',
        'valid_through' => '2026-12-20',
        'rules' => [
            ['type' => 'daily', 'status' => 'closed', 'enabled' => false],
            ['type' => 'custom', 'days' => ['friday'], 'status' => 'closed'],
        ],
    ]]);

    expect($html)->toContain('>Closed Friday</span>')->not->toContain('>Closed</span>');
});

it('keeps the closure notice up until the display timezone reaches the next day', function (): void {
    config(['statamic.system.display_timezone' => 'America/Chicago']);
    $closure = [[
        'type' => 'holiday',
        'title' => 'Office Closure',
        'rules' => [['date' => '2026-12-09', 'status' => 'closed']],
    ]];

    $this->travelTo(Carbon::parse('2026-12-10 00:30:00 UTC'));
    expect(renderHoursNotice($closure))->toContain('Office Closure');

    $this->travelTo(Carbon::parse('2026-12-10 06:00:00 UTC'));
    expect(renderHoursNotice($closure))->toBe('');
});

it('labels a telemedicine-only holiday rule rather than claiming the premises are closed', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [
                ['date' => '2026-11-26', 'through' => null, 'service_mode' => 'telemedicine', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Thanksgiving')
        ->toContain('location-hours-notice-mode')
        ->toContain('Telemedicine');
});

it('keeps a premises holiday rule unlabeled, exactly as before', function (): void {
    // The regression guard for the overwhelming majority of entries
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [
                ['date' => '2026-11-26', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Closed')
        ->not->toContain('location-hours-notice-mode')
        ->not->toContain('Telemedicine');
});

it('renders a mixed-mode holiday as two rows, one labeled and one not', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [
                ['date' => '2026-11-26', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
                ['date' => '2026-11-26', 'through' => null, 'service_mode' => 'telemedicine', 'status' => 'open'],
            ],
        ],
    ]);

    expect(substr_count($html, 'location-hours-notice-item'))->toBe(2);
    expect(substr_count($html, 'location-hours-notice-mode'))->toBe(1);
});

it('treats a temporary change carrying any premises rule as a premises exception', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Reduced hours',
            'valid_from' => '2026-08-01',
            'valid_through' => '2026-08-03',
            'rules' => [
                ['days' => ['monday'], 'service_mode' => 'telemedicine', 'status' => 'closed'],
                ['days' => ['monday'], 'service_mode' => 'in_person', 'status' => 'open'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Reduced hours')
        ->not->toContain('location-hours-notice-mode');
});

it('treats an absent service_mode as in-person', function (): void {
    // Matching UAMS-Web/uams-statamic-archive#2405 and the other three consumers: only an explicit
    // telemedicine is remote, so a stored row predating the field stays visible
    // as a premises exception rather than being relabeled
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [
                ['date' => '2026-11-26', 'through' => null, 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('Closed')
        ->not->toContain('location-hours-notice-mode');
});

it('treats a rule-less temporary change as a premises exception', function (): void {
    // Nothing in the data says "remote", so nothing should assert it
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Building works',
            'valid_from' => '2026-08-01',
            'valid_through' => '2026-08-03',
            'rules' => [],
        ],
    ]);

    expect($html)
        ->toContain('Building works')
        ->toContain('Modified hours')
        ->not->toContain('location-hours-notice-mode');
});

it('renders the exact notice markup for a premises row and a telemedicine row', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Thanksgiving',
            'rules' => [
                ['date' => '2026-11-26', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
                ['date' => '2026-11-27', 'through' => null, 'service_mode' => 'telemedicine', 'status' => 'open'],
            ],
        ],
    ]);

    expect($html)->toBe(
        '<section class="location-hours-notice" aria-label="Modified hours">'
        .'<h2>Modified Hours</h2>'
        .'<ul class="location-hours-notice-list">'
        .'<li class="location-hours-notice-item">'
        .'<strong class="location-hours-notice-title">Thanksgiving</strong>'
        .' <span class="location-hours-notice-status">Closed</span>'
        .' <span class="location-hours-notice-dates">Nov 26, 2026</span>'
        .'</li>'
        .'<li class="location-hours-notice-item">'
        .'<strong class="location-hours-notice-title">Thanksgiving</strong>'
        .' <span class="location-hours-notice-mode">Telemedicine</span>'
        .' <span class="location-hours-notice-status">Modified hours</span>'
        .' <span class="location-hours-notice-dates">Nov 27, 2026</span>'
        .'</li>'
        .'</ul>'
        .'</section>'
    );
});

it('skips a dateless holiday rule and keeps the rules after it', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'holiday',
            'title' => 'Holidays',
            'rules' => [
                ['date' => null, 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
                ['date' => '2026-12-25', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect(substr_count($html, 'location-hours-notice-item'))->toBe(1);
    expect($html)->toContain('>Dec 25, 2026</span>');
});

it('skips a temporary change with no start date and keeps the entries after it', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Undated Change',
            'valid_from' => null,
            'valid_through' => '2026-08-05',
            'rules' => [],
        ],
        [
            'type' => 'holiday',
            'title' => 'Christmas',
            'rules' => [
                ['date' => '2026-12-25', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('>Christmas</strong>')
        ->not->toContain('Undated Change');
});

it('skips an elapsed temporary change and keeps the entries after it', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Old Renovation',
            'valid_from' => '2026-06-01',
            'valid_through' => '2026-06-30',
            'rules' => [],
        ],
        [
            'type' => 'holiday',
            'title' => 'Christmas',
            'rules' => [
                ['date' => '2026-12-25', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
            ],
        ],
    ]);

    expect($html)
        ->toContain('>Christmas</strong>')
        ->not->toContain('Old Renovation');
});

it('summarizes a rule-less temporary change as "Modified hours" in its status, not "Closed"', function (): void {
    // The section's aria-label always reads "Modified hours", so the status span is what is asserted
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Building works',
            'valid_from' => '2026-08-01',
            'valid_through' => '2026-08-03',
            'rules' => [],
        ],
    ]);

    expect($html)
        ->toContain('<span class="location-hours-notice-status">Modified hours</span>')
        ->not->toContain('>Closed</span>');
});

it('falls back to the raw dates when a window cannot be parsed', function (array $entry, string $dates): void {
    expect(renderHoursNotice([$entry]))
        ->toContain('<span class="location-hours-notice-dates">'.$dates.'</span>');
})->with([
    'open-ended change' => [
        ['type' => 'temporary_change', 'title' => 'Change', 'valid_from' => 'TBD', 'valid_through' => null, 'rules' => []],
        'TBD',
    ],
    'single-date holiday' => [
        ['type' => 'holiday', 'title' => 'Holiday', 'rules' => [
            ['date' => 'TBD', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed'],
        ]],
        'TBD',
    ],
    'holiday range' => [
        ['type' => 'holiday', 'title' => 'Holiday', 'rules' => [
            ['date' => 'TBD', 'through' => 'TBA', 'service_mode' => 'in_person', 'status' => 'closed'],
        ]],
        'TBD – TBA',
    ],
]);

it('shows a stored telemedicine note on the location profile without a schedule or closure', function (): void {
    $location = mustBe(StatamicBlueprint::class, Blueprint::in('collections/clinical_locations')->get('location'), 'location blueprint');
    $field = mustBe(Field::class, $location->field('special_hours'), 'location special_hours field');
    $stored = [[
        'type' => 'temporary_change',
        'enabled' => true,
        'title' => 'Schedule update',
        'valid_from' => '2026-07-11',
        'valid_through' => '2026-07-11',
        'telemedicine_note_only' => true,
        'description' => [[
            'type' => 'paragraph',
            'attrs' => [],
            'content' => [
                ['type' => 'text', 'text' => 'Call ahead for '],
                ['type' => 'text', 'text' => 'video & phone', 'marks' => [['type' => 'bold']]],
                ['type' => 'text', 'text' => ' visits.'],
                ['type' => 'hardBreak'],
                ['type' => 'text', 'text' => 'Have your appointment number ready.'],
            ],
        ]],
    ]];
    $template = file_get_contents(servedResourcePath('views/clinical_locations/_profile_details.antlers.html'));
    expect($template)->toBeString();

    $scope = ['special_hours' => new Value($stored, 'special_hours', $field->fieldtype())];
    $render = static fn (): string => (string) Antlers::parse((string) $template, $scope);

    expect($render())->toContain('>Telemedicine</span>', 'Jul 11, 2026', 'Call ahead for video &amp; phone visits. Have your appointment number ready.')
        ->not->toContain('location-hours-notice-status');

    $this->travel(1)->day();

    expect($render())->not->toContain('Call ahead for video');
});

it('allows empty hours in the location editor only when the note toggle is on', function (): void {
    $location = mustBe(StatamicBlueprint::class, Blueprint::in('collections/clinical_locations')->get('location'), 'location blueprint');
    $field = mustBe(Field::class, $location->field('special_hours'), 'location special_hours field');
    $row = [
        'type' => 'temporary_change',
        'title' => 'Schedule update',
        'valid_from' => Carbon::parse('2026-07-11'),
        'rules' => [],
    ];

    foreach ([true, false] as $noteOnly) {
        $rows = [[...$row, 'telemedicine_note_only' => $noteOnly]];
        $field->setValue($rows);
        $rules = $field->rules();
        if (! \is_array($rules)) {
            throw new LogicException('Expected validation rules from the location special_hours field.');
        }

        $validator = Validator::make(['special_hours' => $rows], $rules);

        expect($validator->errors()->has('special_hours.0.rules'))->toBe(! $noteOnly);
    }
});

it('omits a telemedicine note with no visible text', function (): void {
    expect(renderHoursNotice([[
        'type' => 'temporary_change',
        'valid_from' => '2026-07-11',
        'telemedicine_note_only' => true,
        'description' => '<p>&nbsp;<br></p>',
    ]]))->toBe('');
});

it('shows the note when the only saved hours rule is disabled', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'valid_from' => '2026-07-11',
        'telemedicine_note_only' => true,
        'description' => '<p>Call ahead for a video visit.<br>Have your appointment number ready.</p>',
        'rules' => [['type' => 'custom', 'enabled' => false, 'days' => ['saturday'], 'status' => 'closed']],
    ]]);

    expect($html)->toContain('>Telemedicine</span>', 'Call ahead for a video visit. Have your appointment number ready.')
        ->not->toContain('location-hours-notice-status');
});

it('uses saved hours when a notice flag appears alongside a rule', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'title' => 'Office Closure',
        'valid_from' => '2026-07-11',
        'valid_through' => '2026-07-11',
        'telemedicine_note_only' => true,
        'description' => '<p>Call ahead for a video visit.</p>',
        'rules' => [['type' => 'custom', 'days' => ['saturday'], 'status' => 'closed', 'service_mode' => 'in_person']],
    ]]);

    expect($html)->toContain('>Closed</span>')
        ->not->toContain('>Telemedicine</span>', 'Call ahead for a video visit.');
});

/**
 * A temporary change that carries only a telemedicine note for today.
 *
 * @param  mixed  $description  The saved description.
 * @return array<string, mixed>
 */
function telemedicineNoteEntry(mixed $description, string $title = 'Schedule update'): array
{
    return [
        'type' => 'temporary_change',
        'title' => $title,
        'valid_from' => '2026-07-11',
        'valid_through' => '2026-07-11',
        'telemedicine_note_only' => true,
        'description' => $description,
    ];
}

/**
 * A holiday closure on Christmas, the entry that must survive whatever precedes it.
 *
 * @return array<string, mixed>
 */
function christmasEntry(): array
{
    return [
        'type' => 'holiday',
        'title' => 'Christmas',
        'rules' => [['date' => '2026-12-25', 'through' => null, 'service_mode' => 'in_person', 'status' => 'closed']],
    ];
}

it('renders the exact markup of a note-only notice, with no status and a description', function (): void {
    expect(renderHoursNotice([telemedicineNoteEntry('<p>Call ahead.</p>')]))->toBe(
        '<section class="location-hours-notice" aria-label="Modified hours">'
        .'<h2>Modified Hours</h2>'
        .'<ul class="location-hours-notice-list">'
        .'<li class="location-hours-notice-item">'
        .'<strong class="location-hours-notice-title">Schedule update</strong>'
        .' <span class="location-hours-notice-mode">Telemedicine</span>'
        .' <span class="location-hours-notice-dates">Jul 11, 2026</span>'
        .'<p class="location-hours-notice-description">Call ahead.</p>'
        .'</li>'
        .'</ul>'
        .'</section>'
    );
});

it('keeps the entries after a note-only notice, whether it shows text or not', function (mixed $description): void {
    expect(renderHoursNotice([telemedicineNoteEntry($description), christmasEntry()]))->toContain('>Christmas</strong>');
})->with([
    'with text' => '<p>Call ahead.</p>',
    'without visible text' => '<p>&nbsp;</p>',
]);

it('keeps the entries after a change whose last day has passed', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Elapsed change',
            'valid_from' => '2026-07-01',
            'valid_through' => '2026-07-05',
            'rules' => [['type' => 'custom', 'days' => ['monday'], 'status' => 'closed']],
        ],
        christmasEntry(),
    ]);

    expect($html)->toContain('>Christmas</strong>')->not->toContain('Elapsed change');
});

it('keeps the entries after a change whose closed weekdays all fall outside its window', function (): void {
    $html = renderHoursNotice([
        [
            'type' => 'temporary_change',
            'title' => 'Saturday only',
            'valid_from' => '2026-07-12',
            'valid_through' => '2026-07-14',
            'rules' => [['type' => 'custom', 'days' => ['saturday'], 'status' => 'closed']],
        ],
        christmasEntry(),
    ]);

    expect($html)->toContain('>Christmas</strong>')->not->toContain('Saturday only');
});

it('names a closure on the seventh day of a seven-day window', function (): void {
    $html = renderHoursNotice([[
        'type' => 'temporary_change',
        'title' => 'Week closure',
        'valid_from' => '2026-07-12',
        'valid_through' => '2026-07-18',
        'rules' => [['type' => 'custom', 'days' => ['saturday'], 'status' => 'closed']],
    ]]);

    expect($html)->toContain('>Closed Saturday</span>');
});

it('reads a note held as a field value from its raw form', function (): void {
    $html = renderHoursNotice([telemedicineNoteEntry(new Value('<p>Raw note.</p>', 'description'))]);

    expect($html)->toContain('>Raw note.</p>');
});

it('decodes the HTML5 entities of a note', function (): void {
    expect(renderHoursNotice([telemedicineNoteEntry('<p>Patients&apos; visits</p>')]))->toContain('>Patients&#039; visits</p>');
});

it('shows no note when the saved description is neither text nor Bard nodes', function (mixed $description): void {
    expect(renderHoursNotice([telemedicineNoteEntry($description)]))->toBe('');
})->with([
    'null' => null,
    'a number' => 42,
    'a boolean' => true,
]);

it('reads a note saved as one Bard node', function (): void {
    $html = renderHoursNotice([telemedicineNoteEntry(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Single node.']]])]);

    expect($html)->toContain('>Single node.</p>');
});

it('keeps Bard blocks apart and skips what is not text', function (): void {
    $html = renderHoursNotice([telemedicineNoteEntry([
        'not a node',
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A']]],
        ['type' => 'heading', 'content' => [['type' => 'text', 'text' => 'B']]],
        ['type' => 'listItem', 'content' => [['type' => 'text', 'text' => 'C'], ['type' => 'text', 'text' => 42]]],
        ['type' => 'set', 'attrs' => ['values' => ['type' => 'x']], 'content' => [['type' => 'text', 'text' => 'Hidden']]],
        ['type' => 'image'],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Mid'], ['type' => 'text', 'text' => 'dle']]],
    ])]);

    expect($html)->toContain('description">A B C Middle</p>')->not->toContain('Hidden');
});
